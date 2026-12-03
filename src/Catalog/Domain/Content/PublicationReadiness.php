<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Content;

use Vakproef\Catalog\Domain\Curriculum;
use Vakproef\Catalog\Domain\Exception\IncompleteTranslation;
use Vakproef\Catalog\Domain\Quiz\Question;
use Vakproef\Catalog\Domain\Quiz\QuestionSet;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Domain\Translation\Locale;

/**
 * The rule that keeps a half-translated course out of the catalogue.
 *
 * It is a domain rule and not a panel hint: publishing asks it, the panel asks the same
 * object, and a seeder that writes rows straight into the tables is refused by it too,
 * because it reads the store rather than trusting the caller.
 *
 * Required: the course title and summary, every lesson's title and body, every question's
 * prompt and explanation, and every option's label - each in every shipped locale. The
 * objectives and the "done when" list are welcome, and not required for a course to be
 * readable.
 */
final class PublicationReadiness
{
    private function __construct() {}

    /**
     * @param  list<QuestionSet>  $sets
     */
    public static function assertPublishable(Id $courseId, Curriculum $curriculum, array $sets, ContentTranslations $translations): void
    {
        self::assertText(ContentFields::COURSE, $courseId, ContentFields::required(ContentFields::COURSE), $translations);

        foreach ($curriculum->lessons() as $lesson) {
            self::assertText(ContentFields::LESSON, $lesson->id(), ContentFields::required(ContentFields::LESSON), $translations);
        }

        foreach ($sets as $set) {
            foreach ($set->questions() as $question) {
                self::assertQuestion($question, $translations);
            }
        }
    }

    /**
     * @param  list<string>  $fields
     */
    public static function assertText(string $entityType, Id $entityId, array $fields, ContentTranslations $translations): void
    {
        foreach ($fields as $field) {
            $missing = $translations->text($entityType, $entityId, $field)->missing(Locale::SHIPPED);

            if ($missing !== []) {
                throw IncompleteTranslation::for($entityType, $entityId->toString(), $field, $missing);
            }
        }
    }

    private static function assertQuestion(Question $question, ContentTranslations $translations): void
    {
        self::assertText(ContentFields::QUESTION, $question->id(), ContentFields::required(ContentFields::QUESTION), $translations);

        foreach ($question->options() as $option) {
            self::assertText(ContentFields::OPTION, $option->id(), ContentFields::required(ContentFields::OPTION), $translations);
        }
    }
}
