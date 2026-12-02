<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure;

use Credentia\Enrollment\Application\Command\CompleteLesson;
use Credentia\Enrollment\Application\Command\CompleteLessonHandler;
use Credentia\Enrollment\Application\Command\EnrollLearner;
use Credentia\Enrollment\Application\Command\EnrollLearnerHandler;
use Credentia\Enrollment\Application\Listener\CompleteLessonOnLessonCompletionRequested;
use Credentia\Enrollment\Application\Listener\EnrollLearnerOnEnrollmentRequested;
use Credentia\Enrollment\Application\Query\FindEnrollment;
use Credentia\Enrollment\Domain\Enrollment;
use Credentia\Enrollment\Domain\EnrollmentRepository;
use Credentia\Enrollment\Domain\Event\EnrollmentRequested;
use Credentia\Enrollment\Domain\Event\LessonCompletionRequested;
use Credentia\Enrollment\Infrastructure\Console\RelayOutboxCommand;
use Credentia\Enrollment\Infrastructure\Http\EnrollmentPolicy;
use Credentia\Enrollment\Infrastructure\Persistence\DatabaseOutbox;
use Credentia\Enrollment\Infrastructure\Persistence\EloquentEnrollmentRepository;
use Credentia\Enrollment\Infrastructure\Persistence\RepositoryEnrollmentFinder;
use Credentia\Shared\Application\Outbox;
use Credentia\Shared\Infrastructure\CommandHandlerRegistry;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * The enrollment context's own wiring: its handlers, its listeners, its policy.
 */
final class EnrollmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->afterResolving(CommandHandlerRegistry::class, function (CommandHandlerRegistry $registry): void {
            $registry->register(EnrollLearner::class, EnrollLearnerHandler::class);
            $registry->register(CompleteLesson::class, CompleteLessonHandler::class);
        });

        $this->app->bind(EnrollmentRepository::class, EloquentEnrollmentRepository::class);
        $this->app->bind(FindEnrollment::class, RepositoryEnrollmentFinder::class);
        $this->app->bind(Outbox::class, DatabaseOutbox::class);
    }

    public function boot(): void
    {
        $this->app->make(Dispatcher::class)->listen(EnrollmentRequested::class, EnrollLearnerOnEnrollmentRequested::class);
        $this->app->make(Dispatcher::class)->listen(LessonCompletionRequested::class, CompleteLessonOnLessonCompletionRequested::class);

        Gate::policy(Enrollment::class, EnrollmentPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RelayOutboxCommand::class]);
        }
    }
}
