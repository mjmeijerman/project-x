<?php

declare(strict_types=1);

use Credentia\Shared\Domain\Exception\UnknownInstance;
use Credentia\Shared\Domain\Instance\Instance;

/*
 * The instance is a property of the deployment (ADR-0004), so the only interesting
 * behaviour is which value is accepted and how loudly an unknown one is refused.
 */

/**
 * @return array<string, array{brand: string, locale: string}>
 */
function knownInstances(): array
{
    return [
        'demo' => ['brand' => 'Credentia', 'locale' => 'nl'],
        'huisarts' => ['brand' => 'Credentia Huisartsen', 'locale' => 'nl'],
    ];
}

it('falls back to the demo instance when nothing is configured', function (): void {
    expect(Instance::fromName(null, knownInstances())->toArray())
        ->toBe(['name' => 'demo', 'brand' => 'Credentia', 'locale' => 'nl']);
});

it('ignores case and surrounding whitespace in the configured name', function (): void {
    $instance = Instance::fromName('  Huisarts  ', knownInstances());

    expect($instance->slug)->toBe('huisarts')
        ->and($instance->brand)->toBe('Credentia Huisartsen')
        ->and($instance->locale)->toBe('nl');
});

it('treats a blank name as the demo instance', function (): void {
    expect(Instance::fromName('   ', knownInstances())->slug)->toBe('demo');
});

it('refuses an unknown instance and lists the valid ones', function (): void {
    expect(fn () => Instance::fromName('huisartsen', knownInstances()))
        ->toThrow(UnknownInstance::class, 'TENANT="huisartsen" is not a known instance. Valid values: demo, huisarts.');
});

it('refuses an instance that declares a locale without lang files', function (): void {
    expect(fn () => Instance::fromName('duits', ['duits' => ['brand' => 'Credentia DE', 'locale' => 'de']]))
        ->toThrow(UnknownInstance::class, 'Instance "duits" declares locale "de"; valid locales are: nl, en.');
});

it('names itself when it refuses an instance', function (): void {
    try {
        Instance::fromName('onbekend', knownInstances());
    } catch (UnknownInstance $unknown) {
        expect($unknown->errorCode())->toBe('unknown_instance');
    }
});
