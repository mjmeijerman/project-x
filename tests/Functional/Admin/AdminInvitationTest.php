<?php

declare(strict_types=1);

use App\Filament\Resources\AdminResource\Pages\ListAdmins;
use App\Models\AdminUser;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Vakproef\Shared\Domain\Account\AccountToken;
use Vakproef\Shared\Infrastructure\Mail\AdminInvitationMail;

/*
 * Inviting a colleague, end to end: one action, one mail, one link that sets a password
 * and stops working the moment it has been used.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptySharedSchema();
    Filament::setCurrentPanel('admin');
    Mail::fake();
});

function inviteAdmin(string $name, string $email): Testable
{
    return Livewire::actingAs(anAdmin(), 'admin')
        ->test(ListAdmins::class)
        ->callAction(TestAction::make('invite')->table(), data: ['name' => $name, 'email' => $email]);
}

it('mails a set-password link instead of a password', function (): void {
    inviteAdmin('Sanne de Vries', 'sanne@example.test')->assertHasNoActionErrors();

    $admin = AdminUser::query()->where('email', 'sanne@example.test')->first();

    expect($admin)->not->toBeNull()
        ->and($admin?->name)->toBe('Sanne de Vries')
        // No password was chosen, so none works: the hash was thrown away on purpose.
        ->and(Hash::check('', (string) $admin?->password))->toBeFalse();

    Mail::assertSent(AdminInvitationMail::class, fn (AdminInvitationMail $mail): bool => $mail->hasTo('sanne@example.test')
        && str_contains($mail->url, '/uitnodiging-beheerder/'));
});

it('refuses an address that is already an admin, and mails nothing', function (): void {
    anAdmin('bestaat@example.test');

    // The action itself signs in as the default admin, so the second account is the one
    // being invited: it lands on the unique index, and the panel shows the refusal.
    // The panel turns the refusal into a notification; what this test holds is the part
    // that has to be true whatever the panel does with it: one row, and no mail.
    inviteAdmin('Tweede', 'bestaat@example.test');

    expect(AdminUser::query()->where('email', 'bestaat@example.test')->count())->toBe(1);

    Mail::assertNotSent(AdminInvitationMail::class);
});

it('sets the password behind the link once, and only once', function (): void {
    inviteAdmin('Sanne de Vries', 'sanne@example.test')->assertHasNoActionErrors();

    $secret = '';

    Mail::assertSent(AdminInvitationMail::class, function (AdminInvitationMail $mail) use (&$secret): bool {
        $secret = substr($mail->url, strrpos($mail->url, '/') + 1);

        return true;
    });

    $this->get(route('admin.invitation.show', ['token' => $secret]))->assertOk();

    $this->post(route('admin.invitation.store', ['token' => $secret]), [
        'password' => 'een-heel-lang-wachtwoord',
        'password_confirmation' => 'een-heel-lang-wachtwoord',
    ])->assertRedirect(route('filament.admin.pages.dashboard'));

    $admin = AdminUser::query()->where('email', 'sanne@example.test')->first();

    expect(Hash::check('een-heel-lang-wachtwoord', (string) $admin?->password))->toBeTrue();

    // The link signed them in on the admin guard: the panel opens on the first request
    // instead of asking for the password that was typed in the request just before.
    expect(auth('admin')->id())->toBe($admin?->id);

    // The account is signed in, and the panel's second-factor gate is the next page it
    // sees; answered here, because this test is about the link and the password.
    $this->passSecondFactor()->get('/admin')->assertOk();

    // Single use: the same link answered twice is a page that says so, not a 500.
    $this->get(route('admin.invitation.show', ['token' => $secret]))
        ->assertOk()
        ->assertSee(__('admin.set.used'));

    expect(AccountToken::hashOf($secret))->not->toBe('');
});
