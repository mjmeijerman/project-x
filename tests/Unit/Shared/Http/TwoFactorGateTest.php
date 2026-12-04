<?php

declare(strict_types=1);

use App\Http\Support\TwoFactorGate;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Vakproef\Shared\Domain\Account\Audience;

/*
 * The session the sign-in keeps, without a browser: one cookie, two doors.
 *
 * These are the three sentences the gate is responsible for, and they are worth a test
 * of their own because every caller - the middleware, the challenge, the enrolment, the
 * two login paths - only ever asks them.
 */

function twoTabsGateRequest(): Request
{
    $session = new Store('two-tabs-gate', new ArraySessionHandler(120));
    $session->start();

    $request = Request::create('/');
    $request->setLaravelSession($session);

    return $request;
}

it('answers per door, and only for the account the pass was issued for', function (): void {
    $request = twoTabsGateRequest();

    TwoFactorGate::markPassed($request, Audience::Admin, 'admin-1');
    TwoFactorGate::markPassed($request, Audience::Trainee, 'trainee-1');

    expect(TwoFactorGate::passed($request, Audience::Admin, 'admin-1'))->toBeTrue()
        ->and(TwoFactorGate::passed($request, Audience::Trainee, 'trainee-1'))->toBeTrue()
        ->and(TwoFactorGate::passed($request, Audience::Admin, 'admin-2'))->toBeFalse()
        ->and(TwoFactorGate::passed($request, Audience::Trainee, 'admin-1'))->toBeFalse();
});

it('does not forget the other door when a sign-in starts', function (): void {
    $request = twoTabsGateRequest();

    TwoFactorGate::markPassed($request, Audience::Admin, 'admin-1');
    TwoFactorGate::remember($request, Audience::Trainee, 'trainee-1');

    expect(TwoFactorGate::passed($request, Audience::Admin, 'admin-1'))->toBeTrue()
        ->and(TwoFactorGate::passed($request, Audience::Trainee, 'trainee-1'))->toBeFalse();
});

it('does not forget the other door when one door is challenged', function (): void {
    $request = twoTabsGateRequest();

    TwoFactorGate::markPassed($request, Audience::Admin, 'admin-1');
    TwoFactorGate::markPassed($request, Audience::Trainee, 'trainee-1');

    TwoFactorGate::forget($request, Audience::Admin);

    expect(TwoFactorGate::passed($request, Audience::Admin, 'admin-1'))->toBeFalse()
        ->and(TwoFactorGate::passed($request, Audience::Trainee, 'trainee-1'))->toBeTrue();
});
