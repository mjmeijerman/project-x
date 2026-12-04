<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Vakproef\Shared\Application\Translation\ShippedTranslations;
use Vakproef\Shared\Domain\Exception\InvalidTranslationKey;
use Vakproef\Shared\Domain\Translation\Locale;
use Vakproef\Shared\Domain\Translation\TranslationKey;
use Vakproef\Shared\Infrastructure\Translation\DatabaseTranslationOverrides;
use Vakproef\Shared\Infrastructure\Translation\TranslationCache;
use Vakproef\Shared\Infrastructure\Translation\TranslationOverrideWriter;
use Vakproef\Shared\Infrastructure\Translation\TranslationRecord;

/*
 * The override table end to end: one row per shipped key, a value the admin may
 * change, a cache that is busted when it changes, and no way to hold a key the lang
 * files do not ship.
 */

beforeEach(function (): void {
    emptySharedSchema();
});

it('ships a key for every entry in the lang files', function (): void {
    expect(Artisan::call('vakproef:translations:sync'))->toBe(0);

    $shipped = app(ShippedTranslations::class)->forLocale(Locale::fromString('nl'));

    expect($shipped)->toHaveKey('enrollment.title')
        ->and($shipped['enrollment.title'])->toBe('Inschrijvingen')
        ->and(TranslationRecord::query()->where('locale', 'nl')->count())->toBe(count($shipped))
        ->and(TranslationRecord::query()->where('locale', 'en')->count())->toBeGreaterThan(0);
});

it('keeps the same keys in nl and en', function (): void {
    $shipped = app(ShippedTranslations::class);

    expect(array_keys($shipped->forLocale(Locale::fromString('nl'))))
        ->toBe(array_keys($shipped->forLocale(Locale::fromString('en'))));
});

it('stores an override and busts the cache that served the old value', function (): void {
    $writer = app(TranslationOverrideWriter::class);
    $overrides = app(DatabaseTranslationOverrides::class);
    $cache = app(TranslationCache::class);

    expect(Artisan::call('vakproef:translations:sync'))->toBe(0);

    expect($overrides->forLocale(Locale::fromString('nl')))->not->toHaveKey('enrollment.title');

    $writer->set(Locale::fromString('nl'), TranslationKey::fromString('enrollment.title'), '  Cursisten  ');

    expect($overrides->forLocale(Locale::fromString('nl'))['enrollment.title'])->toBe('Cursisten')
        ->and($cache->version())->toBeGreaterThan(1);
});

it('removes the override when the value is cleared', function (): void {
    $writer = app(TranslationOverrideWriter::class);
    $overrides = app(DatabaseTranslationOverrides::class);
    $locale = Locale::fromString('nl');
    $key = TranslationKey::fromString('enrollment.title');

    $writer->set($locale, $key, 'Cursisten');
    $writer->set($locale, $key, '   ');

    expect($overrides->forLocale($locale))->not->toHaveKey('enrollment.title')
        ->and(TranslationRecord::query()->where('locale', 'nl')->where('key', 'enrollment.title')->value('value'))->toBeNull();
});

it('falls back to the shipped value when the shared schema cannot be read', function (): void {
    $host = config('database.connections.shared.host');
    $port = config('database.connections.shared.port');

    config([
        'database.connections.shared.host' => '127.0.0.1',
        'database.connections.shared.port' => 1,
    ]);
    DB::purge('shared');

    try {
        expect(app(DatabaseTranslationOverrides::class)->forLocale(Locale::fromString('nl')))->toBe([]);
    } finally {
        // The connection is put back before the test ends: every connection is in a
        // transaction that is rolled back after this test, and a rollback against a
        // socket that was pointed at a closed port is a failure in tearDown.
        config([
            'database.connections.shared.host' => $host,
            'database.connections.shared.port' => $port,
        ]);
        DB::purge('shared');
    }
});

it('refuses to write a key the lang files do not ship', function (): void {
    expect(fn () => app(TranslationOverrideWriter::class)->set(
        Locale::fromString('nl'),
        TranslationKey::fromString('enrollment.invented'),
        'Verzonnen',
    ))->toThrow(InvalidTranslationKey::class, '"enrollment.invented" is not a key the lang files ship, so it cannot be overridden.');
});

it('deletes a row whose key the lang files no longer ship', function (): void {
    expect(Artisan::call('vakproef:translations:sync'))->toBe(0);

    TranslationRecord::query()->create(['locale' => 'nl', 'key' => 'gone.key', 'value' => 'Weg']);

    expect(Artisan::call('vakproef:translations:sync'))->toBe(0)
        ->and(Artisan::output())->toContain('1 stale row(s) removed.');

    expect(TranslationRecord::query()->where('key', 'gone.key')->exists())->toBeFalse();
});
