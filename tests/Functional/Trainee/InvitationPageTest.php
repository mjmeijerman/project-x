<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Vakproef\Trainee\Infrastructure\Mail\InvitationMail;

/*
 * The page an invitation link opens, in a browser, without javascript.
 *
 * The three answers it must give: a working link asks for a password, a link that ran
 * out says so and offers a new one, and a link that was already used says that. None of
 * the three is a stack trace, and the page never asks anybody to type who they are.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    Mail::fake();
});

function invitationLink(string $secret): string
{
    return '/uitnodiging/'.$secret;
}

it('asks for a password behind a working link', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', 'een-uitnodiging', now()->addDay()->toDateTimeString());

    $this->get(invitationLink('een-uitnodiging'))
        ->assertOk()
        ->assertSee('Kies je wachtwoord')
        ->assertSee('Anna de Vries')
        ->assertSee('name="password"', false)
        ->assertSee('name="password_confirmation"', false);
});

it('creates the account, signs the person in and lands them on their courses', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', 'een-uitnodiging', now()->addDay()->toDateTimeString());

    $this->post(invitationLink('een-uitnodiging'), [
        'password' => 'een-heel-lang-wachtwoord',
        'password_confirmation' => 'een-heel-lang-wachtwoord',
    ])
        ->assertRedirect('/mijn-cursussen');

    $row = DB::connection('trainee')->table('trainees')->firstOrFail();

    expect($row->status)->toBe('active')
        ->and(Hash::check('een-heel-lang-wachtwoord', (string) identityHash('anna@example.com')))->toBeTrue();

    // The same request that set the password signed them in: the next door is the second
    // factor, not a form that would ask for the secret they just typed twice.
    expect(auth('trainee')->id())->toBe(uuid(1)->toString());

    $this->passSecondFactor()->get('/mijn-cursussen')->assertOk();
});

it('goes straight to the course the invitation reserved, not to the list', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', 'een-uitnodiging', now()->addDay()->toDateTimeString(), uuid(2));

    $this->post(invitationLink('een-uitnodiging'), [
        'password' => 'een-heel-lang-wachtwoord',
        'password_confirmation' => 'een-heel-lang-wachtwoord',
    ])
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString());

    expect(auth('trainee')->id())->toBe(uuid(1)->toString());
});

it('refuses a link that was already answered, and does not sign anybody in', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', 'een-uitnodiging', now()->addDay()->toDateTimeString());

    $password = ['password' => 'een-heel-lang-wachtwoord', 'password_confirmation' => 'een-heel-lang-wachtwoord'];

    $this->post(invitationLink('een-uitnodiging'), $password)->assertRedirect('/mijn-cursussen');

    // The link is spent in the request that spent it, so replaying the same POST can
    // neither set another password nor start another session.
    auth('trainee')->logout();

    $this->post(invitationLink('een-uitnodiging'), $password)
        ->assertOk()
        ->assertSee('Deze link werkt niet meer');

    expect(auth('trainee')->check())->toBeFalse();
});

it('refuses a password that is too short without touching the account', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', 'een-uitnodiging', now()->addDay()->toDateTimeString());

    $this->from(invitationLink('een-uitnodiging'))
        ->post(invitationLink('een-uitnodiging'), [
            'password' => 'kort',
            'password_confirmation' => 'kort',
        ])
        ->assertRedirect(invitationLink('een-uitnodiging'))
        ->assertSessionHasErrors('password');

    expect(DB::connection('trainee')->table('trainees')->firstOrFail()->status)->toBe('invited');
});

it('refuses a password whose confirmation does not match', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', 'een-uitnodiging', now()->addDay()->toDateTimeString());

    $this->post(invitationLink('een-uitnodiging'), [
        'password' => 'een-heel-lang-wachtwoord',
        'password_confirmation' => 'iets-anders-helemaal',
    ])->assertSessionHasErrors('password');

    expect(DB::connection('trainee')->table('trainees')->firstOrFail()->status)->toBe('invited');
});

it('says a used link was already used, and offers a new one', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', 'een-uitnodiging', now()->addDay()->toDateTimeString());

    $this->post(invitationLink('een-uitnodiging'), [
        'password' => 'een-heel-lang-wachtwoord',
        'password_confirmation' => 'een-heel-lang-wachtwoord',
    ]);

    $this->get(invitationLink('een-uitnodiging'))
        ->assertOk()
        ->assertSee('Deze link werkt niet meer')
        ->assertSee('al gebruikt')
        ->assertSee('/uitnodiging/opnieuw', false);
});

it('says an expired link expired, and offers a new one', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', 'een-uitnodiging', now()->subHour()->toDateTimeString());

    $this->get(invitationLink('een-uitnodiging'))
        ->assertOk()
        ->assertSee('Deze link werkt niet meer')
        ->assertSee('verlopen')
        ->assertSee('/uitnodiging/opnieuw', false);
});

it('answers 404 for a token that was never issued', function (): void {
    $this->get(invitationLink('verzonnen'))->assertNotFound();
    $this->post(invitationLink('verzonnen'), [
        'password' => 'een-heel-lang-wachtwoord',
        'password_confirmation' => 'een-heel-lang-wachtwoord',
    ])->assertNotFound();
});

it('shows the problem page instead of an error when the link died between the two requests', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', 'een-uitnodiging', now()->subHour()->toDateTimeString());

    $this->post(invitationLink('een-uitnodiging'), [
        'password' => 'een-heel-lang-wachtwoord',
        'password_confirmation' => 'een-heel-lang-wachtwoord',
    ])
        ->assertOk()
        ->assertSee(__('trainee.invitation.problem.title'));

    expect(DB::connection('trainee')->table('trainees')->firstOrFail()->status)->toBe('invited');
});

it('mails a new link when the address is known, and never says whether it was', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', 'een-uitnodiging', now()->subHour()->toDateTimeString());

    $this->post('/uitnodiging/opnieuw', ['email' => 'anna@example.com'])
        ->assertRedirect('/login')
        ->assertSessionHas('status', __('trainee.invitation.resent'));

    Mail::assertSent(InvitationMail::class, 1);

    expect(DB::connection('trainee')->table('trainees')->firstOrFail()->invitation_token_hash)
        ->not->toBe(hash('sha256', 'een-uitnodiging'));
});

it('refuses the fourth resend in a minute, so one caller cannot post for everybody (PW-02)', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', 'een-uitnodiging', now()->subHour()->toDateTimeString());

    // Three a minute is what a person needs: a link that did not arrive, a typo in the
    // address, one more try. The fourth is a machine, and every resend sends a mail.
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $this->post('/uitnodiging/opnieuw', ['email' => 'anna@example.com'])->assertRedirect('/login');
    }

    for ($attempt = 4; $attempt <= 10; $attempt++) {
        $this->post('/uitnodiging/opnieuw', ['email' => 'anna@example.com'])->assertStatus(429);
    }

    // Seven refusals, three mails: the budget is per caller and per minute, and it is not
    // shared with the other throttled routes on this instance.
    Mail::assertSent(InvitationMail::class, 3);
});

it('answers an unknown address exactly like a known one, and mails nothing', function (): void {
    $this->post('/uitnodiging/opnieuw', ['email' => 'nobody@example.com'])
        ->assertRedirect('/login')
        ->assertSessionHas('status', __('trainee.invitation.resent'));

    Mail::assertNothingSent();
});

it('validates the address on the resend form', function (): void {
    $this->from('/uitnodiging/opnieuw')
        ->post('/uitnodiging/opnieuw', ['email' => 'geen-adres'])
        ->assertSessionHasErrors('email');

    Mail::assertNothingSent();
});

it('renders the invitation page in English when the visitor asked for English', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', 'een-uitnodiging', now()->addDay()->toDateTimeString());

    $this->withCookie('vakproef_locale', 'en')
        ->get(invitationLink('een-uitnodiging'))
        ->assertOk()
        ->assertSee('Choose your password')
        ->assertDontSee('Kies je wachtwoord');
});
