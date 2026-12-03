<?php

declare(strict_types=1);

namespace App\Filament\Resources\CourseResource\Pages;

use App\Filament\Resources\CourseResource;
use App\Filament\Support\CourseContent;
use App\Filament\Support\DomainRefusal;
use App\Filament\Support\QuestionSheet;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Shared\Domain\Id;

/**
 * The course page, with the text of the course, of each lesson, and its questions.
 *
 * Three writes, all of them intent events: the course text (title, summary), one lesson's
 * text (title, body, duration), and a whole question set - the quiz of a lesson or the
 * final exam, with its options, the right answer, the order and the pass mark. Everything
 * the learner reads or answers is authored here, in the language it is read in, and the
 * publish rule refuses a course with a gap left in it.
 */
final class ViewCourse extends ViewRecord
{
    protected static string $resource = CourseResource::class;

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('courseContent')
                ->label(__('catalog.course_content'))
                ->schema(fn (): array => self::localeTabs(fn (string $locale): array => [
                    TextInput::make('title_'.$locale)
                        ->label(__('catalog.lesson_title'))
                        ->required()
                        ->maxLength(255),
                    Textarea::make('summary_'.$locale)
                        ->label(__('catalog.summary'))
                        ->required()
                        ->rows(3),
                ]))
                ->fillForm(fn (CourseRecord $record): array => app(CourseContent::class)->courseDefaults(Id::fromString($record->id)))
                ->action(fn (CourseRecord $record, array $data) => DomainRefusal::guard(
                    fn () => app(CourseContent::class)->saveCourse(Id::fromString($record->id), $data),
                )),
            Action::make('lessonContent')
                ->label(__('catalog.lesson_content'))
                ->schema(fn (CourseRecord $record): array => [
                    Select::make('lesson_id')
                        ->label(__('catalog.lessons'))
                        ->options(self::lessonOptions($record))
                        ->default(fn (): ?string => self::firstLessonId($record))
                        ->required()
                        // Picking a lesson loads that lesson's stored text into the
                        // form: without this the admin chose a lesson and looked at
                        // empty fields, which is the defect this pins.
                        ->live()
                        ->afterStateUpdated(function (Set $set, ?string $state) use ($record): void {
                            if ($state === null) {
                                return;
                            }

                            self::fillLesson($set, $record, $state);
                        }),
                    ...self::localeTabs(fn (string $locale): array => [
                        TextInput::make('title_'.$locale)
                            ->label(__('catalog.lesson_title'))
                            ->required()
                            ->maxLength(255),
                        Textarea::make('body_'.$locale)
                            ->label(__('catalog.lesson_body'))
                            ->required()
                            ->rows(10),
                        Textarea::make('objectives_'.$locale)
                            ->label(__('catalog.objectives'))
                            ->rows(3)
                            ->helperText(__('catalog.one_per_line')),
                        Textarea::make('done_when_'.$locale)
                            ->label(__('catalog.done_when'))
                            ->rows(3)
                            ->helperText(__('catalog.one_per_line')),
                    ]),
                    TextInput::make('minutes')
                        ->label(__('catalog.minutes'))
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(600),
                ])
                ->fillForm(function (CourseRecord $record): array {
                    // The modal opens on the first lesson, with its text already there:
                    // the admin does not have to guess that the fields fill themselves.
                    $lessonId = self::firstLessonId($record);

                    if ($lessonId === null) {
                        return [];
                    }

                    return [
                        'lesson_id' => $lessonId,
                        ...app(CourseContent::class)->lessonDefaults(Id::fromString($record->id), Id::fromString($lessonId)),
                    ];
                })
                ->action(fn (CourseRecord $record, array $data) => DomainRefusal::guard(
                    fn () => app(CourseContent::class)->saveLesson(Id::fromString($record->id), Id::fromString((string) $data['lesson_id']), $data),
                )),
            Action::make('questions')
                ->label(__('catalog.questions'))
                ->schema(fn (CourseRecord $record): array => [
                    Select::make('owner')
                        ->label(__('catalog.questions_for'))
                        ->options(['exam' => __('catalog.exam')] + self::lessonOptions($record))
                        ->default('exam')
                        ->required()
                        // Switching the set loads that set: an admin editing the exam
                        // never sees another set's questions in the rows.
                        ->live()
                        ->afterStateUpdated(function (Set $set, ?string $state) use ($record): void {
                            if ($state === null) {
                                return;
                            }

                            $defaults = app(QuestionSheet::class)->defaults(Id::fromString($record->id), $state);

                            $set('pass_mark', $defaults['pass_mark']);
                            $set('questions', $defaults['questions']);
                        }),
                    TextInput::make('pass_mark')
                        ->label(__('catalog.pass_mark'))
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(100)
                        ->visible(fn (Get $get): bool => $get('owner') === 'exam'),
                    self::questionRows(),
                ])
                ->fillForm(function (CourseRecord $record): array {
                    $defaults = app(QuestionSheet::class)->defaults(Id::fromString($record->id), 'exam');

                    return ['owner' => 'exam', 'pass_mark' => $defaults['pass_mark'], 'questions' => $defaults['questions']];
                })
                ->action(fn (CourseRecord $record, array $data) => DomainRefusal::guard(
                    fn () => app(QuestionSheet::class)->write(
                        Id::fromString($record->id),
                        (string) $data['owner'],
                        is_array($data['questions'] ?? null) ? array_values($data['questions']) : [],
                        isset($data['pass_mark']) && is_numeric($data['pass_mark']) ? (int) $data['pass_mark'] : null,
                    ),
                )),
        ];
    }

    /**
     * One question, as the form shows it: the two texts, the two explanations, and the
     * answers with exactly one of them marked right.
     *
     * The rows are reorderable and deletable, which is how a question moves up or goes
     * away; a row that came from the database carries its ids, a new row gets them here.
     */
    private static function questionRows(): Repeater
    {
        return Repeater::make('questions')
            ->label(__('catalog.questions'))
            ->columnSpanFull()
            ->reorderable()
            ->defaultItems(0)
            ->addActionLabel(__('catalog.add_question'))
            ->schema([
                Textarea::make('prompt_nl')
                    ->label('Vraag (Nederlands)')
                    ->required()
                    ->rows(2),
                Textarea::make('prompt_en')
                    ->label('Question (English)')
                    ->required()
                    ->rows(2),
                Textarea::make('explanation_nl')
                    ->label('Uitleg bij de foute antwoorden (Nederlands)')
                    ->required()
                    ->rows(2),
                Textarea::make('explanation_en')
                    ->label('Explanation of the wrong answers (English)')
                    ->required()
                    ->rows(2),
                Repeater::make('options')
                    ->label(__('catalog.options'))
                    ->columnSpanFull()
                    ->minItems(2)
                    ->maxItems(5)
                    ->defaultItems(2)
                    ->reorderable()
                    ->schema([
                        TextInput::make('label_nl')
                            ->label('Antwoord (Nederlands)')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('label_en')
                            ->label('Answer (English)')
                            ->required()
                            ->maxLength(255),
                        Toggle::make('correct')
                            ->label(__('catalog.correct')),
                    ]),
            ]);
    }

    /**
     * One tab per shipped locale, each carrying the same fields in that language.
     *
     * @param  callable(string): array<int, mixed>  $fields
     * @return array<int, Tabs>
     */
    private static function localeTabs(callable $fields): array
    {
        $tabs = [];

        foreach (['nl' => 'Nederlands', 'en' => 'English'] as $locale => $label) {
            $tabs[] = Tab::make($label)->schema($fields($locale));
        }

        return [Tabs::make('locales')->tabs($tabs)->columnSpanFull()];
    }

    /**
     * Puts one lesson's stored text into the form, field by field, in every locale.
     *
     * The values come from the same translations port the learner pages read, so the
     * panel shows what the learner would see, and never a second copy of it.
     */
    private static function fillLesson(Set $set, CourseRecord $record, string $lessonId): void
    {
        $defaults = app(CourseContent::class)->lessonDefaults(Id::fromString($record->id), Id::fromString($lessonId));

        foreach ($defaults as $field => $value) {
            $set($field, $value);
        }
    }

    /**
     * The lesson the modal opens on: the first of the course, by position.
     */
    private static function firstLessonId(CourseRecord $record): ?string
    {
        $id = $record->lessons()->orderBy('position')->value('id');

        return $id === null ? null : (string) $id;
    }

    /**
     * @return array<string, string>
     */
    private static function lessonOptions(CourseRecord $record): array
    {
        $options = [];

        foreach ($record->lessons()->orderBy('position')->get() as $lesson) {
            $options[(string) $lesson->id] = $lesson->position.'. '.$lesson->title;
        }

        return $options;
    }
}
