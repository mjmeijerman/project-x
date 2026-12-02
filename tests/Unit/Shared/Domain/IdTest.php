<?php

declare(strict_types=1);

use Credentia\Shared\Domain\Id;

/*
 * These tests run without the Laravel bootstrap: no container, no database.
 * The domain has to be testable in milliseconds, that is the point of the
 * hexagonal split.
 */

it('generates a valid version 4 uuid', function (): void {
    $id = Id::generate();

    expect($id->toString())
        ->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/');
});

it('compares by value', function (): void {
    $value = '7d3a7c1e-0f4b-4f1d-9d5c-1c2b3a4d5e6f';

    expect(Id::fromString($value)->equals(Id::fromString($value)))->toBeTrue()
        ->and(Id::fromString($value)->equals(Id::generate()))->toBeFalse();
});

it('normalises the case so identifiers compare reliably', function (): void {
    $upper = '7D3A7C1E-0F4B-4F1D-9D5C-1C2B3A4D5E6F';

    expect(Id::fromString($upper)->toString())
        ->toBe('7d3a7c1e-0f4b-4f1d-9d5c-1c2b3a4d5e6f');
});

it('casts to string', function (): void {
    $value = '7d3a7c1e-0f4b-4f1d-9d5c-1c2b3a4d5e6f';

    expect((string) Id::fromString($value))->toBe($value);
});

it('rejects anything that is not a version 4 uuid', function (string $invalid): void {
    Id::fromString($invalid);
})->with([
    'empty' => '',
    'not a uuid' => 'credentia',
    'version 1' => '7d3a7c1e-0f4b-1f1d-9d5c-1c2b3a4d5e6f',
    'missing dash' => '7d3a7c1e0f4b4f1d9d5c1c2b3a4d5e6f',
    'trailing space' => '7d3a7c1e-0f4b-4f1d-9d5c-1c2b3a4d5e6f ',
])->throws(InvalidArgumentException::class);
