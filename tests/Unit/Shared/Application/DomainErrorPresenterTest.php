<?php

declare(strict_types=1);

use Tests\Support\DomainExceptions;
use Vakproef\Catalog\Domain\Exception\CourseCannotBePublishedWithoutLessons;
use Vakproef\Shared\Application\Exception\DomainError;
use Vakproef\Shared\Application\Exception\DomainErrorPresenter;
use Vakproef\Shared\Application\Translation\TranslatesMessages;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Exception\MissingResource;

/*
 * The one mapping. The translator is a fake that reads the shipped lang file, so the
 * test pins the sentence a user reads without booting Laravel.
 */

function presenterFor(string $locale = 'nl'): DomainErrorPresenter
{
    $sentences = DomainExceptions::sentences($locale);

    return new DomainErrorPresenter(new class($sentences) implements TranslatesMessages
    {
        /**
         * @param  array<string, string>  $sentences
         */
        public function __construct(private readonly array $sentences) {}

        public function trans(string $key): string
        {
            return $this->sentences[str_replace('errors.', '', $key)] ?? $key;
        }
    });
}

it('presents every domain rule violation as a 409 with its own code and sentence', function (): void {
    $presenter = presenterFor('nl');
    $sentences = DomainExceptions::sentences('nl');
    $seen = 0;

    foreach (DomainExceptions::all() as $class) {
        $error = DomainExceptions::instance($class);

        if (! $error instanceof DomainRuleViolation) {
            continue;
        }

        $seen++;

        $presented = $presenter->present($error);

        expect($presented)->toBeInstanceOf(DomainError::class)
            ->and($presented?->code)->toBe($error->errorCode())
            ->and($presented?->message)->toBe($sentences[$error->errorCode()])
            ->and($presented?->status)->toBe(409);
    }

    expect($seen)->toBeGreaterThan(15);
});

it('presents a missing resource as a 404, because the resource is not the caller\'s mistake', function (): void {
    $presenter = presenterFor('nl');
    $sentences = DomainExceptions::sentences('nl');
    $seen = 0;

    foreach (DomainExceptions::all() as $class) {
        $error = DomainExceptions::instance($class);

        if (! $error instanceof MissingResource) {
            continue;
        }

        $seen++;

        $presented = $presenter->present($error);

        expect($presented?->code)->toBe($error->errorCode())
            ->and($presented?->message)->toBe($sentences[$error->errorCode()])
            ->and($presented?->status)->toBe(404);
    }

    // Enrollment's not-found, course-not-found and lesson-not-in-curriculum,
    // Certification's, Trainee's invitation-not-found, Shared's account-not-found, and the
    // quiz and content lookups: a link nobody can match is a 404, not a 403.
    expect($seen)->toBe(9);
});

it('refuses to present an exception the domain did not declare', function (): void {
    expect(presenterFor()->present(new RuntimeException('the database is on fire')))->toBeNull()
        ->and(presenterFor()->present(new LogicException('a bug')))->toBeNull();
});

it('answers with the sentence of the requested locale', function (): void {
    $dutch = presenterFor('nl')->present(DomainExceptions::instance(CourseCannotBePublishedWithoutLessons::class));
    $english = presenterFor('en')->present(DomainExceptions::instance(CourseCannotBePublishedWithoutLessons::class));

    expect($dutch?->message)->toBe('Deze cursus heeft nog geen lessen, dus er valt niets te publiceren.')
        ->and($english?->message)->toBe('This course has no lessons yet, so there is nothing to publish.');
});

it('keeps the response shape the API already answered with', function (): void {
    $presented = presenterFor('nl')->present(DomainExceptions::instance(CourseCannotBePublishedWithoutLessons::class));

    expect($presented?->toArray())->toBe([
        'error' => 'course_has_no_lessons',
        'message' => 'Deze cursus heeft nog geen lessen, dus er valt niets te publiceren.',
    ]);
});
