<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Event;

use Vakproef\Catalog\Domain\Quiz\PassMark;
use Vakproef\Catalog\Domain\Quiz\Question;
use Vakproef\Catalog\Domain\Quiz\QuestionSet;
use Vakproef\Catalog\Domain\Quiz\SetOwner;
use Vakproef\Shared\Domain\Id;

/**
 * The wire shape of a question set, in one place.
 *
 * A set travels as its whole snapshot - every question, every option, every locale and
 * which option is correct - so the consumer never asks this context a follow-up question
 * and a re-delivered older event can be recognised by its version.
 */
final class QuestionSetPayload
{
    private function __construct() {}

    /**
     * @return array<string, mixed>
     */
    public static function of(QuestionSet $set): array
    {
        return self::snapshot($set->id(), $set->courseId(), $set->owner(), $set->questions(), $set->passMark(), $set->version());
    }

    /**
     * @param  list<Question>  $questions
     * @return array<string, mixed>
     */
    public static function snapshot(
        Id $setId,
        Id $courseId,
        SetOwner $owner,
        array $questions,
        ?PassMark $passMark,
        int $version,
    ): array {
        $entries = [];

        foreach ($questions as $question) {
            $entries[] = self::question($question);
        }

        return [
            'set_id' => $setId->toString(),
            'course_id' => $courseId->toString(),
            'owner_type' => $owner->type(),
            'owner_id' => $owner->id()->toString(),
            'pass_mark' => $passMark?->percent(),
            'questions' => $entries,
            'version' => $version,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function question(Question $question): array
    {
        $options = [];

        foreach ($question->options() as $option) {
            $options[] = [
                'option_id' => $option->id()->toString(),
                'position' => $option->position(),
                'label' => $option->label()->values(),
            ];
        }

        return [
            'question_id' => $question->id()->toString(),
            'position' => $question->position(),
            'prompt' => $question->prompt()->values(),
            'explanation' => $question->explanation()->values(),
            'correct_option_id' => $question->correctOptionId()->toString(),
            'options' => $options,
        ];
    }
}
