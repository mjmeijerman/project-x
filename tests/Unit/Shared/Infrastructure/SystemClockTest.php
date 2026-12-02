<?php

declare(strict_types=1);

use Credentia\Shared\Infrastructure\SystemClock;

it('returns a utc timestamp from the system clock', function (): void {
    $now = (new SystemClock)->now();

    expect($now->getTimezone()->getName())->toBe('UTC')
        ->and($now->getTimestamp())->toBeLessThanOrEqual(time());
});

it('moves forward between two reads', function (): void {
    $clock = new SystemClock;

    $first = $clock->now();
    $second = $clock->now();

    expect($second->getTimestamp())->toBeGreaterThanOrEqual($first->getTimestamp());
});
