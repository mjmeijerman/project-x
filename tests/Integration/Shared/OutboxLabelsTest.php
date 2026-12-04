<?php

declare(strict_types=1);

use Vakproef\Shared\Application\Translation\ShippedTranslations;
use Vakproef\Shared\Domain\Translation\Locale;

/*
 * An outbox row carries an event name, and the page shows a sentence instead.
 *
 * The fallback is quiet: `__('outbox.event.…')` on a name with no line returns the key,
 * so a missing sentence looks like a slightly odd label rather than a bug. That is why
 * this test derives the list from the document rather than from the lang files: an event
 * added to `docs/events.md` and forgotten here fails by name.
 */

/**
 * Every event name `docs/events.md` documents, in backticks, context first.
 *
 * @return list<string>
 */
function documentedEventNames(): array
{
    $document = (string) file_get_contents(__DIR__.'/../../../docs/events.md');

    preg_match_all('/`([a-z]+\.[a-z_]+)`/', $document, $matches);

    $names = array_values(array_unique($matches[1]));
    sort($names);

    return $names;
}

beforeEach(function (): void {
    // The page reads five outboxes on five connections, so "empty" is a claim about all of
    // them: start from nothing rather than from whatever the previous test left behind.
    emptyCatalogSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptyTraineeSchema();
    emptySharedSchema();
});

it('names every documented event in a sentence, in both locales', function (): void {
    $names = documentedEventNames();

    expect($names)->toHaveCount(56);

    $shipped = app(ShippedTranslations::class);
    $missing = [];

    foreach (Locale::SHIPPED as $locale) {
        $keys = $shipped->forLocale(Locale::fromString($locale));

        foreach ($names as $name) {
            if (! array_key_exists('outbox.event.'.$name, $keys)) {
                $missing[] = $locale.' outbox.event.'.$name;
            }
        }
    }

    // The message is the failure: a name without a sentence is listed, not guessed at.
    expect($missing)->toBe([], 'No sentence for: '.implode(', ', $missing));
});

it('says what happened instead of repeating the event name', function (): void {
    $shipped = app(ShippedTranslations::class)->forLocale(Locale::fromString('nl'));

    // The sentence is not the raw name with dots swapped for spaces: it names a thing a
    // person did or that happened, in the language of the panel.
    expect($shipped['outbox.event.catalog.lesson_added'])->toBe('Les toegevoegd')
        ->and($shipped['outbox.event.appearance.changed'])->toBe('Weergave gewijzigd')
        ->and($shipped['outbox.status.pending'])->toBe('Wachtend');
});

it('translates the whole page, headings included', function (): void {
    $admin = anAdmin();

    $this->actingAs($admin, 'admin')
        ->get('/admin/outbox')
        ->assertOk()
        ->assertSee(__('outbox.section.contexts'))
        ->assertSee(__('outbox.section.messages'))
        ->assertSee(__('outbox.column.attempts'))
        ->assertSee(__('outbox.empty'))
        ->assertSee(__('outbox.column.status'));

    $this->app->setLocale('en');

    $this->actingAs($admin, 'admin')
        ->get('/admin/outbox')
        ->assertOk()
        ->assertSee('Newest messages')
        ->assertSee('Attempts')
        ->assertSee('No messages: every context has an empty outbox.');
});
