<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Translation\Locale;
use Vakproef\Shared\Domain\Translation\TranslationKey;
use Vakproef\Shared\Infrastructure\Translation\TranslationOverrideWriter;

/*
 * The decorator is what makes the override layer invisible to call sites: __() keeps
 * working, and an override changes its answer without a deploy.
 */

beforeEach(function (): void {
    emptySharedSchema();
    app()->setLocale('nl');
});

it('resolves through the lang file when there is no override', function (): void {
    expect(__('enrollment.title'))->toBe('Inschrijvingen');
});

it('resolves the override instead of the file value', function (): void {
    app(TranslationOverrideWriter::class)->set(
        Locale::fromString('nl'),
        TranslationKey::fromString('enrollment.title'),
        'Cursisten',
    );

    expect(__('enrollment.title'))->toBe('Cursisten');
});

it('falls back to the file value again when the override is removed', function (): void {
    $writer = app(TranslationOverrideWriter::class);
    $locale = Locale::fromString('nl');
    $key = TranslationKey::fromString('enrollment.title');

    $writer->set($locale, $key, 'Cursisten');
    expect(__('enrollment.title'))->toBe('Cursisten');

    $writer->set($locale, $key, null);
    expect(__('enrollment.title'))->toBe('Inschrijvingen');
});

it('returns the raw key when the files have nothing either', function (): void {
    expect(__('enrollment.does_not_exist'))->toBe('enrollment.does_not_exist');
});

it('leaves a group key alone', function (): void {
    expect(__('enrollment.completed'))->toBeArray();
});

it('does not look for overrides in a locale the instance does not ship', function (): void {
    app(TranslationOverrideWriter::class)->set(
        Locale::fromString('nl'),
        TranslationKey::fromString('enrollment.title'),
        'Cursisten',
    );

    // "de" has no files and no override rows: the framework's fallback locale answers,
    // and the Dutch override is not borrowed for it.
    app()->setLocale('de');

    expect(__('enrollment.title'))->toBe('Enrollments');
});
