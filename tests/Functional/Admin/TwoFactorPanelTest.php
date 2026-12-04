<?php

declare(strict_types=1);

use App\Filament\Resources\AdminResource\Pages\ListAdmins;
use App\Filament\Resources\TraineeResource\Pages\ListTrainees;
use App\Models\AdminUser;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\TotpVerifier;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Trainee\Infrastructure\Persistence\TraineeRecord;

/*
 * Cutting somebody's second factor from the panel.
 *
 * The answer to a lost phone with no recovery codes left, and the one place where the
 * factor can be taken away by someone other than its owner. Two rules decide it: it is a
 * sentence when the actor and the account are the same person (the last path in must not
 * be one you can cut), and the account itself is untouched otherwise, so it enrols again
 * at its next sign-in.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyTraineeSchema();
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

/**
 * A key, derived the way the seeder derives one, so no literal TOTP key lives in a test.
 */
function demoKey(string $who): string
{
    return TotpVerifier::secretFromSeed('vakproef-demo:'.$who);
}

function enrolAdminFactor(AdminUser $admin): void
{
    app(TwoFactorAccounts::class)->enrol(
        Audience::Admin,
        (string) $admin->id,
        TwoFactorMethod::App,
        demoKey((string) $admin->email),
        new DateTimeImmutable('2026-01-01 09:00:00'),
        [],
    );
}

it('clears another admin factor, and leaves the account itself alone', function (): void {
    $actor = anAdmin('beheer@example.test');
    $colleague = anAdmin('collega@example.test');
    enrolAdminFactor($colleague);

    Livewire::actingAs($actor, 'admin')
        ->test(ListAdmins::class)
        ->callAction(TestAction::make('clearTwoFactor')->table($colleague))
        ->assertHasNoActionErrors();

    $colleague->refresh();

    expect($colleague->two_factor_method)->toBeNull()
        ->and($colleague->two_factor_secret)->toBeNull()
        ->and($colleague->two_factor_confirmed_at)->toBeNull()
        // Still there, still able to sign in: what was taken away is the second step, and
        // the next sign-in is the enrolment that puts it back.
        ->and($colleague->revoked_at)->toBeNull()
        ->and(app(TwoFactorAccounts::class)->state(Audience::Admin, (string) $colleague->id))->toBeNull();

    // The clearing is a fact in the outbox like every other write, not a hidden UPDATE.
    expect(DB::connection('shared')->table('shared_outbox_messages')->pluck('event_name')->all())
        ->toContain('admin.two_factor_cleared');
});

it('refuses to clear the factor of the admin who is signed in, with a sentence', function (): void {
    $actor = anAdmin('beheer@example.test');
    enrolAdminFactor($actor);

    Livewire::actingAs($actor, 'admin')
        ->test(ListAdmins::class)
        ->callAction(TestAction::make('clearTwoFactor')->table($actor));

    Notification::assertNotified(
        Notification::make()
            ->danger()
            ->title(__('errors.cannot_clear_own_two_factor'))
            ->body('cannot_clear_own_two_factor'),
    );

    expect($actor->refresh()->two_factor_method)->toBe('app');
});

it('clears a trainee factor from the panel, and that trainee enrols again at the next sign-in', function (): void {
    $actor = anAdmin('beheer@example.test');
    $trainee = aTrainee('anna@example.com');

    app(TwoFactorAccounts::class)->enrol(
        Audience::Trainee,
        (string) $trainee->getKey(),
        TwoFactorMethod::App,
        demoKey('anna@example.com'),
        new DateTimeImmutable('2026-01-01 09:00:00'),
        [],
    );

    Livewire::actingAs($actor, 'admin')
        ->test(ListTrainees::class)
        ->callAction(TestAction::make('clearTwoFactor')->table($trainee))
        ->assertHasNoActionErrors();

    expect(TraineeRecord::query()->whereKey($trainee->getKey())->firstOrFail()->two_factor_method)->toBeNull();

    // The password is still right and still opens nothing: with no factor the person
    // lands on the enrolment, which is exactly what the clear is for.
    $this->post('/login', ['email' => 'anna@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertRedirect(route('two_factor.enrol.choose'));

    $this->assertGuest('trainee');
});
