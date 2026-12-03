<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

/*
 * Five contexts, five relays, one schedule.
 *
 * The failure this test exists for already happened: the shared outbox was the fifth
 * relay and the schedule was written when there were four, so `appearance.changed`
 * messages sat at attempts = 0 forever and nothing looked broken - there is no listener
 * on that fact, so the only symptom was seven rows nobody was reading.
 *
 * Both lists are derived, never typed: the commands from Artisan's registry and the
 * relays from the schedule, so adding a context without a schedule line fails here by
 * name instead of in an operator's afternoon.
 */

/**
 * The relay command names that are registered but never scheduled.
 *
 * @param  list<string>  $registered
 * @param  list<string>  $scheduled
 * @return list<string>
 */
function unscheduledRelays(array $registered, array $scheduled): array
{
    return array_values(array_diff($registered, $scheduled));
}

/**
 * @return list<string>
 */
function registeredRelays(): array
{
    $names = array_keys(Artisan::all());

    $relays = array_values(array_filter($names, fn (string $name): bool => str_ends_with($name, ':outbox:relay')));

    sort($relays);

    return $relays;
}

/**
 * @return array<string, string>
 */
function scheduledRelays(): array
{
    $scheduled = [];

    foreach (app(Schedule::class)->events() as $event) {
        if (! $event instanceof Event) {
            continue;
        }

        if (preg_match('/\b([a-z][a-z0-9:-]*:outbox:relay)\b/', (string) $event->command, $match) === 1) {
            $scheduled[$match[1]] = (string) $event->expression;
        }
    }

    return $scheduled;
}

it('schedules every relay it registers, and names the one it forgot', function (): void {
    $registered = registeredRelays();
    $missing = unscheduledRelays($registered, array_keys(scheduledRelays()));

    expect($registered)->not->toBeEmpty()
        ->and($missing)->toBe([], 'Not scheduled: '.implode(', ', $missing));
});

it('runs each relay every minute, without stacking runs', function (): void {
    $scheduled = scheduledRelays();

    expect($scheduled)->toHaveCount(count(registeredRelays()));

    foreach (app(Schedule::class)->events() as $event) {
        if (! $event instanceof Event) {
            continue;
        }

        if (preg_match('/\b([a-z][a-z0-9:-]*:outbox:relay)\b/', (string) $event->command, $match) !== 1) {
            continue;
        }

        expect($event->expression)->toBe('* * * * *')
            ->and($event->withoutOverlapping)->toBeTrue();
    }
});

it('catches a relay that has a command and no schedule line', function (): void {
    expect(unscheduledRelays(
        ['catalog:outbox:relay', 'vakproef:outbox:relay'],
        ['catalog:outbox:relay'],
    ))->toBe(['vakproef:outbox:relay']);
});
