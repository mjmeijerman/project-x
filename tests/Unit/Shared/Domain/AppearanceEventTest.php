<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Event\AppearanceChanged;
use Vakproef\Shared\Domain\Event\AppearanceChangeRequested;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/*
 * The two appearance events are the contract between the panel and the aggregate, and
 * between the aggregate and the shared outbox. Their payload is what a consumer
 * rehydrates later, so it is asserted here rather than left to whoever reads the class.
 */

beforeEach(function (): void {
    // A unit test has no container: the tokens are the values, written out.
    $this->tokens = ThemeTokens::fromArray([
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
    ]);
    $this->at = new DateTimeImmutable('2026-02-01 10:00:00');
});

it('names the intent event and carries what was asked for', function (): void {
    $id = Id::generate();
    $event = new AppearanceChangeRequested($id, $this->at, 'vakproef1', $this->tokens);

    expect($event->eventName())->toBe('appearance.change_requested')
        ->and($event->eventId()->toString())->toBe($id->toString())
        ->and($event->occurredAt())->toBe($this->at)
        ->and($event->instance())->toBe('vakproef1')
        ->and($event->tokens())->toBe($this->tokens)
        ->and($event->payload())->toBe([
            'instance' => 'vakproef1',
            'tokens' => $this->tokens->toArray(),
            'occurred_at' => '2026-02-01T10:00:00+00:00',
        ]);
});

it('names the fact event and carries what happened', function (): void {
    $id = Id::generate();
    $event = new AppearanceChanged($id, $this->at, 'vakproef1', $this->tokens);

    expect($event->eventName())->toBe('appearance.changed')
        ->and($event->eventId()->toString())->toBe($id->toString())
        ->and($event->occurredAt())->toBe($this->at)
        ->and($event->instance())->toBe('vakproef1')
        ->and($event->tokens())->toBe($this->tokens)
        ->and($event->payload()['instance'])->toBe('vakproef1')
        ->and($event->payload()['occurred_at'])->toBe('2026-02-01T10:00:00+00:00');
});
