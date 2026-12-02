<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure;

use Credentia\Enrollment\Application\Command\CompleteLesson;
use Credentia\Enrollment\Application\Command\CompleteLessonHandler;
use Credentia\Enrollment\Application\Command\EnrollLearner;
use Credentia\Enrollment\Application\Command\EnrollLearnerHandler;
use Credentia\Enrollment\Application\Command\RetryOutboxMessage;
use Credentia\Enrollment\Application\Command\RetryOutboxMessageHandler;
use Credentia\Enrollment\Application\CourseCurriculum;
use Credentia\Enrollment\Application\Listener\CompleteLessonOnLessonCompletionRequested;
use Credentia\Enrollment\Application\Listener\EnrollLearnerOnEnrollmentRequested;
use Credentia\Enrollment\Application\Listener\RetryOutboxMessageOnOutboxRetryRequested;
use Credentia\Enrollment\Application\Query\FindEnrollment;
use Credentia\Enrollment\Domain\Enrollment;
use Credentia\Enrollment\Domain\EnrollmentRepository;
use Credentia\Enrollment\Domain\Event\EnrollmentRequested;
use Credentia\Enrollment\Domain\Event\LessonCompletionRequested;
use Credentia\Enrollment\Domain\Event\OutboxRetryRequested;
use Credentia\Enrollment\Infrastructure\Console\RelayOutboxCommand;
use Credentia\Enrollment\Infrastructure\Http\EnrollmentPolicy;
use Credentia\Enrollment\Infrastructure\Persistence\DatabaseOutbox;
use Credentia\Enrollment\Infrastructure\Persistence\EloquentEnrollmentRepository;
use Credentia\Enrollment\Infrastructure\Persistence\RepositoryEnrollmentFinder;
use Credentia\Enrollment\Infrastructure\Projection\CourseCurriculumProjector;
use Credentia\Enrollment\Infrastructure\Projection\ProjectionCourseCurriculum;
use Credentia\Shared\Application\Outbox;
use Credentia\Shared\Domain\Event\RehydratedEvent;
use Credentia\Shared\Infrastructure\CommandHandlerRegistry;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * The enrollment context's own wiring: its handlers, its listeners, its policy, and
 * the projection that carries Catalog's curriculum into this context.
 *
 * The projection listens for RehydratedEvent - the relay's message - and not for
 * Catalog's event class: the outbox is the only door into another context.
 */
final class EnrollmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->afterResolving(CommandHandlerRegistry::class, function (CommandHandlerRegistry $registry): void {
            $registry->register(EnrollLearner::class, EnrollLearnerHandler::class);
            $registry->register(CompleteLesson::class, CompleteLessonHandler::class);
            $registry->register(RetryOutboxMessage::class, RetryOutboxMessageHandler::class);
        });

        $this->app->bind(EnrollmentRepository::class, EloquentEnrollmentRepository::class);
        $this->app->bind(FindEnrollment::class, RepositoryEnrollmentFinder::class);
        $this->app->bind(Outbox::class, DatabaseOutbox::class);
        $this->app->bind(CourseCurriculum::class, ProjectionCourseCurriculum::class);
    }

    public function boot(): void
    {
        $this->app->make(Dispatcher::class)->listen(EnrollmentRequested::class, EnrollLearnerOnEnrollmentRequested::class);
        $this->app->make(Dispatcher::class)->listen(LessonCompletionRequested::class, CompleteLessonOnLessonCompletionRequested::class);
        $this->app->make(Dispatcher::class)->listen(OutboxRetryRequested::class, RetryOutboxMessageOnOutboxRetryRequested::class);
        $this->app->make(Dispatcher::class)->listen(RehydratedEvent::class, CourseCurriculumProjector::class);

        Gate::policy(Enrollment::class, EnrollmentPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RelayOutboxCommand::class]);
        }
    }
}
