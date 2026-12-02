<?php

declare(strict_types=1);

use Credentia\Shared\Domain\Exception\InvalidTranslationKey;
use Credentia\Shared\Domain\Exception\UnsupportedLocale;
use Credentia\Shared\Domain\Translation\Locale;
use Credentia\Shared\Domain\Translation\TranslationKey;

/*
 * The two value objects that keep the override table honest: a locale with lang
 * files behind it, and a key that already exists in those files.
 */

it('accepts the two shipped locales', function (): void {
    expect(Locale::fromString('nl')->toString())->toBe('nl')
        ->and((string) Locale::fromString('en'))->toBe('en')
        ->and(Locale::fromString('nl')->equals(Locale::fromString('nl')))->toBeTrue()
        ->and(Locale::fromString('nl')->equals(Locale::fromString('en')))->toBeFalse();
});

it('refuses a locale without lang files', function (): void {
    expect(fn () => Locale::fromString('de'))
        ->toThrow(UnsupportedLocale::class, '"de" is not a shipped locale. Shipped locales: nl, en.');
});

it('names itself when it refuses a locale', function (): void {
    try {
        Locale::fromString('de');
    } catch (UnsupportedLocale $unsupported) {
        expect($unsupported->errorCode())->toBe('unsupported_locale');
    }
});

it('accepts a dotted translation key', function (): void {
    $key = TranslationKey::fromString('enrollment.completed.title');

    expect($key->toString())->toBe('enrollment.completed.title')
        ->and((string) $key)->toBe('enrollment.completed.title')
        ->and($key->equals(TranslationKey::fromString('enrollment.completed.title')))->toBeTrue()
        ->and($key->equals(TranslationKey::fromString('enrollment.title')))->toBeFalse();
});

it('refuses a key without a group', function (): void {
    expect(fn () => TranslationKey::fromString('tagline'))
        ->toThrow(InvalidTranslationKey::class, '"tagline" is not a translation key of the form group.key.');
});

it('refuses a key with a trailing dot', function (): void {
    expect(fn () => TranslationKey::fromString('enrollment.'))
        ->toThrow(InvalidTranslationKey::class);
});

it('refuses a key the admin typed with capitals or spaces', function (): void {
    expect(fn () => TranslationKey::fromString('Enrollment.title'))
        ->toThrow(InvalidTranslationKey::class);
});

it('names itself when it refuses a key', function (): void {
    try {
        TranslationKey::fromString('nope');
    } catch (InvalidTranslationKey $invalid) {
        expect($invalid->errorCode())->toBe('invalid_translation_key');
    }
});
