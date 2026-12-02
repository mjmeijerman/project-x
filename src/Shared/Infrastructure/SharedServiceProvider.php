<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure;

use Credentia\Shared\Application\Appearance\CurrentAppearance;
use Credentia\Shared\Application\ChainGuard;
use Credentia\Shared\Application\Command\ApplyAppearance;
use Credentia\Shared\Application\Command\ApplyAppearanceHandler;
use Credentia\Shared\Application\CommandBus;
use Credentia\Shared\Application\CorrelationContext;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Application\Exception\DomainErrorPresenter;
use Credentia\Shared\Application\Listener\ApplyAppearanceOnAppearanceChangeRequested;
use Credentia\Shared\Application\Outbox;
use Credentia\Shared\Application\TransactionManager;
use Credentia\Shared\Application\Translation\KeyFlattener;
use Credentia\Shared\Application\Translation\ShippedTranslations;
use Credentia\Shared\Application\Translation\TranslatesMessages;
use Credentia\Shared\Application\Translation\TranslationOverrides;
use Credentia\Shared\Application\Translation\TranslationResolver;
use Credentia\Shared\Domain\Appearance\AppearanceRepository;
use Credentia\Shared\Domain\Clock;
use Credentia\Shared\Domain\Event\AppearanceChangeRequested;
use Credentia\Shared\Domain\Instance\Instance;
use Credentia\Shared\Domain\Theme\ThemeTokens;
use Credentia\Shared\Infrastructure\Appearance\Console\RelaySharedOutboxCommand;
use Credentia\Shared\Infrastructure\Appearance\EloquentAppearanceRepository;
use Credentia\Shared\Infrastructure\Appearance\SharedOutbox;
use Credentia\Shared\Infrastructure\Appearance\SharedTransactionManager;
use Credentia\Shared\Infrastructure\Console\CreateAdminCommand;
use Credentia\Shared\Infrastructure\Console\CreateDevAdminCommand;
use Credentia\Shared\Infrastructure\Console\SyncTranslationsCommand;
use Credentia\Shared\Infrastructure\Theme\LogoRenditions;
use Credentia\Shared\Infrastructure\Theme\PublicLogo;
use Credentia\Shared\Infrastructure\Translation\DatabaseTranslationOverrides;
use Credentia\Shared\Infrastructure\Translation\LangFileTranslations;
use Credentia\Shared\Infrastructure\Translation\LangMessages;
use Credentia\Shared\Infrastructure\Translation\TranslationCache;
use Credentia\Shared\Infrastructure\Translation\TranslationOverrideWriter;
use Credentia\Shared\Infrastructure\Translation\TranslationRecord;
use Credentia\Shared\Infrastructure\Translation\TranslatorWithOverrides;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator as BaseTranslator;
use InvalidArgumentException;

/**
 * Wiring for the messaging core and for what every context shares: one guard, one
 * correlation id, one dispatcher, one command bus per application instance, the
 * appearance this instance renders with, and the translator that knows overrides.
 */
final class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ChainGuard::class, fn (): ChainGuard => new ChainGuard((int) config('events.chain_max_depth')));

        $this->app->singleton(CorrelationContext::class, RequestCorrelation::class);
        $this->app->singleton(EventDispatcher::class, IlluminateEventDispatcher::class);
        $this->app->singleton(CommandBus::class, IlluminateCommandBus::class);
        $this->app->singleton(TransactionManager::class, IlluminateTransactionManager::class);
        $this->app->singleton(CommandHandlerRegistry::class);

        $this->app->bind(Clock::class, SystemClock::class);

        // The shipped theme is validated when the configuration loads, so building the
        // value object here cannot fail. It stays the fallback: CurrentAppearance asks
        // the saved row first and answers with this set when there is none, which is
        // what keeps a deployment unchanged on the day appearance becomes editable.
        $this->app->singleton(ThemeTokens::class, fn (): ThemeTokens => ThemeTokens::fromArray(config('theme')));
        $this->app->singleton(PublicLogo::class);
        $this->app->singleton(LogoRenditions::class);

        // config/instance.php already resolved and validated the instance at boot, so
        // this object is the same answer the pages were configured with.
        $this->app->singleton(Instance::class, fn (): Instance => Instance::fromName(
            (string) config('instance.name'),
            [(string) config('instance.name') => ['brand' => (string) config('instance.brand'), 'locale' => (string) config('instance.locale')]],
        ));

        $this->app->bind(AppearanceRepository::class, EloquentAppearanceRepository::class);
        $this->app->singleton(CurrentAppearance::class);

        // The appearance command owns a transaction and an outbox on the shared
        // connection, not on a context's: bound contextually for the same reason the
        // catalog and enrollment handlers are.
        $this->app->when(ApplyAppearanceHandler::class)->needs(Outbox::class)->give(SharedOutbox::class);
        $this->app->when(ApplyAppearanceHandler::class)->needs(TransactionManager::class)->give(SharedTransactionManager::class);

        $this->app->bind(ShippedTranslations::class, fn (): LangFileTranslations => new LangFileTranslations(new KeyFlattener, lang_path()));
        $this->app->bind(TranslationOverrides::class, DatabaseTranslationOverrides::class);
        $this->app->singleton(TranslationResolver::class);
        $this->app->singleton(TranslationOverrideWriter::class);
        $this->app->singleton(TranslationCache::class, fn ($app): TranslationCache => new TranslationCache($app->make(CacheRepository::class)));

        // The catalogue of domain refusals reads its sentences through the same
        // translator as the panel, so an override row changes an error message too.
        $this->app->bind(TranslatesMessages::class, fn ($app): LangMessages => new LangMessages($app->make(Translator::class)));
        $this->app->bind(DomainErrorPresenter::class);

        // Every translation goes through the override layer: the shell, the panel and
        // anything else that resolves a key (ADR-0005).
        $this->app->extend('translator', function (Translator $translator, $app): Translator {
            // The decorator needs the concrete translator: packages call addNamespace()
            // on whatever is bound, and the contract does not declare it.
            if (! $translator instanceof BaseTranslator) {
                throw new InvalidArgumentException(sprintf('The translator binding is a %s, not the concrete translator the override layer decorates.', $translator::class));
            }

            return new TranslatorWithOverrides(
                $translator,
                $app->make(TranslationOverrides::class),
                $app->make(TranslationResolver::class),
            );
        });
    }

    public function boot(): void
    {
        // The appearance is shared per request by ShareAppearance, not here: a value
        // read at boot would be the first skin the process ever saw.
        $this->app->afterResolving(CommandHandlerRegistry::class, function (CommandHandlerRegistry $registry): void {
            $registry->register(ApplyAppearance::class, ApplyAppearanceHandler::class);
        });

        $this->app->make(Dispatcher::class)->listen(AppearanceChangeRequested::class, ApplyAppearanceOnAppearanceChangeRequested::class);

        // Saving or clearing an override bumps one version counter, which is the
        // whole cache bust: the next request reads the new values (ADR-0005).
        $bump = function (): void {
            $this->app->make(TranslationCache::class)->bump();
        };

        TranslationRecord::saved($bump);
        TranslationRecord::deleted($bump);

        if ($this->app->runningInConsole()) {
            $this->commands([CreateAdminCommand::class, CreateDevAdminCommand::class, SyncTranslationsCommand::class, RelaySharedOutboxCommand::class]);
        }
    }
}
