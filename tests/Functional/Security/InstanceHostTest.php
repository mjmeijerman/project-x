<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;
use Vakproef\Shared\Infrastructure\Mail\PasswordResetMail;
use Vakproef\Trainee\Infrastructure\Mail\InvitationMail;

/*
 * PW-12 (High): the Host header decided where a reset link and an invitation pointed.
 *
 * Both mails build their link from a route name, and Laravel's generator answers with the
 * request's root - the Host header - so `Host: evil.attacker.test` mailed a link on the
 * attacker's domain. A learner clicks it, the attacker reads the single-use token, and the
 * attacker spends it here. It costs one request to find, and one line to close.
 *
 * What these tests hold the fix to:
 *
 * 1. the link is built from APP_URL, whatever name the request arrived under - even an
 *    alias this instance legitimately answers to;
 * 2. a name the instance does not own is refused with 400 before a mail is built at all;
 * 3. the instance still answers on its own name and on the internal names the stack uses
 *    (a bare label: the health check, the smoke test, the browser journey).
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptySharedSchema();

    Mail::fake();
});

/**
 * The mail that was sent, whatever its class calls the field.
 *
 * @param  class-string  $mail
 */
function sentHost(string $mail): string
{
    $host = '';

    Mail::assertSent($mail, function (object $sent) use (&$host): bool {
        /** @var PasswordResetMail|InvitationMail $sent */
        $host = (string) $sent->host;

        return true;
    });

    return $host;
}

it('builds a reset link on the configured host while the request arrives under an alias', function (): void {
    // One instance, two names: the address in the env file and a name a load balancer
    // answers on. Both are this instance; only one may appear in a mail.
    config(['app.url' => 'https://vakproef.test', 'app.trusted_hosts' => ['staging.vakproef.test']]);

    aTrainee('anna@example.test', 'een-heel-lang-wachtwoord');

    $this->post('https://staging.vakproef.test/wachtwoord-vergeten', ['email' => 'anna@example.test'])
        ->assertRedirect('https://vakproef.test/wachtwoord-vergeten');

    Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail): bool {
        expect($mail->url)->toStartWith('https://vakproef.test/wachtwoord-herstellen/')
            ->and($mail->url)->not->toContain('staging.vakproef.test');

        return true;
    });

    expect(sentHost(PasswordResetMail::class))->toBe('vakproef.test');
});

it('refuses a reset request under a host it does not own, and sends nothing', function (): void {
    config(['app.url' => 'https://vakproef.test']);

    aTrainee('anna@example.test', 'een-heel-lang-wachtwoord');

    $this->post('https://evil.attacker.test/wachtwoord-vergeten', ['email' => 'anna@example.test'])
        ->assertStatus(400);

    Mail::assertNothingSent();

    // The token was not minted either: the same address still asks once, successfully.
    $this->post('https://vakproef.test/wachtwoord-vergeten', ['email' => 'anna@example.test'])
        ->assertRedirect('https://vakproef.test/wachtwoord-vergeten');

    Mail::assertSent(PasswordResetMail::class, 1);
});

it('builds an invitation link on the configured host while the request arrives under an alias', function (): void {
    config(['app.url' => 'https://vakproef.test', 'app.trusted_hosts' => ['staging.vakproef.test']]);

    anInvitedTrainee(uuid(1), 'bram@example.test', 'een-uitnodiging', '2027-01-03 09:00:00');

    $this->post('https://staging.vakproef.test/uitnodiging/opnieuw', ['email' => 'bram@example.test'])
        ->assertRedirect('https://vakproef.test/login');

    Mail::assertSent(InvitationMail::class, function (InvitationMail $mail): bool {
        expect($mail->url)->toStartWith('https://vakproef.test/uitnodiging/')
            ->and($mail->url)->not->toContain('staging.vakproef.test');

        return true;
    });

    expect(sentHost(InvitationMail::class))->toBe('vakproef.test');
});

it('refuses an invitation resend under a host it does not own, and sends nothing', function (): void {
    config(['app.url' => 'https://vakproef.test']);

    anInvitedTrainee(uuid(2), 'carlijn@example.test', 'nog-een-uitnodiging', '2027-01-03 09:00:00');

    $this->post('https://evil.attacker.test/uitnodiging/opnieuw', ['email' => 'carlijn@example.test'])
        ->assertStatus(400);

    Mail::assertNothingSent();
});

it('still answers on its own name and on the bare labels the stack talks to it with', function (): void {
    config(['app.url' => 'http://vakproef.test']);

    $this->get('http://vakproef.test/up')->assertOk();

    // No dot: the docker network's own alias, the smoke test's `web`, the health check's
    // 127.0.0.1. None of them can be a public domain, and the pins above keep every one
    // of them out of every link.
    $this->get('http://web/up')->assertOk();
    $this->get('http://127.0.0.1/up')->assertOk();
});
