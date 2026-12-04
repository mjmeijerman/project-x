<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\Identities;

/*
 * One identity per person, against the real rows.
 *
 * The port exists because the two doors are two tables and the person behind them is one.
 * What these tests hold it to: an address never produces two identities, a role that has
 * no password of its own never takes away the one the other door gave, and only the last
 * role may end the password - the same sentences the invitation matrix promises, one layer
 * below the HTTP.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyTraineeSchema();
});

function identities(): Identities
{
    return app(Identities::class);
}

it('hands the same identity to both doors of one address', function (): void {
    $first = identities()->claim('anna@example.com', Hash::make('een-heel-lang-wachtwoord'));
    $second = identities()->claim('anna@example.com', null);

    expect($second->id)->toBe($first->id)
        ->and(DB::connection('shared')->table('identities')->count())->toBe(1);
});

it('never lets a role without a password of its own wipe the one that exists', function (): void {
    $identity = identities()->claim('anna@example.com', Hash::make('een-heel-lang-wachtwoord'));

    // A learner's row is written with no hash of its own because the person already signs
    // in with the panel's password: that write must leave the password alone.
    identities()->claim('anna@example.com', null);

    $stored = identities()->byId($identity->id);

    expect($stored?->hasPassword())->toBeTrue()
        ->and(Hash::check('een-heel-lang-wachtwoord', (string) $stored?->passwordHash))->toBeTrue();
});

it('writes one password that both doors then check', function (): void {
    $identity = identities()->claim('anna@example.com', Hash::make('een-heel-lang-wachtwoord'));

    identities()->setPassword($identity->id, Hash::make('nog-langer-wachtwoord'));

    expect(Hash::check('nog-langer-wachtwoord', (string) identities()->byId($identity->id)?->passwordHash))->toBeTrue()
        ->and(Hash::check('een-heel-lang-wachtwoord', (string) identities()->byId($identity->id)?->passwordHash))->toBeFalse();
});

it('says which doors an identity holds a role on, and only counts live roles', function (): void {
    $admin = anAdmin('beheer@example.com');
    $identityId = (string) $admin->identity_id;

    expect(identities()->audiences($identityId))->toBe([Audience::Admin]);

    $trainee = aTrainee('beheer@example.com');

    expect(identities()->audiences($identityId))->toBe([Audience::Admin, Audience::Trainee]);

    // Revoking the learner's access ends that door, not the person.
    DB::connection('trainee')->table('trainees')->where('id', $trainee->getKey())->update(['revoked_at' => '2026-01-02 09:00:00']);

    // The door is closed, not gone: the row is still there with the identity on it, so the
    // password the person may sign in with again is not thrown away by a revocation.
    expect(identities()->audiences($identityId))->toBe([Audience::Admin])
        ->and(identities()->heldByOthers($identityId, Audience::Trainee, (string) $trainee->getKey()))->toBeTrue()
        ->and(identities()->heldByOthers($identityId, Audience::Admin, (string) $admin->getKey()))->toBeTrue();
});

it('keeps the password while another door still points at the identity, and drops it with the last one', function (): void {
    $admin = anAdmin('beheer@example.com');
    $identityId = (string) $admin->identity_id;

    identities()->forgetIfUnclaimed($identityId);

    expect(identities()->byId($identityId))->not->toBeNull();

    DB::connection('shared')->table('admin_users')->where('id', $admin->getKey())->delete();

    identities()->forgetIfUnclaimed($identityId);

    expect(identities()->byId($identityId))->toBeNull();
});
