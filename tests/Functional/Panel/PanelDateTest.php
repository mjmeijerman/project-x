<?php

declare(strict_types=1);

use App\Filament\Resources\TraineeResource\Pages\ListTrainees;
use App\Filament\Resources\TraineeResource\Pages\ViewTrainee;
use App\Support\PanelDate;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * A date in the panel, in the reader's own order.
 *
 * The Dutch panel printed "dec. 5, 2026 12:38:54": month first, with a Dutch month word
 * under it, because that is Filament's default format string and nothing had said
 * otherwise. Both languages this instance ships read the day first, so both lists and
 * detail pages write "5 dec. 2026 12:38" and "5 Dec 2026 12:38" - one format, from
 * `App\Support\PanelDate`, whose order the month word follows on its own.
 *
 * The second half is the part a screenshot cannot check: a list and the detail page it
 * opens must print the same instant the same way, or the operator reads two dates for one
 * thing. That is the defect the design sweep fixed and this test keeps fixed.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();

    Filament::setCurrentPanel('admin');
});

/**
 * The text of a page as a reader meets it: tags off, scripts off, whitespace collapsed.
 */
function panelText(string $html): string
{
    $withoutScripts = preg_replace('#<script\b.*?</script>#is', ' ', $html) ?? '';

    return trim(preg_replace('/\s+/', ' ', strip_tags($withoutScripts)) ?? '');
}

/**
 * One trainee whose invitation and activation carry a time, so the clock is on the page.
 */
function panelDatedTrainee(): string
{
    $trainee = aTrainee('dated@example.com');
    $id = (string) $trainee->getKey();

    DB::connection('trainee')->table('trainees')->where('id', $id)->update([
        'invited_at' => '2026-12-05 12:38:54',
        'activated_at' => '2026-12-06 08:05:00',
    ]);

    return $id;
}

/**
 * @return array{list: string, detail: string}
 */
function panelDatePages(string $id): array
{
    // One admin for both pages: a second `anAdmin()` is a second row with the same
    // address, and the panel has one.
    $admin = anAdmin();

    return [
        'list' => panelText(Livewire::actingAs($admin, 'admin')->test(ListTrainees::class)->assertOk()->html()),
        'detail' => panelText(Livewire::actingAs($admin, 'admin')->test(ViewTrainee::class, ['record' => $id])->assertOk()->html()),
    ];
}

it('writes a Dutch date day first, in words the language file already owns', function (): void {
    app()->setLocale('nl');

    $pages = panelDatePages(panelDatedTrainee());

    expect($pages['list'])->toContain('5 dec. 2026 12:38')
        // Filament's default, and the reason this test exists.
        ->not->toContain('dec. 5, 2026')
        ->not->toContain('12:38:54');
});

it('writes an English date day first too, with the English month word', function (): void {
    app()->setLocale('en');

    $pages = panelDatePages(panelDatedTrainee());

    expect($pages['list'])->toContain('5 Dec 2026 12:38')
        ->not->toContain('Dec 5, 2026')
        ->not->toContain('12:38:54');
});

it('prints the same instant the same way on a list and on its detail page', function (string $locale, string $expected): void {
    app()->setLocale($locale);

    $pages = panelDatePages(panelDatedTrainee());

    // The invitation date is on both pages; both write it with the one format.
    expect($pages['detail'])->toContain($expected)
        ->and($pages['list'])->toContain($expected)
        ->and($pages['list'])->toContain('6 '.($locale === 'nl' ? 'dec.' : 'Dec').' 2026 08:05')
        ->and($pages['detail'])->toContain('6 '.($locale === 'nl' ? 'dec.' : 'Dec').' 2026 08:05');
})->with([
    'nl' => ['nl', '5 dec. 2026 12:38'],
    'en' => ['en', '5 Dec 2026 12:38'],
]);

it('derives the order once, so a date without a clock keeps it', function (): void {
    // The two shapes a column can ask for, and the second is the first plus a clock: an
    // order changed in one place changes both, and no column invents a third.
    expect(PanelDate::date())->toBe('j M Y')
        ->and(PanelDate::dateTime())->toBe('j M Y H:i');
});
