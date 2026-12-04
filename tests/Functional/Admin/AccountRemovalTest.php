<?php

declare(strict_types=1);

use App\Filament\Resources\AdminResource\Pages\ListAdmins;
use App\Models\AdminUser;
use App\Support\Accounts;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Account\AccountRemoval;
use Vakproef\Shared\Domain\Event\AdminRemovalRequested;
use Vakproef\Shared\Domain\Exception\LastAdminRefused;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Infrastructure\Appearance\SharedOutboxMessageRecord;

/*
 * Removing an admin, from the panel to the row.
 *
 * Two verbs. Revoking keeps everything and takes the ability away: the row survives, the
 * history survives, and both the sign-in and the open session stop working. Deleting does
 * that and then removes the person, unless something outside the account still names it -
 * then the row becomes a tombstone with a placeholder name and an address nobody owns,
 * which is what frees the address for the next invitation.
 *
 * The refusals are the other half of the feature, and they are sentences, never hidden
 * buttons: yourself, the last active admin, and a typed address that does not match.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyTraineeSchema();
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

/**
 * Presses an action on the panel's admin list, as the given admin.
 */
function removeAdminThroughThePanel(AdminUser $actor, AdminUser $target, string $action, ?string $confirmation = null): mixed
{
    return Livewire::actingAs($actor, 'admin')
        ->test(ListAdmins::class)
        ->callAction(
            TestAction::make($action)->table($target),
            data: $confirmation === null ? [] : ['confirmation' => $confirmation],
        );
}

it('revokes an admin, keeps the row, and refuses the sign-in like a wrong password', function (): void {
    $actor = anAdmin('beheer@example.test');
    $target = anAdmin('collega@example.test');

    removeAdminThroughThePanel($actor, $target, 'revokeAccess')->assertHasNoActionErrors();

    $target->refresh();

    expect($target->revoked_at)->not->toBeNull()
        ->and($target->name)->toBe('Beheer')
        ->and($target->email)->toBe('collega@example.test');

    // The same answer a wrong password gets: the account is not found, so nothing
    // compares a hash and nothing says which half was wrong.
    expect(Auth::guard('admin')->attempt(['email' => 'collega@example.test', 'password' => 'geheim']))->toBeFalse();
    expect(Auth::guard('admin')->attempt(['email' => 'beheer@example.test', 'password' => 'geheim']))->toBeTrue();
});

it('signs a revoked admin out of the tab that was already open', function (): void {
    $actor = anAdmin('beheer@example.test');
    $target = anAdmin('collega@example.test');

    // A real session: the guard writes its login key into the session, exactly as the
    // login page does. Forgetting the guards is the next request in a fresh process.
    expect(Auth::guard('admin')->attempt(['email' => 'collega@example.test', 'password' => 'geheim']))->toBeTrue();
    Auth::forgetGuards();

    removeAdminThroughThePanel($actor, $target, 'revokeAccess');

    $this->get('/admin')->assertRedirect('/admin/login');
});

it('takes a revoked admin out of the list, and out of the impersonation picker with it', function (): void {
    $actor = anAdmin('beheer@example.test');
    $target = anAdmin('collega@example.test');

    removeAdminThroughThePanel($actor, $target, 'revokeAccess');

    Livewire::actingAs($actor, 'admin')
        ->test(ListAdmins::class)
        ->assertCanNotSeeTableRecords([$target->refresh()]);
});

it('refuses your own account in a sentence, and leaves it working', function (): void {
    $actor = anAdmin('beheer@example.test');
    anAdmin('collega@example.test');

    removeAdminThroughThePanel($actor, $actor, 'revokeAccess')
        ->assertNotified(Notification::make()
            ->title(__('errors.self_removal_refused'))
            ->body('self_removal_refused')
            ->danger());

    expect($actor->refresh()->revoked_at)->toBeNull();
    expect(Auth::guard('admin')->attempt(['email' => 'beheer@example.test', 'password' => 'geheim']))->toBeTrue();
});

it('refuses the last active admin inside the command, and the account still works', function (): void {
    $only = anAdmin('beheer@example.test');

    // Through the panel this cannot be reached - the admin pressing the button is an
    // active admin too - so the refusal is held where it lives: the command.
    expect(fn () => app(EventDispatcher::class)->dispatch(new AdminRemovalRequested(
        Id::generate(),
        new DateTimeImmutable('now'),
        (string) $only->getKey(),
        '999',
        AccountRemoval::Revoke,
        '',
    )))->toThrow(LastAdminRefused::class);

    expect($only->refresh()->revoked_at)->toBeNull();
    expect(Auth::guard('admin')->attempt(['email' => 'beheer@example.test', 'password' => 'geheim']))->toBeTrue();
});

