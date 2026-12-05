<?php

declare(strict_types=1);

/*
 * Signing in as a trainee: five attempts, one sentence for a wrong password, and a
 * session that is worthless the moment it is signed out.
 *
 * The last two tests are the boundary: a trainee session opens the shell and nothing
 * else, so /admin answers 403 to it and the JSON API stays on the web guard.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptySharedSchema();
});

it('shows the form to a visitor who is not signed in', function (): void {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Inloggen')
        ->assertSee('name="email"', false)
        ->assertSee('name="password"', false);
});

it('sends a visitor who is not signed in to the login page', function (): void {
    $this->get('/mijn-cursussen')->assertRedirect('/login');
    $this->get('/mijn-certificaten')->assertRedirect('/login');
});

it('takes the right password as far as the second factor, and no further', function (): void {
    aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');

    // No account here has a factor yet, so the first door is the enrolment: the password
    // is checked, and the session the guard would have opened is not opened at all.
    $this->post('/login', ['email' => 'anna@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertRedirect(route('two_factor.enrol.choose'))
        ->assertSessionHasNoErrors();

    $this->assertGuest('trainee');
});

it('gives one sentence for a wrong password, and does not say which half was wrong', function (): void {
    aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');

    $this->from('/login')
        ->post('/login', ['email' => 'anna@example.com', 'password' => 'niet-het-goede-wachtwoord'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors(['email' => __('trainee.login.failed')]);

    $this->assertGuest('trainee');
});

it('says the same thing for an address that has no account at all', function (): void {
    $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertSessionHasErrors(['email' => __('trainee.login.failed')]);

    $this->assertGuest('trainee');
});

it('stops trying after five attempts', function (): void {
    aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->post('/login', ['email' => 'anna@example.com', 'password' => 'fout']);
    }

    $this->post('/login', ['email' => 'anna@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertSessionHasErrors('email');

    $errors = session('errors');

    expect($errors)->not->toBeNull();

    $this->assertGuest('trainee');
});

it('signs out and cannot come back with the old session', function (): void {
    $trainee = aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');

    $this->actingAs($trainee, 'trainee');

    $this->post('/logout')->assertRedirect('/');

    $this->assertGuest('trainee');
    $this->get('/mijn-cursussen')->assertRedirect('/login');
});

it('refuses the panel to a trainee who is signed in', function (): void {
    $trainee = aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');

    $this->actingAs($trainee, 'trainee')
        ->get('/admin')
        ->assertForbidden();
});

it('still shows the panel login to someone who is not signed in at all', function (): void {
    $this->get('/admin')->assertRedirect();
});

it('keeps the shell open only to a trainee: the web guard is not enough', function (): void {
    $trainee = aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');

    // A session on the `web` guard, which is what an API visitor has, opens nothing.
    $this->actingAs($trainee)
        ->get('/mijn-cursussen')
        ->assertRedirect('/login');
});

it('counts the attempts per address, so one slow typist cannot lock the instance', function (): void {
    aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');
    $bob = aTrainee('bob@example.com', 'een-heel-lang-wachtwoord');

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->post('/login', ['email' => 'anna@example.com', 'password' => 'fout']);
    }

    // Bob's own address is untouched by Anna's five failures, and his right password takes
    // him to his second factor like any other - from his own address, because the per-ip
    // budget is the second lock and Anna spent this one's (PW-06).
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->post('/login', ['email' => 'bob@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertRedirect(route('two_factor.enrol.choose'));

    $this->assertGuest('trainee');
});

it('spends the address budget, not only the account\'s, so one machine cannot spray (PW-06)', function (): void {
    for ($account = 1; $account <= 10; $account++) {
        aTrainee('slachtoffer'.$account.'@example.com', 'een-heel-lang-wachtwoord');
    }

    // Five wrong passwords from one address, spread over five accounts: a per-account
    // budget would never see this, because no account is tried twice.
    for ($account = 1; $account <= 5; $account++) {
        $this->post('/login', ['email' => 'slachtoffer'.$account.'@example.com', 'password' => 'fout'])
            ->assertSessionHasErrors(['email' => __('trainee.login.failed')]);
    }

    // The sixth name, with the right password, is refused: the address is out of budget and
    // the sentence says so, instead of checking a password and pretending that mattered.
    $this->post('/login', ['email' => 'slachtoffer6@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertSessionHasErrors('email');

    expect((string) session('errors')->first('email'))->toContain('Te veel pogingen');

    $this->assertGuest('trainee');

    // Another address is untouched by it.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->post('/login', ['email' => 'slachtoffer6@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertRedirect(route('two_factor.enrol.choose'));
});
