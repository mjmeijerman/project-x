<?php

declare(strict_types=1);

use Tests\Support\DomainExceptions;

/*
 * The catalogue guard. A rule that ships with a new exception and no sentence is a
 * raw stack trace in someone's panel, so this fails before the pull request does.
 *
 * It reads the classes with reflection over src/<Context>/Domain/Exception (the path
 * gives the class name) and compares the codes they carry with the keys of
 * lang/en/errors.php and lang/nl/errors.php.
 */

it('gives every domain exception a code', function (): void {
    $classes = DomainExceptions::all();

    expect($classes)->not->toBeEmpty();

    foreach ($classes as $class) {
        expect(method_exists(DomainExceptions::instance($class), 'errorCode'))
            ->toBeTrue(sprintf('%s carries no errorCode(), so no sentence can be resolved for it', $class));

        expect(DomainExceptions::code($class))->not->toBe('');
    }
});

it('has a sentence for every domain exception in both locales', function (): void {
    $english = DomainExceptions::sentences('en');
    $dutch = DomainExceptions::sentences('nl');

    foreach (DomainExceptions::all() as $class) {
        $code = DomainExceptions::code($class);

        expect(array_key_exists($code, $english))->toBeTrue(sprintf('%s (%s) has no entry in lang/en/errors.php', $class, $code))
            ->and(array_key_exists($code, $dutch))->toBeTrue(sprintf('%s (%s) has no entry in lang/nl/errors.php', $class, $code));
    }
});

it('keeps both locales on the same key set', function (): void {
    $english = DomainExceptions::sentences('en');
    $dutch = DomainExceptions::sentences('nl');

    expect(array_keys($dutch))->toBe(array_keys($english));

    foreach (array_keys($english) as $key) {
        expect(trim($english[$key]))->not->toBe('', sprintf('lang/en/errors.php has an empty sentence for %s', $key))
            ->and(trim($dutch[$key]))->not->toBe('', sprintf('lang/nl/errors.php has an empty sentence for %s', $key));
    }
});

it('ships no sentence a domain exception does not carry', function (): void {
    $codes = [];

    foreach (DomainExceptions::all() as $class) {
        $codes[] = DomainExceptions::code($class);
    }

    $codes = array_values(array_unique($codes));
    $keys = array_keys(DomainExceptions::sentences('en'));

    sort($codes);
    sort($keys);

    expect($keys)->toBe($codes);
});