it('deletes an admin nothing points at, and frees the address for a new invitation', function (): void {
    $actor = anAdmin('beheer@example.test');
    $target = anAdmin('weg@example.test');

    removeAdminThroughThePanel($actor, $target, 'deleteAccount', 'weg@example.test')->assertHasNoActionErrors();

    // Nothing outside this row ever named the account, so there is nothing to keep.
    expect(AdminUser::query()->whereKey($target->getKey())->exists())->toBeFalse();

    Livewire::actingAs($actor, 'admin')
        ->test(ListAdmins::class)
        ->callAction(TestAction::make('invite')->table(), data: ['name' => 'Nieuwe collega', 'email' => 'weg@example.test'])
        ->assertHasNoActionErrors();

    $fresh = AdminUser::query()->where('email', 'weg@example.test')->first();

    expect($fresh)->not->toBeNull()
        ->and((string) $fresh?->getKey())->not->toBe((string) $target->getKey())
        ->and($fresh?->name)->toBe('Nieuwe collega');
});

it('keeps a tombstone when a record names the admin, and frees the address', function (): void {
    $actor = anAdmin('beheer@example.test');
    $target = anAdmin('weg@example.test');

    // An impersonation is somebody else's record of this account: deleting the row would
    // leave a fact pointing at nobody.
    SharedOutboxMessageRecord::query()->create([
        'event_id' => Id::generate()->toString(),
        'event_name' => 'admin.impersonation_started',
        'payload' => ['admin_id' => (string) $target->getKey(), 'trainee_id' => uuid(1)->toString(), 'occurred_at' => '2026-01-02T09:00:00+00:00'],
        'occurred_at' => '2026-01-02 09:00:00',
        'status' => 'pending',
        'attempts' => 0,
    ]);

    removeAdminThroughThePanel($actor, $target, 'deleteAccount', 'weg@example.test')->assertHasNoActionErrors();

    $tombstone = AdminUser::query()->whereKey($target->getKey())->first();

    expect($tombstone)->not->toBeNull()
        ->and($tombstone?->deleted_at)->not->toBeNull()
        ->and($tombstone?->revoked_at)->not->toBeNull()
        ->and($tombstone?->name)->toBe('Verwijderde beheerder')
        ->and($tombstone?->email)->toBe('verwijderd-'.$target->getKey().'@verwijderd.invalid');

    // The old address belongs to nobody, so a password reset for it answers like an
    // unknown address, and the new invitation made above got its own id.
    expect(app(Accounts::class)->find('weg@example.test'))->toBeNull();
    expect(Auth::guard('admin')->attempt(['email' => 'weg@example.test', 'password' => 'geheim']))->toBeFalse();
});

it('refuses a delete whose typed address does not match, and keeps the account', function (): void {
    $actor = anAdmin('beheer@example.test');
    $target = anAdmin('collega@example.test');

    removeAdminThroughThePanel($actor, $target, 'deleteAccount', 'iemand-anders@example.test')
        ->assertNotified(Notification::make()
            ->title(__('errors.removal_confirmation_mismatch'))
            ->body('removal_confirmation_mismatch')
            ->danger());

    expect($target->refresh()->deleted_at)->toBeNull()
        ->and($target->revoked_at)->toBeNull();
});

it('answers a revoked admin asking to be invited again with the address-in-use refusal', function (): void {
    $actor = anAdmin('beheer@example.test');
    $target = anAdmin('collega@example.test');

    removeAdminThroughThePanel($actor, $target, 'revokeAccess');

    // Revoking keeps the row, so the address is still taken: handing access back is
    // "restore access", not a second invitation. That action is not in this change.
    Livewire::actingAs($actor, 'admin')
        ->test(ListAdmins::class)
        ->callAction(TestAction::make('invite')->table(), data: ['name' => 'Tweede', 'email' => 'collega@example.test'])
        ->assertNotified(Notification::make()
            ->title(__('errors.admin_email_already_in_use'))
            ->body('admin_email_already_in_use')
            ->danger());

    expect(AdminUser::query()->where('email', 'collega@example.test')->count())->toBe(1);
});

it('mails nothing to an address whose account was deleted', function (): void {
    Mail::fake();

    $actor = anAdmin('beheer@example.test');
    $target = anAdmin('weg@example.test');

    removeAdminThroughThePanel($actor, $target, 'deleteAccount', 'weg@example.test');

    $this->post(route('password.request.send'), ['email' => 'weg@example.test'])
        ->assertRedirect(route('password.request.show'));

    Mail::assertNothingSent();
});
