<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Filament\Resources\CourseResource;
use App\Filament\Resources\EnrollmentResource;
use App\Filament\Resources\TraineeResource;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Enrollment\Domain\EnrollmentStatus;
use Vakproef\Enrollment\Infrastructure\Persistence\EnrollmentRecord;
use Vakproef\Trainee\Infrastructure\Persistence\TraineeRecord;

/**
 * What a row is called: a person by name and address, a course by title, a state in a
 * word, and the id behind a copy button.
 *
 * The panel used to print `learner_id` and `course_id` and call them Learner and Course,
 * which is two uuids per row and no way to tell one row from another. A list is read by
 * a person, so a row says who and which: the name, the email, the course title, the state
 * in the panel's language. The id is still reachable - a support desk asks for it - and it
 * sits on the detail page, labelled as an id.
 *
 * Two contexts are read here, and reading is what the panel is allowed to do (ADR-0003:
 * the panel is a caller of the write path, never a second one). Each answer is memoised
 * for the render: a page of ten rows asks ten questions, not ten per cell.
 */
final class PanelRows
{
    /** @var array<string, array{name: string, email: string}|null> */
    private array $trainees = [];

    /** @var array<string, string|null> */
    private array $courses = [];

    public function __construct(private readonly CourseTitles $titles) {}

    /**
     * The person behind an enrollment's learner id, or null when the row outlived them.
     *
     * @return array{name: string, email: string}|null
     */
    public function trainee(string $id): ?array
    {
        if ($id === '') {
            return null;
        }

        if (! array_key_exists($id, $this->trainees)) {
            $record = TraineeRecord::query()->whereKey($id)->first();

            $this->trainees[$id] = $record === null ? null : [
                'name' => (string) $record->name,
                'email' => (string) $record->email,
            ];
        }

        return $this->trainees[$id];
    }

    public function traineeName(?string $id): ?string
    {
        return $this->trainee((string) $id)['name'] ?? null;
    }

    public function traineeEmail(?string $id): ?string
    {
        return $this->trainee((string) $id)['email'] ?? null;
    }

    /** The title in the panel's language, or null when the course is gone. */
    public function course(?string $id): ?string
    {
        $id = (string) $id;

        if ($id === '') {
            return null;
        }

        if (! array_key_exists($id, $this->courses)) {
            $record = CourseRecord::query()->whereKey($id)->first();

            $this->courses[$id] = $record === null ? null : $this->titles->of($record);
        }

        return $this->courses[$id];
    }

    /** Where a person, a course or an enrollment is read in full. */
    public function traineeUrl(?string $id): ?string
    {
        return $id === null || $id === '' ? null : TraineeResource::getUrl('view', ['record' => $id]);
    }

    public function courseUrl(?string $id): ?string
    {
        return $id === null || $id === '' ? null : CourseResource::getUrl('view', ['record' => $id]);
    }

    public function enrollmentUrl(?string $id): ?string
    {
        return $id === null || $id === '' ? null : EnrollmentResource::getUrl('view', ['record' => $id]);
    }

    /**
     * A state as a word. The row stores `withdrawn`; the page says "Teruggetrokken".
     *
     * An unknown state is shown as it is stored: a column that says nothing is worse than
     * one word a developer would recognise, and the word is in the lang files the moment
     * somebody names it.
     */
    public function status(?string $state): string
    {
        if ($state === null || $state === '') {
            return '';
        }

        $key = 'panel.status.'.$state;
        $label = __($key);

        // A missing key comes back as the key: a state nobody has named yet reads as it
        // is stored rather than as `panel.status.foo` or as nothing at all.
        return $label === $key ? $state : $label;
    }

    /**
     * The four states an enrollment can be in, as the panel's badges colour them.
     *
     * Kept next to the words for them, so a state that gains a colour gains it once.
     */
    public function enrollmentColour(EnrollmentRecord $record): string
    {
        return match ($record->status) {
            EnrollmentStatus::Active->value => 'success',
            EnrollmentStatus::Completed->value => 'info',
            EnrollmentStatus::Withdrawn->value => 'warning',
            default => 'danger',
        };
    }
}
