<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Appearance\Appearance;
use Vakproef\Shared\Domain\Event\AppearanceChanged;
use Vakproef\Shared\Domain\Exception\InvalidTheme;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/*
 * The aggregate's one rule: a change is recorded when the tokens actually differ, and
 * saving the same set twice is not a change (no event, no outbox row).
 */

/**
 * @param  array<string, mixed>  $overrides
 */
function appearanceTokens(array $overrides = []): ThemeTokens
{
    return ThemeTokens::fromArray(array_merge([
        'brand' => 'Vakproef',
        'logo' => null,
        'primary' => '#0a7c4a',
        'secondary' => '#0f172a',
        'accent' => '#38bdf8',
        'success' => '#15803d',
        'warning' => '#b45309',
        'danger' => '#b91c1c',
        'font_stack' => 'instrument-sans',
        'radius' => 8,
        'density' => 'normal',
        'mode' => 'light',
    ], $overrides));
}

it('records one fact event when an instance is given its appearance', function (): void {
    $appearance = Appearance::apply('vakproef1', appearanceTokens(), new DateTimeImmutable('2026-12-02 12:00:00'));

    $events = $appearance->pullEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(AppearanceChanged::class)
        ->and($events[0]->payload()['instance'])->toBe('vakproef1');
});

it('records a change when the tokens differ', function (): void {
    $appearance = Appearance::reconstitute('vakproef1', appearanceTokens());
    $appearance->changeTo(appearanceTokens(['primary' => '#123456']), new DateTimeImmutable);

    expect($appearance->pullEvents())->toHaveCount(1)
        ->and($appearance->tokens()->primary)->toBe('#123456');
});

it('records nothing when the same tokens are saved twice', function (): void {
    $appearance = Appearance::reconstitute('vakproef1', appearanceTokens());
    $appearance->changeTo(appearanceTokens(), new DateTimeImmutable);

    expect($appearance->pullEvents())->toBe([]);
});

it('forgets the events it handed out', function (): void {
    $appearance = Appearance::reconstitute('vakproef1', appearanceTokens());
    $appearance->changeTo(appearanceTokens(['accent' => '#111111']), new DateTimeImmutable);

    expect($appearance->pullEvents())->toHaveCount(1)
        ->and($appearance->pullEvents())->toBe([]);
});

it('refuses an appearance without an instance', function (): void {
    expect(fn () => Appearance::reconstitute('  ', appearanceTokens()))
        ->toThrow(InvalidTheme::class);
});
