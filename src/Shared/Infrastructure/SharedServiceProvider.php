<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;
use Illuminate\Translation\Translator as BaseTranslator;
use InvalidArgumentException;
use Vakproef\Shared\Application\Account\AccountPasswordHasher;
use Vakproef\Shared\Application\Account\AdminInvitationMailer;
use Vakproef\Shared\Application\Account\PasswordResetMailer;
use Vakproef\Shared\Application\Account\TwoFactorChallenge;
use Vakproef\Shared\Application\Account\TwoFactorCodeMailer;
use Vakproef\Shared\Application\Account\TwoFactorEnrolment;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Application\ChainGuard;
use Vakproef\Shared\Application\Command\ApplyAppearance;
use Vakproef\Shared\Application\Command\ApplyAppearanceHandler;
use Vakproef\Shared\Application\Command\ChangeAdminTwoFactorMethod;
use Vakproef\Shared\Application\Command\ChangeAdminTwoFactorMethodHandler;
use Vakproef\Shared\Application\Command\ClearAdminTwoFactor;
use Vakproef\Shared\Application\Command\ClearAdminTwoFactorHandler;
use Vakproef\Shared\Application\Command\EnrolAdminTwoFactor;
use Vakproef\Shared\Application\Command\EnrolAdminTwoFactorHandler;
use Vakproef\Shared\Application\Command\InviteAdmin;
use Vakproef\Shared\Application\Command\InviteAdminHandler;
use Vakproef\Shared\Application\Command\RecordImpersonation;
use Vakproef\Shared\Application\Command\RecordImpersonationHandler;
use Vakproef\Shared\Application\Command\RemoveAdminAccount;
use Vakproef\Shared\Application\Command\RemoveAdminAccountHandler;
use Vakproef\Shared\Application\Command\SetAdminPassword;
use Vakproef\Shared\Application\Command\SetAdminPasswordHandler;
use Vakproef\Shared\Application\Command\ToggleFeature;
use Vakproef\Shared\Application\Command\ToggleFeatureHandler;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Application\CorrelationContext;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\DomainErrorPresenter;
use Vakproef\Shared\Application\Feature\EnabledFeatures;
use Vakproef\Shared\Application\Listener\ApplyAppearanceOnAppearanceChangeRequested;
use Vakproef\Shared\Application\Listener\ChangeAdminTwoFactorMethodOnAdminTwoFactorMethodChangeRequested;
use Vakproef\Shared\Application\Listener\ClearAdminTwoFactorOnAdminTwoFactorClearRequested;
use Vakproef\Shared\Application\Listener\EnrolAdminTwoFactorOnAdminTwoFactorEnrolmentRequested;
use Vakproef\Shared\Application\Listener\InviteAdminOnAdminInvitationRequested;
use Vakproef\Shared\Application\Listener\RecordImpersonationOnAdminImpersonationRequested;
use Vakproef\Shared\Application\Listener\RemoveAdminAccountOnAdminRemovalRequested;
use Vakproef\Shared\Application\Listener\SetAdminPasswordOnAdminPasswordSetRequested;
use Vakproef\Shared\Application\Listener\ToggleFeatureOnFeatureToggleRequested;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Application\Translation\KeyFlattener;
use Vakproef\Shared\Application\Translation\ShippedTranslations;
use Vakproef\Shared\Application\Translation\TranslatesMessages;
use Vakproef\Shared\Application\Translation\TranslationOverrides;
use Vakproef\Shared\Application\Translation\TranslationResolver;
use Vakproef\Shared\Domain\Account\AccountTokens;
use Vakproef\Shared\Domain\Account\AdminAccounts;
use Vakproef\Shared\Domain\Account\ApiTokens;
use Vakproef\Shared\Domain\Account\EmailCodes;
use Vakproef\Shared\Domain\Account\Identities;
use Vakproef\Shared\Domain\Account\PendingEnrolment;
use Vakproef\Shared\Domain\Account\PendingTwoFactor;
use Vakproef\Shared\Domain\Account\SessionTerminator;
use Vakproef\Shared\Domain\Account\TotpStepGuard;
use Vakproef\Shared\Domain\Account\TotpVerifier;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Appearance\AppearanceRepository;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Event\AdminImpersonationRequested;
use Vakproef\Shared\Domain\Event\AdminInvitationRequested;
use Vakproef\Shared\Domain\Event\AdminPasswordSetRequested;
use Vakproef\Shared\Domain\Event\AdminRemovalRequested;
use Vakproef\Shared\Domain\Event\AdminTwoFactorClearRequested;
use Vakproef\Shared\Domain\Event\AdminTwoFactorEnrolmentRequested;
use Vakproef\Shared\Domain\Event\AdminTwoFactorMethodChangeRequested;
use Vakproef\Shared\Domain\Event\AppearanceChangeRequested;
use Vakproef\Shared\Domain\Event\FeatureToggleRequested;
use Vakproef\Shared\Domain\Feature\FeatureRepository;
use Vakproef\Shared\Domain\Instance\Instance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;
use Vakproef\Shared\Infrastructure\Account\ActiveAccountProvider;
use Vakproef\Shared\Infrastructure\Account\CacheEmailCodes;
use Vakproef\Shared\Infrastructure\Account\CachePendingEnrolment;
use Vakproef\Shared\Infrastructure\Account\CachePendingTwoFactor;
use Vakproef\Shared\Infrastructure\Account\CacheTotpStepGuard;
use Vakproef\Shared\Infrastructure\Account\Console\IssueApiTokenCommand;
use Vakproef\Shared\Infrastructure\Account\EloquentAccountTokens;
use Vakproef\Shared\Infrastructure\Account\EloquentAdminAccounts;
use Vakproef\Shared\Infrastructure\Account\EloquentIdentities;
use Vakproef\Shared\Infrastructure\Account\EloquentTwoFactorAccounts;
use Vakproef\Shared\Infrastructure\Account\LaravelAccountPasswordHasher;
use Vakproef\Shared\Infrastructure\Account\SanctumApiTokens;
use Vakproef\Shared\Infrastructure\Appearance\Console\RelaySharedOutboxCommand;
use Vakproef\Shared\Infrastructure\Appearance\EloquentAppearanceRepository;
use Vakproef\Shared\Infrastructure\Appearance\SharedOutbox;
use Vakproef\Shared\Infrastructure\Appearance\SharedTransactionManager;
use Vakproef\Shared\Infrastructure\Console\CreateAdminCommand;
use Vakproef\Shared\Infrastructure\Console\CreateDevAdminCommand;
use Vakproef\Shared\Infrastructure\Console\SyncTranslationsCommand;
use Vakproef\Shared\Infrastructure\Feature\EloquentFeatureRepository;
use Vakproef\Shared\Infrastructure\Mail\LaravelAdminInvitationMailer;
use Vakproef\Shared\Infrastructure\Mail\LaravelPasswordResetMailer;
use Vakproef\Shared\Infrastructure\Mail\LaravelTwoFactorCodeMailer;
use Vakproef\Shared\Infrastructure\Session\LaravelSessionTerminator;
use Vakproef\Shared\Infrastructure\Theme\LogoRenditions;
use Vakproef\Shared\Infrastructure\Theme\PublicLogo;
use Vakproef\Shared\Infrastructure\Translation\DatabaseTranslationOverrides;
use Vakproef\Shared\Infrastructure\Translation\LangFileTranslations;
use Vakproef\Shared\Infrastructure\Translation\LangMessages;
use Vakproef\Shared\Infrastructure\Translation\TranslationCache;
use Vakproef\Shared\Infrastructure\Translation\TranslationOverrideWriter;
use Vakproef\Shared\Infrastructure\Translation\TranslationRecord;
use Vakproef\Shared\Infrastructure\Translation\TranslatorWithOverrides;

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

        // config/instance.php already resolved and validated the name at boot, so this
        // object is the same answer the pages were configured with: one instance, read
        // from the environment, with no list of acceptable names anywhere.
        $this->app->singleton(Instance::class, fn (): Instance => Instance::fromSlug(
            (string) config('instance.name'),
            (string) config('instance.brand'),
            (string) config('instance.locale'),
        ));

        $this->app->bind(AppearanceRepository::class, EloquentAppearanceRepository::class);
        $this->app->singleton(CurrentAppearance::class);

        // The switches: the row is the decision, the enum is the default, and one read
        // per request answers every nav item and every page guard.
        $this->app->bind(FeatureRepository::class, EloquentFeatureRepository::class);
        // Transient, not a singleton: a switch that was read before an admin turned it
        // would answer the old value for the rest of the process, which is a tests-only
        // surprise today and an Octane surprise later. One small read per resolve.
        $this->app->bind(EnabledFeatures::class);

        // The appearance command owns a transaction and an outbox on the shared
        // connection, not on a context's: bound contextually for the same reason the
        // catalog and enrollment handlers are.
        $this->app->when(ApplyAppearanceHandler::class)->needs(Outbox::class)->give(SharedOutbox::class);
        $this->app->when(ApplyAppearanceHandler::class)->needs(TransactionManager::class)->give(SharedTransactionManager::class);
        $this->app->when(ToggleFeatureHandler::class)->needs(Outbox::class)->give(SharedOutbox::class);
        $this->app->when(ToggleFeatureHandler::class)->needs(TransactionManager::class)->give(SharedTransactionManager::class);

        // Accounts: two doors, one token store, one mail per link. An admin invitation
        // and a forgotten password are the same kind of row, so they share the table.
        $this->app->bind(AccountTokens::class, EloquentAccountTokens::class);
        $this->app->bind(ApiTokens::class, SanctumApiTokens::class);
        // One person, one identity: the address, the password hash and the second factor
        // live on a row both doors point at, which is what makes an admin's address a seat
        // in a course instead of a second account.
        $this->app->bind(Identities::class, EloquentIdentities::class);
        $this->app->bind(AdminAccounts::class, EloquentAdminAccounts::class);
        $this->app->bind(AccountPasswordHasher::class, LaravelAccountPasswordHasher::class);
        $this->app->bind(AdminInvitationMailer::class, LaravelAdminInvitationMailer::class);
        $this->app->bind(PasswordResetMailer::class, LaravelPasswordResetMailer::class);

        $this->app->when(InviteAdminHandler::class)->needs(Outbox::class)->give(SharedOutbox::class);
        $this->app->when(InviteAdminHandler::class)->needs(TransactionManager::class)->give(SharedTransactionManager::class);
        $this->app->when(SetAdminPasswordHandler::class)->needs(Outbox::class)->give(SharedOutbox::class);
        $this->app->when(SetAdminPasswordHandler::class)->needs(TransactionManager::class)->give(SharedTransactionManager::class);
        $this->app->when(RecordImpersonationHandler::class)->needs(Outbox::class)->give(SharedOutbox::class);
        $this->app->when(RecordImpersonationHandler::class)->needs(TransactionManager::class)->give(SharedTransactionManager::class);
        $this->app->when(RemoveAdminAccountHandler::class)->needs(Outbox::class)->give(SharedOutbox::class);
        $this->app->when(RemoveAdminAccountHandler::class)->needs(TransactionManager::class)->give(SharedTransactionManager::class);

        // Ending somebody else's session is the one thing the aggregate cannot do: the
        // sessions live in the framework's store, so the domain asks this port. A token is
        // a session that survives the browser, so it has its own port beside this one.
        $this->app->bind(SessionTerminator::class, LaravelSessionTerminator::class);

        // Second factors: one secret column per account row, the codes that travel by
        // mail, the half-finished sign-in and the half-finished enrolment. All of it
        // behind ports, because the domain is not allowed to know what a cache is.
        $this->app->bind(TwoFactorAccounts::class, EloquentTwoFactorAccounts::class);
        $this->app->bind(EmailCodes::class, fn (): EmailCodes => new CacheEmailCodes($this->twoFactorCache()));
        $this->app->bind(PendingTwoFactor::class, fn (): PendingTwoFactor => new CachePendingTwoFactor($this->twoFactorCache()));
        $this->app->bind(PendingEnrolment::class, fn (): PendingEnrolment => new CachePendingEnrolment($this->twoFactorCache()));
        $this->app->bind(TotpStepGuard::class, fn (): TotpStepGuard => new CacheTotpStepGuard($this->twoFactorCache()));
        $this->app->bind(TotpVerifier::class);
        $this->app->bind(TwoFactorCodeMailer::class, LaravelTwoFactorCodeMailer::class);

        // The three admin writes own a transaction and an outbox on the shared
        // connection, exactly like the account writes above.
        $this->app->when(EnrolAdminTwoFactorHandler::class)->needs(Outbox::class)->give(SharedOutbox::class);
        $this->app->when(EnrolAdminTwoFactorHandler::class)->needs(TransactionManager::class)->give(SharedTransactionManager::class);
        $this->app->when(ChangeAdminTwoFactorMethodHandler::class)->needs(Outbox::class)->give(SharedOutbox::class);
        $this->app->when(ChangeAdminTwoFactorMethodHandler::class)->needs(TransactionManager::class)->give(SharedTransactionManager::class);
        $this->app->when(ClearAdminTwoFactorHandler::class)->needs(Outbox::class)->give(SharedOutbox::class);
        $this->app->when(ClearAdminTwoFactorHandler::class)->needs(TransactionManager::class)->give(SharedTransactionManager::class);

        // The two application services are the sign-in path: same ports, one logger.
        $this->app->bind(TwoFactorChallenge::class);
        $this->app->bind(TwoFactorEnrolment::class);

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
            $registry->register(ToggleFeature::class, ToggleFeatureHandler::class);
            $registry->register(InviteAdmin::class, InviteAdminHandler::class);
            $registry->register(SetAdminPassword::class, SetAdminPasswordHandler::class);
            $registry->register(RecordImpersonation::class, RecordImpersonationHandler::class);
            $registry->register(RemoveAdminAccount::class, RemoveAdminAccountHandler::class);
            $registry->register(EnrolAdminTwoFactor::class, EnrolAdminTwoFactorHandler::class);
            $registry->register(ChangeAdminTwoFactorMethod::class, ChangeAdminTwoFactorMethodHandler::class);
            $registry->register(ClearAdminTwoFactor::class, ClearAdminTwoFactorHandler::class);
        });

        // Both guards resolve their account through this provider, which hides every row
        // that lost its access: a revoked admin cannot sign in, and a session opened a
        // moment ago no longer resolves its user on the next request.
        Auth::provider('active-accounts', function ($app, array $config): ActiveAccountProvider {
            /** @var array{model: class-string} $config */
            return new ActiveAccountProvider($app['hash'], $config['model']);
        });

        $this->app->make(Dispatcher::class)->listen(AppearanceChangeRequested::class, ApplyAppearanceOnAppearanceChangeRequested::class);
        $this->app->make(Dispatcher::class)->listen(FeatureToggleRequested::class, ToggleFeatureOnFeatureToggleRequested::class);
        $this->app->make(Dispatcher::class)->listen(AdminInvitationRequested::class, InviteAdminOnAdminInvitationRequested::class);
        $this->app->make(Dispatcher::class)->listen(AdminPasswordSetRequested::class, SetAdminPasswordOnAdminPasswordSetRequested::class);
        $this->app->make(Dispatcher::class)->listen(AdminImpersonationRequested::class, RecordImpersonationOnAdminImpersonationRequested::class);
        $this->app->make(Dispatcher::class)->listen(AdminRemovalRequested::class, RemoveAdminAccountOnAdminRemovalRequested::class);
        $this->app->make(Dispatcher::class)->listen(AdminTwoFactorEnrolmentRequested::class, EnrolAdminTwoFactorOnAdminTwoFactorEnrolmentRequested::class);
        $this->app->make(Dispatcher::class)->listen(AdminTwoFactorMethodChangeRequested::class, ChangeAdminTwoFactorMethodOnAdminTwoFactorMethodChangeRequested::class);
        $this->app->make(Dispatcher::class)->listen(AdminTwoFactorClearRequested::class, ClearAdminTwoFactorOnAdminTwoFactorClearRequested::class);

        // Saving or clearing an override bumps one version counter, which is the
        // whole cache bust: the next request reads the new values (ADR-0005).
        $bump = function (): void {
            $this->app->make(TranslationCache::class)->bump();
        };

        TranslationRecord::saved($bump);
        TranslationRecord::deleted($bump);

        if ($this->app->runningInConsole()) {
            $this->commands([CreateAdminCommand::class, CreateDevAdminCommand::class, SyncTranslationsCommand::class, RelaySharedOutboxCommand::class, IssueApiTokenCommand::class]);
        }
    }

    /**
     * The store the second factor's between-request state lives in. Null in the config
     * means "wherever the application already caches", which is one Redis in production;
     * the test stack names the database store so the state outlives a request while the
     * default store stays per request, as the browser journey's other specs expect.
     */
    private function twoFactorCache(): CacheRepository
    {
        $store = config('two_factor.cache_store');

        if (is_string($store) && $store !== '') {
            return $this->app->make(CacheFactory::class)->store($store);
        }

        return $this->app->make(CacheRepository::class);
    }
}
