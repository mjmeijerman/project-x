<?php

declare(strict_types=1);

use Credentia\Shared\Application\Translation\KeyFlattener;
use Credentia\Shared\Application\Translation\TranslationResolver;

/*
 * ADR-0005 in three assertions: an override wins, a missing override falls back to
 * the file, and a key the files do not ship shows up as itself instead of hiding.
 */

it('lets an override win, trimmed', function (): void {
    expect((new TranslationResolver)->resolve('  Cursisten  ', 'Deelnemers', 'enrollment.title'))
        ->toBe('Cursisten');
});

it('falls back to the shipped value when there is no override', function (): void {
    $resolver = new TranslationResolver;

    expect($resolver->resolve(null, 'Deelnemers', 'enrollment.title'))->toBe('Deelnemers')
        ->and($resolver->resolve('   ', 'Deelnemers', 'enrollment.title'))->toBe('Deelnemers');
});

it('returns the raw key when neither the override nor the file has a value', function (): void {
    expect((new TranslationResolver)->resolve(null, '', 'enrollment.title'))->toBe('enrollment.title');
});

it('flattens a nested lang file into dot keys', function (): void {
    $flat = (new KeyFlattener)->flatten([
        'title' => 'Deelnemers',
        'completed' => [
            'title' => 'Afgerond',
            'body' => 'Deze cursus is afgerond.',
        ],
        'count' => 3,
        'rich' => ['nested' => ['deep' => 'x']],
        'ignored' => null,
    ]);

    expect($flat)->toBe([
        'title' => 'Deelnemers',
        'completed.title' => 'Afgerond',
        'completed.body' => 'Deze cursus is afgerond.',
        'count' => '3',
        'rich.nested.deep' => 'x',
        'ignored' => '',
    ]);
});
