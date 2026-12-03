<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Command;

use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Enrollment\Domain\Exception\EnrollmentNotFound;
use Vakproef\Enrollment\Domain\Exception\LessonRequiresQuiz;
use Vakproef\Enrollment\Domain\Quiz\QuizCatalog;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;

final readonly class CompleteLessonHandler implements CommandHandler
{
    public function __construct(
        private EnrollmentRepository $enrollments,
        private QuizCatalog $quizzes,
        private Outbox $outbox,
        private TransactionManager $transactions,
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    public function handle(Command $command): void
    {
        if (! $command instanceof CompleteLesson) {
            throw UnexpectedCommand::for(CompleteLesson::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $enrollment = $this->enrollments->get($command->enrollmentId);

            if ($enrollment === null) {
                throw EnrollmentNotFound::withId($command->enrollmentId);
            }

            // A lesson with questions is finished by answering them. The button that
            // marks a lesson done stays available for the lessons that have none.
            if ($this->quizzes->lessonQuiz($enrollment->courseId(), $command->lessonId) !== null) {
                throw LessonRequiresQuiz::for($enrollment->id(), $command->lessonId);
            }

            $enrollment->completeLesson(
                $command->lessonId,
                $this->clock->now(),
                $this->quizzes->finalExam($enrollment->courseId()) !== null,
            );

            $this->enrollments->save($enrollment);

            $events = $enrollment->pullEvents();

            foreach ($events as $event) {
                $this->outbox->record($event);
            }

            return $events;
        });

        foreach ($events as $event) {
            $this->events->dispatch($event);
        }
    }
}
