<?php

declare(strict_types=1);

use Credentia\Enrollment\Domain\CompletionRecord;
use Credentia\Enrollment\Domain\Exception\InvalidLearnerName;
use Credentia\Enrollment\Domain\Learner;
use Credentia\Enrollment\Domain\LearnerName;
use Credentia\Enrollment\Domain\Prerequisite;
use Credentia\Enrollment\Domain\Progress;

it('compares learners by identity', function (): void {
    expect((new Learner(uuid(1)))->id()->equals(uuid(1)))->toBeTrue()
        ->and((new Learner(uuid(1)))->equals(new Learner(uuid(1))))->toBeTrue()
        ->and((new Learner(uuid(1)))->equals(new Learner(uuid(2))))->toBeFalse();
});

it('describes one completed lesson', function (): void {
    $progress = new Progress(uuid(1), uuid(10), at('2026-01-02 10:00:00'));

    expect($progress->enrollmentId()->equals(uuid(1)))->toBeTrue()
        ->and($progress->lessonId()->equals(uuid(10)))->toBeTrue()
        ->and($progress->completedAt())->toEqual(at('2026-01-02 10:00:00'))
        ->and($progress->isFor(uuid(10)))->toBeTrue()
        ->and($progress->isFor(uuid(11)))->toBeFalse();
});

it('keeps a prerequisite rule and checks it against completed lessons', function (): void {
    $prerequisite = new Prerequisite(uuid(11), [uuid(10), uuid(12)]);

    expect($prerequisite->lessonId()->equals(uuid(11)))->toBeTrue()
        ->and($prerequisite->requiredLessons())->toHaveCount(2)
        ->and($prerequisite->appliesTo(uuid(11)))->toBeTrue()
        ->and($prerequisite->appliesTo(uuid(10)))->toBeFalse()
        ->and($prerequisite->isSatisfiedBy([uuid(10), uuid(12)]))->toBeTrue()
        ->and($prerequisite->isSatisfiedBy([uuid(10)]))->toBeFalse()
        ->and($prerequisite->isSatisfiedBy([]))->toBeFalse();
});

it('treats an empty prerequisite as satisfied by nothing at all', function (): void {
    $prerequisite = Prerequisite::none(uuid(10));

    expect($prerequisite->requiredLessons())->toBe([])
        ->and($prerequisite->isSatisfiedBy([]))->toBeTrue();
});

it('records the moment an enrollment was completed', function (): void {
    $record = new CompletionRecord(uuid(1), at('2026-01-02 10:00:00'), 3);

    expect($record->enrollmentId()->equals(uuid(1)))->toBeTrue()
        ->and($record->completedAt())->toEqual(at('2026-01-02 10:00:00'))
        ->and($record->lessonCount())->toBe(3);
});

it('keeps the learner name as one clean line, because a certificate prints it', function (): void {
    $name = LearnerName::fromString("  Anna \n de   Vries  ");

    expect($name->toString())->toBe('Anna de Vries')
        ->and((string) $name)->toBe('Anna de Vries')
        ->and($name->equals(LearnerName::fromString('Anna de Vries')))->toBeTrue()
        ->and($name->equals(LearnerName::fromString('Bram Jansen')))->toBeFalse();
});

it('refuses a name it could not print', function (string $value): void {
    expect(fn (): LearnerName => LearnerName::fromString($value))
        ->toThrow(InvalidLearnerName::class);
})->with([
    'empty' => '',
    'only spaces' => "   \n\t ",
    'too long' => str_repeat('a', 121),
    'control characters' => "Anna\x07 de Vries",
]);
