<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Vakproef\Trainee\Application\Query\FindInvitation;
use Vakproef\Trainee\Application\Query\InvitationView;
use Vakproef\Trainee\Domain\InvitationToken;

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
 * reason. Firing the two requests together is not the same as racing them, though: the
 * page reads the link before it writes, and a loser whose request starts a few
 * milliseconds late reads a link that was spent while it was starting, answers the 200
 * page, and fails an assertion that is right. That is not one interleaving chosen, it is
 * one sampled - the outcome moved with the machine and not with the product, which is how
 * this test failed one run in three inside the coverage chunk while passing every run of
 * an idle serial suite. So the two processes meet between
 * the pre-check and the write (`RedemptionLatch` below): the winner cannot commit before
 * the loser has read the link as ready, and the answer no longer depends on who was
 * scheduled first.
 *
 * The password hash is still made slow (10 bcrypt rounds, as a real instance hashes), so
 * the loser really waits on the row the winner locked, the way a second clicker does. It
 * no longer decides the outcome.
 */

/**
 * The page's pre-check, held until the other redeemer has made the same read.
 *
 * The controller asks this query for the link, decides "ready", and only then dispatches
 * the intent event that writes - so the moment this returns is exactly the moment a
 * caller has passed the pre-check and not yet written. Wrapping the query puts both
 * processes there at once: after this returns, the other process has read the link as
 * ready too, which is what makes the loser a loser of the race instead of a late arrival
 * at a spent link.
 *
 * A file per process in the round's own directory, because that directory already
 * carries the round and the parent's pid: nothing shared with a parallel worker, no row
 * to contend on, and no lock the suite's own database work can hold. A peer that never
 * arrives fails the test instead of hanging it - a request that never reached its
 * pre-check says nothing about the product, and ten seconds is far longer than a request
 * takes even on the coverage pass.
 *
 * The directory is a property and not a constructor argument because the router keeps
 * the controller it built for the first request of the test: the latch bound in round one
 * is the latch every later round asks, so the round hands it its own directory instead of
 * binding a new one. A null directory means "no latch": nothing after a round waits for a
 * file that directory has already been deleted with.
 */
final class RedemptionLatch implements FindInvitation
{
    public ?string $directory = null;

    public function __construct(
        private readonly FindInvitation $inner,
        private readonly float $timeout = 10.0,
    ) {}

    public function byToken(InvitationToken $token): ?InvitationView
    {
        $invitation = $this->inner->byToken($token);

        if ($this->directory === null) {
            return $invitation;
        }

        touch($this->directory.'/pre-check-'.(int) getmypid());

        $deadline = microtime(true) + $this->timeout;

        while (count(glob($this->directory.'/pre-check-*') ?: []) < 2) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException(sprintf(
                    'One redeemer reached its pre-check and the other did not within %.0f s: the test cannot tell a race from a request that never arrived.',
                    $this->timeout,
                ));
            }

            usleep(100);
        }

        return $invitation;
    }
}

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

    // The winner hashes the chosen secret before it writes. At ten rounds that is the
    // tens of milliseconds a production instance takes, so the loser waits on the row
    // lock for as long as it would in production - and the latch, not that wait, is what
    // makes one winner and one refusal the expected result.
    config(['hashing.bcrypt.rounds' => 10]);
    app()->forgetInstance('hash');
    app()->forgetInstance('hash.driver');

    $phrase = 'een-heel-lang-wachtwoord';
    $form = ['password' => $phrase, 'password_confirmation' => $phrase];

    // Bound once, before the first request of the test, because the controller the router
    // builds for that request keeps this instance for every round after it.
    $latch = new RedemptionLatch(app(FindInvitation::class));
    app()->instance(FindInvitation::class, $latch);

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

        // Both processes are held between "this link is ready" and the write, in the
        // same directory the fork's own barrier files live in.
        $latch->directory = $directory;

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

        // Nothing after this round waits on a file this directory is about to lose.
        $latch->directory = null;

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
