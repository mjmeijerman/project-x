<?php

declare(strict_types=1);

/*
 * PW-06: the login budget belongs to the pair, not to the person.
 *
 * A stranger who mistypes five passwords at one account must not be able to lock that
 * learner out of the instance: what he spends is his own address's, and the learner signs
 * in from anywhere else. The per-address budget stays where it was - without it one
 * machine walks every account on the instance at five guesses each - so its price is that
 * a colleague behind the same address waits out the minute with him. Both halves are
 * asserted below, because a fix for one that loses the other is not a fix.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptySharedSchema();
});

it('does not let a stranger lock an account: five failures are the address\'s, not the person\'s (PW-06)', function (): void {
    aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');

    // Five wrong passwords at anna's account, from the stranger's address.
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->post('/login', ['email' => 'anna@example.com', 'password' => 'fout'])
            ->assertSessionHasErrors(['email' => __('trainee.login.failed')]);
    }

    $this->assertGuest('trainee');

    // Her own address has spent nothing, so she signs in. Being locked out of your own
    // training by somebody who guessed your email address is the finding.
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.4'])
        ->post('/login', ['email' => 'anna@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertRedirect(route('two_factor.enrol.choose'));

    // His address is still refused - the same sentence the door already used, which says
    // how long to wait and nothing about the account.
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->post('/login', ['email' => 'anna@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertSessionHasErrors('email');

    expect((string) session('errors')->first('email'))->toStartWith('Te veel pogingen');

    $this->assertGuest('trainee');
});

it('still stops one machine from walking the instance, account by account (PW-06)', function (): void {
    for ($account = 1; $account <= 6; $account++) {
        aTrainee('slachtoffer'.$account.'@example.com', 'een-heel-lang-wachtwoord');
    }

    // One guess at each of five accounts: no single pair is anywhere near its budget,
    // and the address's is gone.
    for ($account = 1; $account <= 5; $account++) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->post('/login', ['email' => 'slachtoffer'.$account.'@example.com', 'password' => 'fout'])
            ->assertSessionHasErrors(['email' => __('trainee.login.failed')]);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->post('/login', ['email' => 'slachtoffer6@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertSessionHasErrors('email');

    expect((string) session('errors')->first('email'))->toStartWith('Te veel pogingen');

    $this->assertGuest('trainee');

    // Another address is untouched by it.
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.4'])
        ->post('/login', ['email' => 'slachtoffer6@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertRedirect(route('two_factor.enrol.choose'));
});
