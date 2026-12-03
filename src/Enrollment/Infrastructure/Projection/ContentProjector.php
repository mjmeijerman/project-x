<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Projection;

use Vakproef\Enrollment\Infrastructure\Persistence\CourseContentRecord;
use Vakproef\Enrollment\Infrastructure\Persistence\LessonContentRecord;
use Vakproef\Enrollment\Infrastructure\Persistence\ProcessedEventRecord;
use Vakproef\Enrollment\Infrastructure\Persistence\QuestionSetProjectionRecord;
use Vakproef\Shared\Application\TransactionManager;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Event\RehydratedEvent;

/**
 * Copies what a learner reads and answers from Catalog's facts into Enrollment's schema.
 *
 * Same three rules as the curriculum projection, and they are the same three rules on
 * purpose: the relay is the only way in, an event id applies once, and an older version
 * never overwrites a newer row. A question set carries the answer key, so grading reads
 * this context's own table and never asks Catalog while a trainee is waiting.
 */
final readonly class ContentProjector
{
    private const TRANSLATED = 'catalog.content_translated';

    private const LESSON_DETAIL = 'catalog.lesson_detailed';

    private const QUESTION_SET = 'catalog.question_set_changed';

    public function __construct(
        private TransactionManager $transactions,
        private Clock $clock,
    ) {}

    public function handle(RehydratedEvent $event): void
    {
        match ($event->eventName()) {
            self::TRANSLATED => $this->translated($event),
            self::LESSON_DETAIL => $this->lessonDetail($event),
            self::QUESTION_SET => $this->questionSet($event),
            default => null,
        };
    }

    private function translated(RehydratedEvent $event): void
    {
        $payload = $event->payload();

        $entityType = self::text($payload, 'entity_type');
        $entityId = self::text($payload, 'entity_id');
        $field = self::text($payload, 'field');
        $courseId = self::text($payload, 'course_id');
        $translations = self::translations($payload, 'translations');

        $this->transactions->transactional(function () use ($event, $entityType, $entityId, $field, $courseId, $translations): void {
            if (! $this->fresh($event)) {
                return;
            }

            if ($entityType === 'course' && $courseId === $entityId && in_array($field, ['title', 'summary'], true)) {
                $existing = CourseContentRecord::query()->find($courseId);

                // Merged, never replaced: an event carries the locales it knew about when it
                // was written, and delivery order between two writes of the same field is not
                // a promise. Merging makes both orders end in the same row; a later write
                // still wins per locale, because it overwrites the same key.
                CourseContentRecord::query()->updateOrCreate(
                    ['course_id' => $courseId],
                    [
                        'title' => $field === 'title' ? self::merged($existing->title ?? [], $translations) : ($existing->title ?? []),
                        'summary' => $field === 'summary' ? self::merged($existing->summary ?? [], $translations) : ($existing->summary ?? []),
                        'version' => ($existing instanceof CourseContentRecord ? (int) $existing->version : 0) + 1,
                        'source_event_id' => $event->eventId()->toString(),
                        'updated_at' => $this->now(),
                    ],
                );

                return;
            }

            if ($entityType !== 'lesson') {
                return;
            }

            $existing = LessonContentRecord::query()
                ->where('course_id', $courseId)
                ->where('lesson_id', $entityId)
                ->first();

            $attributes = [
                'course_id' => $courseId,
                'lesson_id' => $entityId,
                'source_event_id' => $event->eventId()->toString(),
                'updated_at' => $this->now(),
            ];

            foreach (['title', 'body', 'objectives', 'done_when'] as $known) {
                $attributes[$known] = $field === $known
                    ? self::merged($existing->{$known} ?? [], $translations)
                    : ($existing->{$known} ?? []);
            }

            LessonContentRecord::query()->updateOrCreate(
                ['course_id' => $courseId, 'lesson_id' => $entityId],
                $attributes,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $stored
     * @param  array<string, string>  $arriving
     * @return array<string, string>
     */
    private static function merged(array $stored, array $arriving): array
    {
        $merged = [];

        foreach ($stored as $locale => $value) {
            if (is_string($value)) {
                $merged[(string) $locale] = $value;
            }
        }

        foreach ($arriving as $locale => $value) {
            $merged[$locale] = $value;
        }

        return $merged;
    }

    private function lessonDetail(RehydratedEvent $event): void
    {
        $payload = $event->payload();

        $courseId = self::text($payload, 'course_id');
        $lessonId = self::text($payload, 'lesson_id');
        $minutes = self::number($payload, 'minutes');

        $this->transactions->transactional(function () use ($event, $courseId, $lessonId, $minutes): void {
            if (! $this->fresh($event)) {
                return;
            }

            $existing = LessonContentRecord::query()
                ->where('course_id', $courseId)
                ->where('lesson_id', $lessonId)
                ->first();

            $attributes = [
                'course_id' => $courseId,
                'lesson_id' => $lessonId,
                'source_event_id' => $event->eventId()->toString(),
                'updated_at' => $this->now(),
                'minutes' => $minutes,
            ];

            foreach (['title', 'body', 'objectives', 'done_when'] as $known) {
                $attributes[$known] = $existing->{$known} ?? [];
            }

            LessonContentRecord::query()->updateOrCreate(
                ['course_id' => $courseId, 'lesson_id' => $lessonId],
                $attributes,
            );
        });
    }

    private function questionSet(RehydratedEvent $event): void
    {
        $payload = $event->payload();

        $courseId = self::text($payload, 'course_id');
        $ownerType = self::text($payload, 'owner_type');
        $ownerId = self::text($payload, 'owner_id');
        $version = self::number($payload, 'version');
        $passMark = self::optionalNumber($payload, 'pass_mark');
        $questions = self::rows($payload, 'questions');

        $this->transactions->transactional(function () use ($event, $courseId, $ownerType, $ownerId, $version, $passMark, $questions): void {
            if (! $this->fresh($event)) {
                return;
            }

            $stored = QuestionSetProjectionRecord::query()
                ->where('owner_type', $ownerType)
                ->where('owner_id', $ownerId)
                ->first();

            if ($stored instanceof QuestionSetProjectionRecord && (int) $stored->version >= $version) {
                return;
            }

            QuestionSetProjectionRecord::query()->updateOrCreate(
                ['owner_type' => $ownerType, 'owner_id' => $ownerId],
                [
                    'course_id' => $courseId,
                    'pass_mark' => $passMark,
                    'questions' => $questions,
                    'version' => $version,
                    'source_event_id' => $event->eventId()->toString(),
                    'updated_at' => $this->now(),
                ],
            );
        });
    }

    private function fresh(RehydratedEvent $event): bool
    {
        return ProcessedEventRecord::query()->insertOrIgnore([
            'event_id' => $event->eventId()->toString(),
            'processed_at' => $this->now(),
        ]) > 0;
    }

    private function now(): string
    {
        return $this->clock->now()->format('Y-m-d H:i:s');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function text(array $payload, string $key): string
    {
        $value = $payload[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function number(array $payload, string $key): int
    {
        return (int) ($payload[$key] ?? 0);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function optionalNumber(array $payload, string $key): ?int
    {
        $value = $payload[$key] ?? null;

        return $value === null ? null : (int) $value;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private static function translations(array $payload, string $key): array
    {
        $value = $payload[$key] ?? [];

        if (! is_array($value)) {
            return [];
        }

        $translations = [];

        foreach ($value as $locale => $text) {
            if (is_string($locale) && is_string($text)) {
                $translations[$locale] = $text;
            }
        }

        return $translations;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private static function rows(array $payload, string $key): array
    {
        $value = $payload[$key] ?? [];

        if (! is_array($value)) {
            return [];
        }

        $rows = [];

        foreach ($value as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
