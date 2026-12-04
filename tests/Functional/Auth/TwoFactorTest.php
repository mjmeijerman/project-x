<?php

declare(strict_types=1);

use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Vakproef\Shared\Application\Account\TwoFactorCodeMailer;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\RecoveryCodes;
use Vakproef\Shared\Domain\Account\TotpVerifier;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;

/*
 * The sign-in from the outside: a password, then a code, then the shell.
 *
 * What is proven here and nowhere else: the password alone opens nothing, a code is
 * worth one sign-in inside its window, a recovery code is worth one sign-in and costs
 * the factor, and a person who has no factor yet is enrolled instead of refused.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptySharedSchema();
});

function totp(): TotpVerifier
{
    return app(TotpVerifier::class);
}

function utcNow(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone('UTC'));
}

function codeNow(string $secret): string
{
    return totp()->codeAt($secret, utcNow());
}

/**
 * The row an enrolment leaves: method, secret and ten hashed codes.
 *
 * @param  list<string>  $codes
 */
function enrolFactor(string $accountId, string $secret, array $codes = ['ABCDE-FGHJK'], Audience $audience = Audience::Trainee): void
{
    app(TwoFactorAccounts::class)->enrol(
        $audience,
        $accountId,
        TwoFactorMethod::App,
        $secret,
        utcNow(),
        array_map(static fn (string $code): string => RecoveryCodes::hash($code), $codes),
    );
}

/**
 * @return TestResponse<Response>
 */
function signInWithPassword(): TestResponse
{
    return test()->post('/login', ['email' => 'anna@example.com', 'password' => 'een-heel-lang-wachtwoord']);
}

it('takes the password, then the code, and only then the shell', function (): void {
    $trainee = aTrainee();
    $secret = TotpVerifier::secretFromSeed('vakproef-demo:anna@example.com');
    enrolFactor((string) $trainee->getKey(), $secret);

    signInWithPassword()->assertRedirect(route('two_factor.show'));

    // Nothing is signed in yet: the cookie is a claim, and the claim is worth a code.
    $this->assertGuest('trainee');

    $this->get(route('two_factor.show'))
        ->assertOk()
        ->assertSee(__('two_factor.challenge.title'))
        ->assertSee('name="code"', false);

    $this->post(route('two_factor.verify'), ['code' => codeNow($secret)])
        ->assertRedirect('/mijn-cursussen');

    $this->assertAuthenticatedAs($trainee, 'trainee');
    $this->get('/mijn-cursussen')->assertOk();
});

it('refuses a wrong code with one sentence and leaves the person outside', function (): void {
    $trainee = aTrainee();
    enrolFactor((string) $trainee->getKey(), TotpVerifier::secretFromSeed('anna'));

    signInWithPassword();

    $this->post(route('two_factor.verify'), ['code' => '000000'])
        ->assertRedirect(route('two_factor.show'))
        ->assertSessionHasErrors(['code' => __('two_factor.challenge.failed')]);

    $this->assertGuest('trainee');
    $this->get('/mijn-cursussen')->assertRedirect('/login');
});

it('refuses the same code a second time inside its window', function (): void {
    $trainee = aTrainee();
    $secret = TotpVerifier::secretFromSeed('anna');
    enrolFactor((string) $trainee->getKey(), $secret);

    $code = codeNow($secret);

    signInWithPassword();
    $this->post(route('two_factor.verify'), ['code' => $code])->assertRedirect('/mijn-cursussen');

    // A second sign-in with the same six digits, in the same thirty seconds: the code is
    // inside its window and already spent, which is the replay the guard exists for.
    auth('trainee')->logout();
    $this->flushSession();

    signInWithPassword();
    $this->post(route('two_factor.verify'), ['code' => $code])
        ->assertRedirect(route('two_factor.show'))
        ->assertSessionHasErrors(['code' => __('two_factor.challenge.failed')]);

    $this->assertGuest('trainee');
});

it('enrols a trainee who has no factor, and shows the ten codes once', function (): void {
    $trainee = aTrainee();

    signInWithPassword()->assertRedirect(route('two_factor.enrol.choose'));

    $this->post(route('two_factor.enrol.app'))->assertRedirect(route('two_factor.enrol.app.show'));

    $page = $this->get(route('two_factor.enrol.app.show'))->assertOk();

    $html = (string) $page->getContent();
    preg_match('/data-two-factor-key="([A-Z2-7 ]+)"/', $html, $match);

    expect($match[1] ?? '')->not->toBe('');

    $secret = str_replace(' ', '', $match[1] ?? '');

    // The QR image is drawn on the server from the pending secret, and never carries it
    // in the URL: the browser asks for an image, not for a key.
    $this->get(route('two_factor.enrol.qr'))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml');

    $codes = $this->post(route('two_factor.enrol.confirm'), ['code' => codeNow($secret)]);

    $codes->assertOk()->assertSee(__('two_factor.enrol.codes_title'));

    $listed = (string) $codes->getContent();

    expect(preg_match_all('/[2-9A-HJ-NP-Z]{5}-[2-9A-HJ-NP-Z]{5}/', $listed, $found))->toBe(RecoveryCodes::COUNT);

    $this->post(route('two_factor.finish'))->assertRedirect('/mijn-cursussen');

    $this->assertAuthenticatedAs($trainee, 'trainee');

    $row = DB::connection('trainee')->table('trainees')->firstOrFail();

    expect($row->two_factor_method)->toBe('app')
        ->and($row->two_factor_confirmed_at)->not->toBeNull()
        ->and(json_decode((string) $row->two_factor_recovery_codes, true))->toHaveCount(RecoveryCodes::COUNT);

    // The plaintext codes are gone from the process: the row keeps hashes and the page
    // that showed them is not a page a refresh can bring back.
    foreach ($found[0] as $code) {
        expect((string) $row->two_factor_recovery_codes)->not->toContain($code)
            ->and((string) $row->two_factor_secret)->not->toContain($secret);
    }
});

