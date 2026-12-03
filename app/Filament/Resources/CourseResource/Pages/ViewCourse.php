<?php

declare(strict_types=1);

namespace App\Filament\Resources\CourseResource\Pages;

use App\Filament\Resources\CourseResource;
use App\Filament\Support\CourseContent;
use App\Filament\Support\DomainRefusal;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Shared\Domain\Id;

/**
 * The course page, with the text of the course and of each lesson editable per locale.
 *
 * Two writes, both intent events: the course text (title, summary) and one lesson's text
 * (title, body, duration). Everything the learner reads is authored here, in the
 * language it is read in, and the publish rule refuses a course with a gap left in it.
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
                        ->required(),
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
                ->action(fn (CourseRecord $record, array $data) => DomainRefusal::guard(
                    fn () => app(CourseContent::class)->saveLesson(Id::fromString($record->id), Id::fromString((string) $data['lesson_id']), $data),
                )),
        ];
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
