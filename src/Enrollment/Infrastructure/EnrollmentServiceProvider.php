<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Vakproef\Enrollment\Application\Command\CancelEnrollment;
use Vakproef\Enrollment\Application\Command\CancelEnrollmentHandler;
use Vakproef\Enrollment\Application\Command\CompleteLesson;
use Vakproef\Enrollment\Application\Command\CompleteLessonHandler;
use Vakproef\Enrollment\Application\Command\EnrollLearner;
use Vakproef\Enrollment\Application\Command\EnrollLearnerHandler;
use Vakproef\Enrollment\Application\Command\RecordQuizAttempt;
use Vakproef\Enrollment\Application\Command\RecordQuizAttemptHandler;
use Vakproef\Enrollment\Application\Command\ToggleChecklistItem;
use Vakproef\Enrollment\Application\Command\ToggleChecklistItemHandler;
use Vakproef\Enrollment\Application\Command\WithdrawEnrollment;
use Vakproef\Enrollment\Application\Command\WithdrawEnrollmentHandler;
use Vakproef\Enrollment\Application\CourseCurriculum;
use Vakproef\Enrollment\Application\Listener\CancelEnrollmentOnEnrollmentCancellationRequested;
use Vakproef\Enrollment\Application\Listener\CompleteLessonOnLessonCompletionRequested;
use Vakproef\Enrollment\Application\Listener\EnrollLearnerOnEnrollmentRequested;
use Vakproef\Enrollment\Application\Listener\EnrollLearnerOnTraineeInvited;
use Vakproef\Enrollment\Application\Listener\RecordQuizAttemptOnQuizAttemptRequested;
use Vakproef\Enrollment\Application\Listener\ToggleChecklistItemOnLessonChecklistItemToggleRequested;
use Vakproef\Enrollment\Application\Listener\WithdrawEnrollmentOnEnrollmentWithdrawalRequested;
use Vakproef\Enrollment\Application\Query\FindEnrollment;
use Vakproef\Enrollment\Application\Query\LearnerCourses;
use Vakproef\Enrollment\Application\Query\ReadCourseMaterial;
use Vakproef\Enrollment\Application\Query\ReadLessonChecklist;
use Vakproef\Enrollment\Application\Query\ReadQuiz;
use Vakproef\Enrollment\Domain\ChecklistRepository;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Enrollment\Domain\Event\EnrollmentCancellationRequested;
use Vakproef\Enrollment\Domain\Event\EnrollmentRequested;
use Vakproef\Enrollment\Domain\Event\EnrollmentWithdrawalRequested;
use Vakproef\Enrollment\Domain\Event\LessonChecklistItemToggleRequested;
use Vakproef\Enrollment\Domain\Event\LessonCompletionRequested;
use Vakproef\Enrollment\Domain\Event\QuizAttemptRequested;
use Vakproef\Enrollment\Domain\Quiz\QuizCatalog;
use Vakproef\Enrollment\Infrastructure\Console\RelayOutboxCommand;
use Vakproef\Enrollment\Infrastructure\Http\EnrollmentPolicy;
use Vakproef\Enrollment\Infrastructure\Persistence\DatabaseOutbox;
use Vakproef\Enrollment\Infrastructure\Persistence\EloquentChecklistRepository;
use Vakproef\Enrollment\Infrastructure\Persistence\EloquentEnrollmentRepository;
use Vakproef\Enrollment\Infrastructure\Persistence\ProjectionCourseContent;
use Vakproef\Enrollment\Infrastructure\Persistence\ProjectionLearnerCourses;
use Vakproef\Enrollment\Infrastructure\Persistence\ProjectionLessonChecklist;
use Vakproef\Enrollment\Infrastructure\Persistence\ProjectionQuiz;
use Vakproef\Enrollment\Infrastructure\Persistence\ProjectionQuizCatalog;
use Vakproef\Enrollment\Infrastructure\Persistence\RepositoryEnrollmentFinder;
use Vakproef\Enrollment\Infrastructure\Projection\ContentProjector;
use Vakproef\Enrollment\Infrastructure\Projection\CourseCurriculumProjector;
use Vakproef\Enrollment\Infrastructure\Projection\ProjectionCourseCurriculum;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Domain\Event\RehydratedEvent;
use Vakproef\Shared\Infrastructure\CommandHandlerRegistry;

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
            $registry->register(CancelEnrollment::class, CancelEnrollmentHandler::class);
            $registry->register(RecordQuizAttempt::class, RecordQuizAttemptHandler::class);
            $registry->register(WithdrawEnrollment::class, WithdrawEnrollmentHandler::class);
            $registry->register(ToggleChecklistItem::class, ToggleChecklistItemHandler::class);
        });

        $this->app->bind(EnrollmentRepository::class, EloquentEnrollmentRepository::class);
        $this->app->bind(ChecklistRepository::class, EloquentChecklistRepository::class);
        $this->app->bind(ReadLessonChecklist::class, ProjectionLessonChecklist::class);
        $this->app->bind(FindEnrollment::class, RepositoryEnrollmentFinder::class);
        $this->app->bind(Outbox::class, DatabaseOutbox::class);
        $this->app->bind(CourseCurriculum::class, ProjectionCourseCurriculum::class);
        $this->app->bind(LearnerCourses::class, ProjectionLearnerCourses::class);
        $this->app->bind(QuizCatalog::class, ProjectionQuizCatalog::class);
        $this->app->bind(ReadQuiz::class, ProjectionQuiz::class);
        $this->app->bind(ReadCourseMaterial::class, ProjectionCourseContent::class);
    }

    public function boot(): void
    {
        $this->app->make(Dispatcher::class)->listen(EnrollmentRequested::class, EnrollLearnerOnEnrollmentRequested::class);
        $this->app->make(Dispatcher::class)->listen(LessonCompletionRequested::class, CompleteLessonOnLessonCompletionRequested::class);
        $this->app->make(Dispatcher::class)->listen(LessonChecklistItemToggleRequested::class, ToggleChecklistItemOnLessonChecklistItemToggleRequested::class);
        $this->app->make(Dispatcher::class)->listen(EnrollmentCancellationRequested::class, CancelEnrollmentOnEnrollmentCancellationRequested::class);
        $this->app->make(Dispatcher::class)->listen(EnrollmentWithdrawalRequested::class, WithdrawEnrollmentOnEnrollmentWithdrawalRequested::class);
        $this->app->make(Dispatcher::class)->listen(RehydratedEvent::class, CourseCurriculumProjector::class);
        $this->app->make(Dispatcher::class)->listen(RehydratedEvent::class, ContentProjector::class);
        $this->app->make(Dispatcher::class)->listen(QuizAttemptRequested::class, RecordQuizAttemptOnQuizAttemptRequested::class);
        // The reservation Trainee made, arriving through its outbox.
        $this->app->make(Dispatcher::class)->listen(RehydratedEvent::class, EnrollLearnerOnTraineeInvited::class);

        Gate::policy(Enrollment::class, EnrollmentPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RelayOutboxCommand::class]);
        }
    }
}
