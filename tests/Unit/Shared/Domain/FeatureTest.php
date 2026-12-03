<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Event\FeatureToggled;
use Vakproef\Shared\Domain\Event\FeatureToggleRequested;
use Vakproef\Shared\Domain\Feature\Feature;

/*
 * The set of features is closed and its defaults are part of the definition, so the
 * enum is pinned here: a feature that quietly changes its default would change what a
 * fresh instance looks like, and that is not something a code change should do silently.
 */

it('names its label and description by the feature key', function (): void {
    // The sentences live in lang/panel.php, in both locales; a unit test has no
    // translator, so the key is the contract it can hold.
    foreach (Feature::all() as $feature) {
        expect($feature->label())->toBe('panel.features.'.$feature->value.'.label')
            ->and($feature->description())->toBe('panel.features.'.$feature->value.'.description');
    }
});

it('starts every feature on, because turning one off is a decision', function (): void {
    foreach (Feature::all() as $feature) {
        expect($feature->isEnabledByDefault())->toBeTrue();
    }
});

it('describes the intent to toggle a feature', function (): void {
    $event = new FeatureToggleRequested(uuid(90), at('2026-01-02 09:00:00'), Feature::Translations, false);

    expect($event->eventName())->toBe('feature.toggle_requested')
        ->and($event->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($event->feature())->toBe(Feature::Translations)
        ->and($event->occurredAt())->toEqual(at('2026-01-02 09:00:00'))
        ->and($event->enabled())->toBeFalse()
        ->and($event->payload())->toBe([
            'feature' => 'translations',
            'enabled' => false,
            'occurred_at' => '2026-01-02T09:00:00+00:00',
        ]);
});

it('describes a feature as toggled', function (): void {
    $event = new FeatureToggled(uuid(91), at('2026-01-02 09:05:00'), Feature::Appearance, true);

    expect($event->eventName())->toBe('feature.toggled')
        ->and($event->eventId()->equals(uuid(91)))->toBeTrue()
        ->and($event->feature())->toBe(Feature::Appearance)
        ->and($event->occurredAt())->toEqual(at('2026-01-02 09:05:00'))
        ->and($event->enabled())->toBeTrue()
        ->and($event->payload())->toBe([
            'feature' => 'appearance',
            'enabled' => true,
            'occurred_at' => '2026-01-02T09:05:00+00:00',
        ]);
});
