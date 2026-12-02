<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure;

use Credentia\Shared\Application\ChainGuard;
use Credentia\Shared\Application\CommandBus;
use Credentia\Shared\Application\CorrelationContext;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Application\TransactionManager;
use Credentia\Shared\Domain\Clock;
use Illuminate\Support\ServiceProvider;

/**
 * Wiring for the messaging core: one guard, one correlation id, one dispatcher
 * and one command bus per application instance (i.e. per incoming request).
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
    }
}