it('signs in with a recovery code, and takes the factor away with it', function (): void {
    $trainee = aTrainee();
    enrolFactor((string) $trainee->getKey(), TotpVerifier::secretFromSeed('anna'), ['ABCDE-FGHJK']);

    signInWithPassword();

    $this->get(route('two_factor.recovery'))->assertOk()->assertSee('name="code"', false);

    $this->post(route('two_factor.recovery.verify'), ['code' => 'abcdef ghjk'])
        ->assertRedirect(route('two_factor.enrol.choose'))
        ->assertSessionHas('status', __('two_factor.recovery.enrolled_again'));

    // Spent once: the row has no factor left, so the next sign-in is an enrolment and
    // the code that just worked cannot work a second time.
    expect(app(TwoFactorAccounts::class)->state(Audience::Trainee, (string) $trainee->getKey()))->toBeNull();

    $this->post(route('two_factor.recovery.verify'), ['code' => 'ABCDE-FGHJK'])
        ->assertRedirect(route('two_factor.show'));

    $this->assertGuest('trainee');
});

it('stands in front of the panel too, and hands back the page that was asked for', function (): void {
    $admin = anAdmin('beheer@example.com');
    $secret = TotpVerifier::secretFromSeed('beheer@example.com');
    enrolFactor((string) $admin->id, $secret, ['ABCDE-FGHJK'], Audience::Admin);

    // A panel session that never passed the factor is signed out by the gate, and the
    // panel it was reaching for is what it gets after the code.
    $this->actingAsWithoutSecondFactor($admin, 'admin')
        ->get('/admin')
        ->assertRedirect(route('two_factor.show'));

    $this->assertGuest('admin');

    $this->get(route('two_factor.show'))
        ->assertOk()
        ->assertSee(__('two_factor.challenge.title'));

    $this->post(route('two_factor.verify'), ['code' => codeNow($secret)])->assertRedirect('/admin');

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->get('/admin')->assertOk();
});

it('keeps the page a deep link asked for, and opens it after the code', function (): void {
    $trainee = aTrainee();
    $secret = TotpVerifier::secretFromSeed('anna');
    enrolFactor((string) $trainee->getKey(), $secret);

    $deep = '/mijn-cursussen/'.uuid(2)->toString();

    $this->get($deep)->assertRedirect('/login');

    signInWithPassword()->assertRedirect(route('two_factor.show'));

    $this->post(route('two_factor.verify'), ['code' => codeNow($secret)])->assertRedirect($deep);

    $this->assertAuthenticatedAs($trainee, 'trainee');
});

it('enrols a trainee who has no factor yet, by a code that arrives in the mail', function (): void {
    $trainee = aTrainee();
    $id = (string) $trainee->getKey();

    // The mailer is a port, so the digits are readable here: the page and the mailbox
    // are the same code, and the code is worth one enrolment inside its ten minutes.
    $mailbox = new class implements TwoFactorCodeMailer
    {
        /** @var array<string, string> */
        public array $codes = [];

        public function send(string $email, string $code, int $minutes): void
        {
            $this->codes[$email] = $code;
        }
    };

    $this->app->instance(TwoFactorCodeMailer::class, $mailbox);

    // No factor, so the gate sends this account to the choice rather than the challenge.
    $this->actingAsWithoutSecondFactor($trainee, 'trainee')
        ->get('/mijn-cursussen')
        ->assertRedirect(route('two_factor.show'));

    $this->get(route('two_factor.show'))->assertRedirect(route('two_factor.enrol.choose'));
    $this->get(route('two_factor.enrol.choose'))->assertOk()->assertSee(__('two_factor.enrol.app_choose'));

    $this->post(route('two_factor.enrol.email'))->assertRedirect(route('two_factor.enrol.email.show'));

    $this->get(route('two_factor.enrol.email.show'))
        ->assertOk()
        ->assertSee(__('two_factor.enrol.email_lede', ['email' => 'anna@example.com']));

    $code = $mailbox->codes['anna@example.com'] ?? '';
    expect($code)->toHaveLength(6);

    // Not the code that was mailed: refused, and the pending enrolment stands.
    $this->post(route('two_factor.enrol.confirm'), ['code' => '000000'])
        ->assertSessionHasErrors('code');

    $confirmed = $this->post(route('two_factor.enrol.confirm'), ['code' => $code]);

    $confirmed->assertOk()->assertSee(__('two_factor.enrol.codes_title'));
    expect($confirmed->viewData('codes'))->toHaveCount(RecoveryCodes::COUNT);

    $this->post(route('two_factor.finish'))->assertRedirect(route('learner.courses.index'));

    $this->assertAuthenticatedAs($trainee, 'trainee');
    $this->get('/mijn-cursussen')->assertOk();

    $row = DB::connection('trainee')->table('trainees')->where('id', $id)->firstOrFail();

    expect($row->two_factor_method)->toBe(TwoFactorMethod::Email->value)
        ->and($row->two_factor_secret)->toBeNull();
});
