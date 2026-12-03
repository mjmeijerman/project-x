<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Command;

use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Enrollment\Domain\Exception\EnrollmentNotFound;
use Vakproef\Enrollment\Domain\Exception\QuizNotFound;
use Vakproef\Enrollment\Domain\Quiz\AnswerSheet;
use Vakproef\Enrollment\Domain\Quiz\Attempt;
use Vakproef\Enrollment\Domain\Quiz\ProjectedQuestionSet;
use Vakproef\Enrollment\Domain\Quiz\QuizCatalog;
use Vakproef\Shared\Application\CommandHandler;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Application\Exception\UnexpectedCommand;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Grades one submission and records what came out.
 *
 * The score is computed from the stored answer key and the submitted answers, never from
 * anything the page said about itself. A lesson quiz completes its lesson; the final exam
 * completes the course when the score reaches the course's pass mark, through the same
 * EnrollmentCompleted fact every certificate has always hung from.
 */
final readonly class RecordQuizAttemptHandler implements CommandHandler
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
        if (! $command instanceof RecordQuizAttempt) {
            throw UnexpectedCommand::for(RecordQuizAttempt::class, $command::class);
        }

        /** @var list<DomainEvent> $events */
        $events = $this->transactions->transactional(function () use ($command): array {
            $enrollment = $this->enrollments->get($command->enrollmentId);

            if ($enrollment === null) {
                throw EnrollmentNotFound::withId($command->enrollmentId);
            }

            $isExam = $command->ownerType === Attempt::EXAM;

            $set = $isExam
                ? $this->quizzes->finalExam($enrollment->courseId())
                : $this->quizzes->lessonQuiz($enrollment->courseId(), $command->ownerId);

            if (! $set instanceof ProjectedQuestionSet || $set->isEmpty()) {
                throw QuizNotFound::for($command->ownerType, $command->ownerId);
            }

            $sheet = new AnswerSheet($command->answers);

            $sheet->assertComplete($set->questionIds());

            $score = $sheet->score($set->answerKey());

            $passed = $isExam ? self::passes($set, $score->basisPoints()) : true;

            $now = $this->clock->now();

            $enrollment->recordAttempt(
                new Attempt(Id::generate(), $command->ownerType, $command->ownerId, $command->answers, $score, $passed, $now),
                $now,
            );

            if (! $isExam) {
                $enrollment->completeLesson($command->ownerId, $now, $this->quizzes->finalExam($enrollment->courseId()) !== null);
            }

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

    /**
     * The pass mark is the course's own number; a set without one is not graded.
     */
    private static function passes(ProjectedQuestionSet $set, int $basisPoints): bool
    {
        $passMark = $set->passMark();

        return $passMark !== null && $basisPoints >= $passMark * 100;
    }
}
