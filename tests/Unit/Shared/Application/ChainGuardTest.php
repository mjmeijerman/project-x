<?php

declare(strict_types=1);

use Credentia\Shared\Application\ChainGuard;
use Credentia\Shared\Domain\Exception\EventChainTooDeep;

/*
 * Pure PHP, no Laravel bootstrap: the counter is the rule, and the rule is testable
 * without a framework.
 */

it('counts the dispatches of one chain and unwinds them', function (): void {
    $guard = new ChainGuard(3);

    $guard->enter();
    $guard->enter();

    expect($guard->depth())->toBe(2);

    $guard->leave();

    expect($guard->depth())->toBe(1);
});

it('throws once the chain passes its maximum depth', function (): void {
    $guard = new ChainGuard(2);

    $guard->enter();
    $guard->enter();

    expect(fn () => $guard->enter())->toThrow(EventChainTooDeep::class);
});

it('leaves the counter where it was when it throws', function (): void {
    $guard = new ChainGuard(1);

    $guard->enter();

    expect(fn () => $guard->enter())->toThrow(EventChainTooDeep::class)
        ->and($guard->depth())->toBe(1);
});

it('resets between two requests', function (): void {
    $guard = new ChainGuard(3);

    $guard->enter();
    $guard->enter();
    $guard->reset();

    expect($guard->depth())->toBe(0);
});

it('reports the configured maximum', function (): void {
    expect((new ChainGuard(3))->maxDepth())->toBe(3);
});

it('refuses a maximum depth below one', function (): void {
    expect(fn () => new ChainGuard(0))->toThrow(InvalidArgumentException::class);
});

it('never walks below zero when it is left more often than entered', function (): void {
    $guard = new ChainGuard(3);

    $guard->leave();

    expect($guard->depth())->toBe(0);
});
