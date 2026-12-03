<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Infrastructure\Persistence;

use Vakproef\Catalog\Domain\Content\ContentFields;
use Vakproef\Catalog\Domain\Content\ContentTranslations;
use Vakproef\Catalog\Domain\Content\TranslatedText;
use Vakproef\Catalog\Domain\Quiz\Option;
use Vakproef\Catalog\Domain\Quiz\PassMark;
use Vakproef\Catalog\Domain\Quiz\Question;
use Vakproef\Catalog\Domain\Quiz\QuestionSet;
use Vakproef\Catalog\Domain\Quiz\QuestionSetRepository;
use Vakproef\Catalog\Domain\Quiz\SetOwner;
use Vakproef\Shared\Domain\Id;

/**
 * A question set <-> rows: the set, its questions, their options, and the text of both
 * out of the translations table.
 *
 * The whole set is replaced on save, like a curriculum, so the tables can never disagree
 * with the aggregate that produced them.
 */
final readonly class EloquentQuestionSetRepository implements QuestionSetRepository
{
    public function __construct(private ContentTranslations $translations) {}

    public function get(SetOwner $owner): ?QuestionSet
    {
        $record = QuestionSetRecord::query()
            ->where('owner_type', $owner->type())
            ->where('owner_id', $owner->id()->toString())
            ->first();

        return $record instanceof QuestionSetRecord ? $this->toDomain($record) : null;
    }

    public function save(QuestionSet $set): void
    {
        QuestionSetRecord::query()->updateOrCreate(
            ['id' => $set->id()->toString()],
            [
                'course_id' => $set->courseId()->toString(),
                'owner_type' => $set->owner()->type(),
                'owner_id' => $set->owner()->id()->toString(),
                'pass_mark' => $set->passMark()?->percent(),
                'version' => $set->version(),
                'created_at' => (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
            ],
        );

        $setId = $set->id()->toString();

        $keptQuestions = [];
        $keptOptions = [];

        foreach ($set->questions() as $question) {
            $keptQuestions[] = $question->id()->toString();

            QuestionRecord::query()->updateOrCreate(
                ['id' => $question->id()->toString()],
                [
                    'set_id' => $setId,
                    'position' => $question->position(),
                    'correct_option_id' => $question->correctOptionId()->toString(),
                ],
            );

            foreach ($question->options() as $option) {
                $keptOptions[] = $option->id()->toString();

                QuestionOptionRecord::query()->updateOrCreate(
                    ['id' => $option->id()->toString()],
                    [
                        'question_id' => $question->id()->toString(),
                        'position' => $option->position(),
                    ],
                );
            }
        }

        $storedQuestions = QuestionRecord::query()->where('set_id', $setId)->pluck('id')->all();

        QuestionOptionRecord::query()
            ->whereIn('question_id', $storedQuestions)
            ->whereNotIn('id', $keptOptions === [] ? [''] : $keptOptions)
            ->delete();

        QuestionRecord::query()->where('set_id', $setId)->whereNotIn('id', $keptQuestions === [] ? [''] : $keptQuestions)->delete();
    }

    public function forCourse(Id $courseId): array
    {
        $sets = [];

        /** @var QuestionSetRecord $record */
        foreach (QuestionSetRecord::query()->where('course_id', $courseId->toString())->orderBy('id')->get() as $record) {
            $sets[] = $this->toDomain($record);
        }

        return $sets;
    }

    private function toDomain(QuestionSetRecord $record): QuestionSet
    {
        /** @var list<QuestionRecord> $questionRecords */
        $questionRecords = QuestionRecord::query()->where('set_id', $record->id)->orderBy('position')->get()->all();

        $questionIds = [];

        foreach ($questionRecords as $questionRecord) {
            $questionIds[] = Id::fromString($questionRecord->id);
        }

        $stringQuestionIds = array_map(static fn (Id $id): string => $id->toString(), $questionIds);

        /** @var list<QuestionOptionRecord> $optionRecords */
        $optionRecords = $stringQuestionIds === []
            ? []
            : QuestionOptionRecord::query()->whereIn('question_id', $stringQuestionIds)->orderBy('position')->get()->all();

        $optionIds = [];

        foreach ($optionRecords as $optionRecord) {
            $optionIds[] = Id::fromString($optionRecord->id);
        }

        $questionTexts = $this->translations->forEntities(ContentFields::QUESTION, $questionIds, ContentFields::required(ContentFields::QUESTION));
        $optionTexts = $this->translations->forEntities(ContentFields::OPTION, $optionIds, ContentFields::required(ContentFields::OPTION));

        $questions = [];

        foreach ($questionRecords as $questionRecord) {
            $questionId = Id::fromString($questionRecord->id);

            $options = [];
            $position = 1;

            foreach ($optionRecords as $optionRecord) {
                if ($optionRecord->question_id !== $questionRecord->id) {
                    continue;
                }

                $optionId = Id::fromString($optionRecord->id);

                $options[] = new Option(
                    $optionId,
                    $position,
                    $optionTexts[$optionId->toString()]['label'] ?? TranslatedText::empty(),
                    $optionId->toString() === $questionRecord->correct_option_id,
                );

                $position++;
            }

            $texts = $questionTexts[$questionId->toString()] ?? [];

            $questions[] = new Question(
                $questionId,
                (int) $questionRecord->position,
                $texts['prompt'] ?? TranslatedText::empty(),
                $texts['explanation'] ?? TranslatedText::empty(),
                $options,
            );
        }

        return QuestionSet::reconstitute(
            Id::fromString($record->id),
            Id::fromString($record->course_id),
            SetOwner::of($record->owner_type, Id::fromString($record->owner_id)),
            $questions,
            $record->pass_mark === null ? null : PassMark::ofPercent((int) $record->pass_mark),
            (int) $record->version,
        );
    }
}
