<?php

declare(strict_types=1);

use Vakproef\Catalog\Domain\Content\ContentFields;
use Vakproef\Catalog\Domain\Content\ContentTranslations;
use Vakproef\Catalog\Domain\Content\LessonDetail;
use Vakproef\Catalog\Domain\Content\PublicationReadiness;
use Vakproef\Catalog\Domain\Content\TranslatedText;
use Vakproef\Catalog\Domain\Curriculum;
use Vakproef\Catalog\Domain\Exception\IncompleteTranslation;
use Vakproef\Catalog\Domain\Exception\InvalidLessonMinutes;
use Vakproef\Catalog\Domain\Exception\UnknownContentField;
use Vakproef\Shared\Domain\Id;

/*
 * The content model, in pure PHP: which fields exist, what a duration is, and the one rule
 * that decides whether a course may be seen by a learner at all.
 */

/**
 * A translations store that lives in an array, so the readiness rule is tested without a
 * database: the rule reads the store, so the store is what a test has to hand it.
 */
/**
 * @param  array<string, string>  $values  "type|id|field|locale" => value
 */
function memoryTranslations(array $values = []): ContentTranslations
{
    return new class($values) implements ContentTranslations
    {
        /**
         * @param  array<string, string>  $values  "type|id|field|locale" => value
         */
        public function __construct(private array $values) {}

        public function put(string $entityType, Id $entityId, string $field, string $locale, string $value): void
        {
            $this->values[$entityType.'|'.$entityId->toString().'|'.$field.'|'.$locale] = $value;
        }

        public function text(string $entityType, Id $entityId, string $field): TranslatedText
        {
            $found = [];

            foreach (['nl', 'en'] as $locale) {
                $key = $entityType.'|'.$entityId->toString().'|'.$field.'|'.$locale;

                if (isset($this->values[$key])) {
                    $found[$locale] = $this->values[$key];
                }
            }

            return TranslatedText::of($found);
        }

        public function fields(string $entityType, Id $entityId, array $fields): array
        {
            $all = [];

            foreach ($fields as $field) {
                $all[$field] = $this->text($entityType, $entityId, $field);
            }

            return $all;
        }

        public function forEntities(string $entityType, array $entityIds, array $fields): array
        {
            $all = [];

            foreach ($entityIds as $entityId) {
                $all[$entityId->toString()] = $this->fields($entityType, $entityId, $fields);
            }

            return $all;
        }
    };
}

function wordFor(ContentTranslations $translations, string $type, Id $id, string $field): void
{
    $translations->put($type, $id, $field, 'nl', 'Nederlands');
    $translations->put($type, $id, $field, 'en', 'English');
}

it('knows which fields may be translated, and which are required', function (): void {
    expect(ContentFields::types())->toBe(['course', 'lesson', 'question', 'question_option'])
        ->and(ContentFields::required('course'))->toBe(['title', 'summary'])
        ->and(ContentFields::required('lesson'))->toBe(['title', 'body']);

    ContentFields::assertWritable('lesson', 'body');
    ContentFields::assertWritable('lesson', 'objectives');
    ContentFields::assertWritable('lesson', 'done_when');
    ContentFields::assertWritable('question_option', 'label');

    expect(fn () => ContentFields::assertWritable('lesson', 'subtitle'))->toThrow(UnknownContentField::class)
        ->and(fn () => ContentFields::assertWritable('module', 'title'))->toThrow(UnknownContentField::class)
        ->and(fn () => ContentFields::required('module'))->toThrow(UnknownContentField::class);
});

it('takes a lesson duration between one and six hundred minutes', function (): void {
    expect(LessonDetail::ofMinutes(1)->minutes())->toBe(1)
        ->and(LessonDetail::ofMinutes(600)->minutes())->toBe(600);

    expect(fn () => LessonDetail::ofMinutes(0))->toThrow(InvalidLessonMinutes::class)
        ->and(fn () => LessonDetail::ofMinutes(601))->toThrow(InvalidLessonMinutes::class);
});

it('refuses a course whose required text is missing a locale', function (): void {
    $translations = memoryTranslations();
    $curriculum = Curriculum::none()->withLesson(uuid(10), 'Hands only');

    expect(fn () => PublicationReadiness::assertPublishable(uuid(1), $curriculum, [], $translations))
        ->toThrow(IncompleteTranslation::class);

    foreach (['title', 'summary'] as $field) {
        wordFor($translations, ContentFields::COURSE, uuid(1), $field);
    }

    expect(fn () => PublicationReadiness::assertPublishable(uuid(1), $curriculum, [], $translations))
        ->toThrow(IncompleteTranslation::class);

    wordFor($translations, ContentFields::LESSON, uuid(10), 'title');
    wordFor($translations, ContentFields::LESSON, uuid(10), 'body');

    // Nothing threw: a course whose required text is complete in both locales may be seen
    // by a learner, and that is the whole point of the rule.
    PublicationReadiness::assertPublishable(uuid(1), $curriculum, [], $translations);

    expect($translations->text(ContentFields::COURSE, uuid(1), 'title')->isComplete())->toBeTrue();
});
