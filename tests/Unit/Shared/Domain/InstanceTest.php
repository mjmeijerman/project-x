<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Exception\UnknownInstance;
use Vakproef\Shared\Domain\Instance\Instance;

/*
 * The instance is a property of the deployment (ADR-0004), so the interesting behaviour
 * is which *names* are accepted and how loudly a wrong one is refused - never which
 * customers exist. There is no list: any slug is an instance, which is what makes the
 * third customer an environment file. A name that is missing or not slug-shaped cannot
 * be configured into existence, so the boot stops instead.
 */

it('accepts any slug-shaped name as an instance', function (string $configured, string $slug): void {
    expect(Instance::fromSlug($configured, 'Vakproef', 'nl')->slug)->toBe($slug);
})->with([
    'a live instance' => ['vakproef1', 'vakproef1'],
    'another live instance' => ['vakproef2', 'vakproef2'],
    // The name this repository has never seen. A closed list is the reason the first real
    // deploy stopped; this case is the one that would have stopped it.
    'a customer nobody knew yet' => ['st-antonius', 'st-antonius'],
    'case and surrounding whitespace are not part of the name' => ['  ZORG-GROEP  ', 'zorg-groep'],
    'one letter' => ['a', 'a'],
]);

it('carries the brand and the locale the name does not say', function (): void {
    expect(Instance::fromSlug('zorg-groep', 'Voorbeeld Zorggroep', 'en')->toArray())
        ->toBe(['name' => 'zorg-groep', 'brand' => 'Voorbeeld Zorggroep', 'locale' => 'en']);
});

it('refuses to boot without an instance name', function (?string $configured): void {
    expect(fn () => Instance::fromSlug($configured, 'Vakproef', 'nl'))
        ->toThrow(UnknownInstance::class, 'TENANT is empty: this deployment has no instance name.');
})->with([
    'unset' => [null],
    'empty' => [''],
    'whitespace' => ['   '],
]);

it('refuses a name that is not slug-shaped, and says what a name looks like', function (string $configured): void {
    expect(fn () => Instance::fromSlug($configured, 'Vakproef', 'nl'))
        ->toThrow(UnknownInstance::class, 'is not an instance name: use lowercase letters, digits and single dashes');
})->with([
    'a space' => ['vak proef'],
    'an underscore' => ['vakproef_1'],
    'a dot' => ['vakproef.nl'],
    'a leading dash' => ['-vakproef1'],
    'a trailing dash' => ['vakproef1-'],
    'a path' => ['../../etc/passwd'],
    'a slash' => ['vakproef/1'],
    'longer than a name can be' => [str_repeat('a', 64)],
]);

it('refuses an instance that declares a locale without lang files', function (): void {
    expect(fn () => Instance::fromSlug('duits', 'Vakproef DE', 'de'))
        ->toThrow(UnknownInstance::class, 'Instance "duits" declares locale "de"; valid locales are: nl, en.');
});

it('names itself when it refuses an instance', function (): void {
    try {
        Instance::fromSlug('onbekend!', 'Vakproef', 'nl');
    } catch (UnknownInstance $unknown) {
        expect($unknown->errorCode())->toBe('unknown_instance');
    }
});
