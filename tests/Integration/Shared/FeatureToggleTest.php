<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Event\FeatureToggleRequested;
use Vakproef\Shared\Domain\Feature\Feature;
use Vakproef\Shared\Domain\Feature\FeatureRepository;
use Vakproef\Shared\Domain\Id;

/*
 * The feature switch is a row plus a fact, in one transaction: the row is what the next
 * request reads, the fact is what an operator reads afterwards.
 */

beforeEach(function (): void {
    emptySharedSchema();
});

it('answers the default for a feature nobody has turned', function (): void {
    expect(DB::connection('shared')->table('features')->count())->toBe(0)
        ->and(app(FeatureRepository::class)->isEnabled(Feature::Appearance))->toBeTrue();
});

it('records the fact and the row when a feature is turned off', function (): void {
    app(EventDispatcher::class)->dispatch(new FeatureToggleRequested(
        Id::generate(),
        at('2026-01-01 09:00:00'),
        Feature::Translations,
        false,
    ));

    $row = DB::connection('shared')->table('features')->where('key', 'translations')->first();

    expect($row)->not->toBeNull()
        ->and((bool) $row?->enabled)->toBeFalse()
        ->and(app(FeatureRepository::class)->isEnabled(Feature::Translations))->toBeFalse();

    $outbox = DB::connection('shared')->table('shared_outbox_messages')->first();

    expect($outbox)->not->toBeNull()
        ->and($outbox?->event_name)->toBe('feature.toggled')
        ->and($outbox?->status)->toBe('pending')
        ->and(json_decode((string) $outbox?->payload, true))->toMatchArray(['feature' => 'translations', 'enabled' => false]);
});

it('turns a feature back on without a second row', function (): void {
    $dispatch = function (bool $enabled): void {
        app(EventDispatcher::class)->dispatch(new FeatureToggleRequested(
            Id::generate(),
            at('2026-01-01 09:00:00'),
            Feature::Appearance,
            $enabled,
        ));
    };

    $dispatch(false);
    $dispatch(true);

    expect(DB::connection('shared')->table('features')->where('key', 'appearance')->count())->toBe(1)
        ->and(app(FeatureRepository::class)->isEnabled(Feature::Appearance))->toBeTrue();
});
