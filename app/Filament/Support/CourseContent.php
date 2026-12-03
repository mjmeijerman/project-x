<?php

declare(strict_types=1);

namespace App\Filament\Support;

use Vakproef\Catalog\Domain\Content\ContentFields;
use Vakproef\Catalog\Domain\Content\ContentTranslations;
use Vakproef\Catalog\Domain\Content\LessonDetail;
use Vakproef\Catalog\Domain\Content\LessonDetails;
use Vakproef\Catalog\Domain\Event\ContentTranslationRequested;
use Vakproef\Catalog\Domain\Event\LessonDetailRequested;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Domain\Translation\Locale;

/**
 * The panel's view of the text a course and its lessons carry.
 *
 * Two directions, one mechanism: what the form starts with is read through the same
 * translations port the learner pages read, and every write is an intent event, never a
 * save. The panel is a caller of the write path, not a second one.
 */
final readonly class CourseContent
{
    public function __construct(
        private ContentTranslations $translations,
        private LessonDetails $details,
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    /**
     * @return array<string, string>
     */
    public function courseDefaults(Id $courseId): array
    {
        return $this->defaults(ContentFields::COURSE, $courseId, ['title', 'summary']);
    }

    /**
     * @return array<string, string>
     */
    public function lessonDefaults(Id $courseId, Id $lessonId): array
    {
        $defaults = $this->defaults(ContentFields::LESSON, $lessonId, ['title', 'body', 'objectives', 'done_when']);
        $minutes = $this->details->minutes($courseId, $lessonId);

        $defaults['minutes'] = $minutes === null ? '' : (string) $minutes;

        return $defaults;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveCourse(Id $courseId, array $data): void
    {
        $this->write(ContentFields::COURSE, $courseId, $courseId, ['title', 'summary'], $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveLesson(Id $courseId, Id $lessonId, array $data): void
    {
        $this->write(ContentFields::LESSON, $courseId, $lessonId, ['title', 'body', 'objectives', 'done_when'], $data);

        $minutes = $data['minutes'] ?? null;

        if (is_numeric($minutes)) {
            $this->events->dispatch(new LessonDetailRequested(
                Id::generate(),
                $this->clock->now(),
                $courseId,
                $lessonId,
                LessonDetail::ofMinutes((int) $minutes)->minutes(),
            ));
        }
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, string>
     */
    private function defaults(string $type, Id $entityId, array $fields): array
    {
        $values = [];

        foreach ($this->translations->fields($type, $entityId, $fields) as $field => $text) {
            foreach ($text->values() as $locale => $value) {
                $values[$field.'_'.$locale] = $value;
            }
        }

        return $values;
    }

    /**
     * @param  list<string>  $fields
     * @param  array<string, mixed>  $data
     */
    private function write(string $type, Id $courseId, Id $entityId, array $fields, array $data): void
    {
        foreach ($fields as $field) {
            foreach (Locale::SHIPPED as $locale) {
                $value = $data[$field.'_'.$locale] ?? null;

                if (! is_string($value) || trim($value) === '') {
                    continue;
                }

                $this->events->dispatch(new ContentTranslationRequested(
                    Id::generate(),
                    $this->clock->now(),
                    $courseId,
                    $type,
                    $entityId,
                    $field,
                    $locale,
                    $value,
                ));
            }
        }
    }
}
