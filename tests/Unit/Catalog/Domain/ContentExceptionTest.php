<?php

declare(strict_types=1);

use Vakproef\Catalog\Domain\Exception\ContentNotFound;
use Vakproef\Catalog\Domain\Exception\IncompleteTranslation;
use Vakproef\Catalog\Domain\Exception\InvalidLessonMinutes;
use Vakproef\Catalog\Domain\Exception\QuestionSetNotFound;
use Vakproef\Catalog\Domain\Exception\UnknownContentField;

/*
 * A refusal has to name what is wrong: "this course is incomplete" sends an admin hunting
 * through tabs, while "lesson 42 has no body en" tells them where to type.
 */

it('names the resource that is missing', function (): void {
    $content = ContentNotFound::of('lesson', uuid(10)->toString());
    $set = QuestionSetNotFound::for('lesson', uuid(10)->toString());

    expect($content->errorCode())->toBe('content_not_found')
        ->and($content->getMessage())->toContain('lesson', uuid(10)->toString())
        ->and($set->errorCode())->toBe('question_set_not_found')
        ->and($set->getMessage())->toContain(uuid(10)->toString());
});

it('names the field and the locales a publish is still missing', function (): void {
    $exception = IncompleteTranslation::for('lesson', uuid(10)->toString(), 'body', ['nl', 'en']);

    expect($exception->errorCode())->toBe('incomplete_translation')
        ->and($exception->getMessage())->toContain('lesson')
        ->and($exception->getMessage())->toContain('body')
        ->and($exception->getMessage())->toContain('nl/en');
});

it('lets the panel name the field and the locales without reading the message', function (): void {
    // The domain says what is wrong in English; the panel says it in Dutch, names the
    // field the admin has to fill in, and links to it. That needs the parts, not a sentence.
    $exception = IncompleteTranslation::for('course', uuid(3)->toString(), 'title', ['en']);

    expect($exception->field())->toBe('title')
        ->and($exception->locales())->toBe(['en'])
        ->and($exception->errorCode())->toBe('incomplete_translation');
});

it('names the duration and the field that cannot be translated', function (): void {
    $minutes = InvalidLessonMinutes::because(0);
    $field = UnknownContentField::named('lesson', 'subtitle');

    expect($minutes->errorCode())->toBe('invalid_lesson_minutes')
        ->and($minutes->getMessage())->toContain('1 and 600')
        ->and($field->errorCode())->toBe('unknown_content_field')
        ->and($field->getMessage())->toContain('lesson.subtitle');
});
