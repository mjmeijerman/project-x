<?php

declare(strict_types=1);

use App\Models\AdminUser;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Vakproef\Shared\Infrastructure\Mail\PasswordResetMail;

/*
 * "Wachtwoord vergeten" for both doors: the same sentence for every address, a mail only
 * to the addresses we know, and a link that changes one password exactly once.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptySharedSchema();
    Mail::fake();
});

function resetSecret(): string
{
    $secret = '';

    Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use (&$secret): bool {
        $secret = substr($mail->url, strrpos($mail->url, '/') + 1);

        return true;
    });

    return $secret;
}

it('answers the same sentence whether or not the address is known', function (): void {
    aTrainee('known@example.test', 'een-heel-lang-wachtwoord');

    $known = $this->post(route('password.request.send'), ['email' => 'known@example.test']);
    $unknown = $this->post(route('password.request.send'), ['email' => 'nobody@example.test']);

    $known->assertRedirect(route('password.request.show'));
    $unknown->assertRedirect(route('password.request.show'));

    expect(session('status'))->toBe(__('admin.reset.sent'));

    Mail::assertSent(PasswordResetMail::class, 1);
    Mail::assertSent(PasswordResetMail::class, fn (PasswordResetMail $mail): bool => $mail->hasTo('known@example.test'));
});

it('lets a learner choose a new password and refuses the old one afterwards', function (): void {
    aTrainee('leren@example.test', 'oud-wachtwoord-lang');

    $this->post(route('password.request.send'), ['email' => 'leren@example.test']);
    $secret = resetSecret();

    $this->get(route('password.reset.show', ['token' => $secret]))->assertOk();

    $this->post(route('password.reset.store', ['token' => $secret]), [
        'password' => 'nieuw-wachtwoord-lang',
        'password_confirmation' => 'nieuw-wachtwoord-lang',
    ])->assertRedirect(route('login'));

    expect(Hash::check('nieuw-wachtwoord-lang', (string) DB::connection('trainee')->table('trainees')->value('password')))->toBeTrue();

    // The link is spent: the page behind it offers a new one instead of a form.
    $this->get(route('password.reset.show', ['token' => $secret]))
        ->assertOk()
        ->assertSee(__('admin.reset.problem'));
});

it('sets a panel password for the admin behind the address', function (): void {
    anAdmin('beheer@example.test');

    $this->post(route('password.request.send'), ['email' => 'beheer@example.test']);
    $secret = resetSecret();

    $this->post(route('password.reset.store', ['token' => $secret]), [
        'password' => 'nieuw-beheerders-wachtwoord',
        'password_confirmation' => 'nieuw-beheerders-wachtwoord',
    ])->assertRedirect(route('filament.admin.auth.login'));

    $admin = AdminUser::query()->where('email', 'beheer@example.test')->first();

    expect(Hash::check('nieuw-beheerders-wachtwoord', (string) $admin?->password))->toBeTrue();
});

it('never puts a typed password back in the page', function (): void {
    aTrainee('leren@example.test', 'oud-wachtwoord-lang');

    $response = $this->from(route('login'))->post(route('login.attempt'), [
        'email' => 'leren@example.test',
        'password' => 'dit-is-niet-het-wachtwoord',
    ]);

    $response->assertRedirect(route('login'));
    expect($response->getContent())->not->toContain('dit-is-niet-het-wachtwoord');
});

/*
 * The walking test: every password field the product renders, including the ones it does
 * not write itself. The panel's login page is the exception this pins - it used to be
 * "Filament's page", and an exception nobody tested is how it lost its eye in the first
 * place. Filament 4 renders one from `revealable()`; the assertion is on the rendered
 * html so it fails the day a panel config turns it off.
 */
it('offers the eye on every password field it ships', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('data-reveal="password"', false)
        ->assertSee('aria-pressed="false"', false)
        ->assertSee(__('app.password_show'))
        // The eye is a drawing, not the word "Toon": an inline SVG in currentColor that
        // takes its size from the stylesheet (20px) and carries two states - open, and
        // struck through while the password is visible. The words are the button's name.
        ->assertSee('class="reveal-icon reveal-eye"', false)
        ->assertSee('class="reveal-icon reveal-eye-off"', false)
        ->assertSee('stroke="currentColor"', false)
        ->assertSee('aria-hidden="true"', false)
        ->assertSee('aria-label="'.__('app.password_show').'"', false)
        ->assertSee('focusable="false"', false);

    $this->get(route('password.request.show'))->assertOk();

    aTrainee('leren@example.test', 'oud-wachtwoord-lang');
    $this->post(route('password.request.send'), ['email' => 'leren@example.test']);
    $secret = resetSecret();

    $this->get(route('password.reset.show', ['token' => $secret]))
        ->assertOk()
        ->assertSee('data-reveal="password_confirmation"', false)
        ->assertSee(__('app.password_hide') === '' ? 'x' : __('app.password_show'));

    // The page behind an invitation link: the first secret anybody types here, typed
    // twice, with nobody to ask whether it is right. Both fields carry the eye.
    anInvitedTrainee(uuid(1), 'anna@example.test', 'een-uitnodiging', now()->addDay()->toDateTimeString());

    $this->get('/uitnodiging/een-uitnodiging')
        ->assertOk()
        ->assertSee('data-reveal="password"', false)
        ->assertSee('data-reveal="password_confirmation"', false)
        ->assertSee(__('trainee.invitation.signed_in'));

    // The panel's own login: same promise, its own mechanism. Two buttons, one that shows
    // and one that hides, both buttons (not links) so the keyboard reaches them.
    $this->get('/admin/login')
        ->assertOk()
        ->assertSee('fi-revealable', false)
        ->assertSee('x-on:click="setPasswordRevealed(true)"', false)
        ->assertSee('x-on:click="setPasswordRevealed(false)"', false)
        ->assertSee('aria-label="'.__('filament-forms::components.text_input.actions.show_password.label').'"', false);
});
