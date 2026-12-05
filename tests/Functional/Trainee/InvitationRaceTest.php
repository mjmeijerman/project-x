<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/*
 * PW-17: two people, one link, the same second.
 *
 * Eight simultaneous redemptions of one invitation produced one account - and seven 500s,
 * "SQLSTATE[HY000] 1020 Record has changed since last read": both callers read "invited",
 * both wrote, and MariaDB surfaced the lost update as a server error on a link that simply
 * had two clickers.
 *
 * The redeem now locks the row for the length of its transaction, so the second caller
 * waits, reads an account that is already active, and answers 409 with the named code
 * `invitation_already_used`. This test fires the two accepts from two processes against
 * the real MariaDB - a fork, an OS-level barrier file so both requests are in flight
 * together, and nothing that waits "long enough" and hopes.
 *
 * Twenty rounds, because a race that is run once is a race that passes for the wrong
 * reason. The password hash is made slow (10 bcrypt rounds, as a real instance hashes)
 * so the winner's window between "this link is ready" and "the account is active" is tens
 * of milliseconds wide: both callers are inside the request before either one commits,
 * which is what makes "one winner, one refusal" the expected result rather than a lucky
 * one.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    Mail::fake();
});

it('answers one winner and one named refusal, twenty times, and never a 500', function (): void {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('The race test needs pcntl: two processes on one row is the finding.');
    }

    // The winner hashes the chosen secret before it writes. At the suite's four rounds
    // that is a millisecond; at ten it is the tens of milliseconds a production instance
    // takes, and that is the window both callers have to be inside the request for the
    // race to be the race this fix is about.
    config(['hashing.bcrypt.rounds' => 10]);
    app()->forgetInstance('hash');
    app()->forgetInstance('hash.driver');

    $phrase = 'een-heel-lang-wachtwoord';
    $form = ['password' => $phrase, 'password_confirmation' => $phrase];

    for ($round = 1; $round <= 20; $round++) {
        $token = 'race-'.$round;
        $url = '/uitnodiging/'.$token;

        anInvitedTrainee(
            uuid(2000 + $round),
            'racer'.$round.'@example.com',
            $token,
            now()->addDay()->toDateTimeString(),
        );

        $directory = sys_get_temp_dir().'/vakproef-race-'.$round.'-'.getmypid();
        mkdir($directory, 0700, true);

        $ready = $directory.'/ready';
        $go = $directory.'/go';
        $result = $directory.'/result';

        $pid = pcntl_fork();

        if ($pid === -1) {
            throw new RuntimeException('pcntl_fork() failed: this test needs two processes.');
        }

        if ($pid === 0) {
            // The child: a second process with its own database connection on the same
            // schema, sending the same form post. Nothing of PHPUnit runs here - the answer
            // goes into a file and the process is killed, so no shutdown handler writes a
            // second coverage report for one test.
            try {
                foreach (array_keys(config('database.connections')) as $connection) {
                    DB::purge((string) $connection);
                }

                touch($ready);

                $deadline = microtime(true) + 10;

                while (! file_exists($go) && microtime(true) < $deadline) {
                    usleep(200);
                }

                $response = app(Kernel::class)->handle(
                    Request::create($url, 'POST', $form, [], [], ['HTTP_ACCEPT' => 'application/json']),
                );

                file_put_contents($result, $response->getStatusCode()."\n".$response->getContent());
            } catch (Throwable $error) {
                file_put_contents($result, '0'."\n".$error::class.': '.$error->getMessage());
            }

            if (function_exists('posix_kill')) {
                posix_kill((int) getmypid(), SIGKILL);
            }

            exit(0);
        }

        $deadline = microtime(true) + 10;

        while (! file_exists($ready) && microtime(true) < $deadline) {
            usleep(200);
        }

        touch($go);

        $mine = $this->withHeader('Accept', 'application/json')->post($url, $form);

        pcntl_waitpid($pid, $status);

        $lines = explode("\n", (string) file_get_contents($result), 2);
        $theirs = (int) ($lines[0] ?? 0);
        $theirBody = $lines[1] ?? '';

        $statuses = [$mine->getStatusCode(), $theirs];
        sort($statuses);

        // One winner (302 to their courses) and one loser that was told what happened
        // (409), on every one of the twenty rounds. A 500 fails here by its status.
        expect($statuses)->toBe([302, 409], sprintf('round %d: %s / %s', $round, $mine->getContent(), $theirBody));

        $loserBody = $mine->getStatusCode() === 409 ? $mine->getContent() : $theirBody;

        expect($loserBody)->toContain('invitation_already_used');

        // And the state says the same: this round's account, activated once, and no
        // second row written by the loser.
        $activated = DB::connection('trainee')->table('trainees')
            ->where('id', uuid(2000 + $round)->toString())
            ->where('status', 'active')
            ->count();

        expect($activated)->toBe(1, sprintf('round %d activated %d accounts', $round, $activated));

        Auth::guard('trainee')->logout();

        array_map(unlink(...), glob($directory.'/*') ?: []);
        rmdir($directory);
    }
});

it('answers the spent-link page, not a refusal code, when the link was already used before the request', function (): void {
    // The other half of the rule: a person who opens a link somebody else already spent is
    // not a loser in a race, and gets the page that offers a new link - 200, no code.
    anInvitedTrainee(uuid(3), 'anna@example.com', 'een-uitnodiging', now()->addDay()->toDateTimeString());

    $phrase = 'een-heel-lang-wachtwoord';
    $form = ['password' => $phrase, 'password_confirmation' => $phrase];

    $this->post('/uitnodiging/een-uitnodiging', $form)->assertRedirect('/mijn-cursussen');

    Auth::guard('trainee')->logout();

    $this->post('/uitnodiging/een-uitnodiging', $form)
        ->assertOk()
        ->assertHeaderMissing('X-Refusal-Code')
        ->assertSee('Deze link werkt niet meer');
});
