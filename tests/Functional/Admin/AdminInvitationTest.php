<?php

declare(strict_types=1);

use App\Filament\Resources\AdminResource\Pages\ListAdmins;
use App\Models\AdminUser;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Account\AccountToken;
use Vakproef\Shared\Domain\Account\AdminAccounts;
use Vakproef\Shared\Domain\Event\AdminInvitationRequested;
use Vakproef\Shared\Domain\Id;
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

/**
 * Livewire's `test()` returns a Testable typed by its component; naming the page here is
 * what keeps `instance()` a ListAdmins instead of a bare Component.
 *
 * @return Testable<ListAdmins>
 */
function inviteAdmin(string $name, string $email): Testable
{
    /** @var Testable<ListAdmins> $page */
    $page = Livewire::actingAs(anAdmin(), 'admin')
        ->test(ListAdmins::class)
        ->callAction(TestAction::make('invite')->table(), data: ['name' => $name, 'email' => $email]);

    return $page;
}

/**
 * The one invitation mail, or a failure that says what the panel did instead.
 *
 * `Mail::assertSent` reports "the mailable was not sent", which is what CI said for a
 * run where the action had answered something else entirely. These tests are about the
 * data, so a missing mail names the account rows it did leave behind, and the schema
 * they are on, in one line.
 */
function onlyInvitationMail(): AdminInvitationMail
{
    $mails = Mail::sent(AdminInvitationMail::class);

    expect($mails)->toHaveCount(1, sprintf(
        'no invitation mail: %d admin rows, %d account tokens, %d outbox rows in schema %s',
        AdminUser::query()->count(),
        DB::table('account_tokens')->count(),
        DB::table('shared_outbox_messages')->count(),
        DB::connection()->getDatabaseName(),
    ));

    return $mails->first();
}

it('mails a set-password link instead of a password', function (): void {
    // The panel's own sentence, asserted: without it a run where the action was refused
    // for a reason nobody wrote down reads as "the mailable was not sent", which says
    // nothing about what happened.
    inviteAdmin('Sanne de Vries', 'sanne@example.test')
        ->assertHasNoActionErrors()
        ->assertNotified(__('admin.invite_sent'));

    $admin = AdminUser::query()->where('email', 'sanne@example.test')->first();

    expect($admin)->not->toBeNull()
        ->and($admin?->name)->toBe('Sanne de Vries')
        // No password was chosen, so none works: the hash was thrown away on purpose.
        ->and(Hash::check('', (string) $admin?->password))->toBeFalse();

    $mail = onlyInvitationMail();

    expect($mail->hasTo('sanne@example.test'))->toBeTrue()
        ->and($mail->url)->toContain('/uitnodiging-beheerder/');
});

/*
 * Two ids that look different to a person and the same to MariaDB.
 *
 * The panel reserves the invitation's id before the row exists, and for an admin that
 * reserved id is a UUID v4 (Id::generate()) while this table's key is an auto-increment
 * integer. Comparing an integer column with a string makes MariaDB turn the string into a
 * number - '1a3f…' is 1 - so a reserved id whose first characters are a digit is the same
 * key as that row. The handler reads a found row as "this intent was already dispatched",
 * returns without a transaction, and invites nobody: no account, no link, no mail, while
 * the panel says the invitation was sent. A red browser journey then waited its whole
 * deadline for a mail that was never going to exist.
 */
it('does not answer with a row for an id that is not a row key', function (): void {
    $existing = anAdmin('bestaat@example.test');

    // The reserved id as the panel mints it, with this table's first key in front of it:
    // the shape that used to be read as "row 1".
    $reserved = $existing->getKey().'a3f0c1e2-0000-4000-8000-00000000dead';

    expect(app(AdminAccounts::class)->byId($reserved))->toBeNull(
        'a UUID that starts with a digit is not the admin whose key that digit is',
    );
});

it('invites the colleague whose reserved id only starts like an existing row', function (): void {
    $existing = anAdmin('bestaat@example.test');

    app(EventDispatcher::class)->dispatch(new AdminInvitationRequested(
        Id::generate(),
        new DateTimeImmutable('now'),
        $existing->getKey().'a3f0c1e2-0000-4000-8000-00000000dead',
        'Sanne de Vries',
        'sanne@example.test',
    ));

    expect(AdminUser::query()->where('email', 'sanne@example.test')->exists())->toBeTrue(
        'the invitation wrote no account',
    );

    $mail = onlyInvitationMail();

    expect($mail->hasTo('sanne@example.test'))->toBeTrue();
});

it('refuses an address that is already an admin, and mails nothing', function (): void {
    anAdmin('bestaat@example.test');

    // The action itself signs in as the default admin, so the second account is the one
    // being invited: it lands on the unique index, and the panel shows the refusal.
    // The panel turns the refusal into a notification; what this test holds is the part
    // that has to be true whatever the panel does with it: one row, and no mail.
    inviteAdmin('Tweede', 'bestaat@example.test')
        ->assertHasNoActionErrors()
        // The sentence the operator reads, and the only one: the action is halted on a
        // refusal, so the panel's "De uitnodiging is verstuurd." is not on screen above it.
        ->assertNotified(__('errors.admin_email_already_in_use'))
        ->assertNotNotified(__('admin.invite_sent'));

    expect(AdminUser::query()->where('email', 'bestaat@example.test')->count())->toBe(1);

    Mail::assertNotSent(AdminInvitationMail::class);
});

it('sets the password behind the link once, and only once', function (): void {
    inviteAdmin('Sanne de Vries', 'sanne@example.test')->assertHasNoActionErrors();

    $mail = onlyInvitationMail();

    $secret = substr($mail->url, strrpos($mail->url, '/') + 1);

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
