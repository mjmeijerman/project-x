<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Event\AdminInvitationRequested;
use Vakproef\Shared\Domain\Exception\AdminEmailAlreadyInUse;
use Vakproef\Shared\Infrastructure\Mail\AdminInvitationMail;

/*
 * One operator, one button, two requests.
 *
 * A slow panel link is a double click, and a double click is two invitations for one
 * address that both pass the "is this address already an admin" read before either one
 * commits. The second insert lands on `identities_email_unique`, and the shared-layer
 * command had no retry: the database's error reached the request as a
 * UniqueConstraintViolationException - a 500 the browser journey never reads, in place of
 * the sentence the domain has for exactly this (`AdminEmailAlreadyInUse`, which the panel
 * turns into a notification). The enrollment command learned this in PW-01
 * (IlluminateTransactionManager, three attempts); the shared one never did.
 *
 * Two processes on the real MariaDB and a barrier file, nothing that waits "long enough":
 * the password hash is at the ten rounds a real instance uses, which is what keeps both
 * submits inside the transaction at the same moment.
 *
 * Sixteen rounds, because a race run once is a race that passes for the wrong reason.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Filament::setCurrentPanel('admin');
});

/**
 * One invitation through the chain the panel uses: intent event, listener, command,
 * aggregate fact, mail. Answers "mailed" for the winner, the refusal's class name for the
 * loser, and the error's class for anything the domain did not decide.
 *
 * @return array{0: string, 1: string}
 */
function inviteInThisProcess(int $round, string $side): array
{
    try {
        Mail::fake();

        app(EventDispatcher::class)->dispatch(new AdminInvitationRequested(
            uuid(7100 + $round * 2 + ($side === 'a' ? 0 : 1)),
            at('2026-01-01 09:00:00'),
            uuid(7200 + $round * 2 + ($side === 'a' ? 0 : 1))->toString(),
            'Collega '.$side,
            // One address, two submits: the double click, the double tap, the retried
            // request. That is the shape the panel produces when a link is slow.
            sprintf('collega-%d@example.test', $round),
        ));

        return ['mailed', (string) Mail::sent(AdminInvitationMail::class)->count()];
    } catch (AdminEmailAlreadyInUse) {
        return ['refused', (string) Mail::sent(AdminInvitationMail::class)->count()];
    } catch (Throwable $error) {
        return [$error::class, $error->getMessage()];
    }
}

it('answers one invitation and one refusal, sixteen times, and never the database', function (): void {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('The race test needs pcntl: two processes on one address is the finding.');
    }

    // Ten rounds, as a real instance hashes: the suite's four is a millisecond, and a
    // window that narrow is a race this test would rarely be inside.
    config(['hashing.bcrypt.rounds' => 10]);
    app()->forgetInstance('hash');
    app()->forgetInstance('hash.driver');

    for ($round = 1; $round <= 16; $round++) {
        $directory = sys_get_temp_dir().'/vakproef-invite-race-'.$round.'-'.getmypid();
        mkdir($directory, 0700, true);

        $ready = $directory.'/ready';
        $go = $directory.'/go';
        $result = $directory.'/result';

        $pid = pcntl_fork();

        if ($pid === -1) {
            throw new RuntimeException('pcntl_fork() failed: this test needs two processes.');
        }

        if ($pid === 0) {
            // The child: a second process with its own connections on the same schema.
            // Nothing of PHPUnit runs here; the answer goes into a file and the process is
            // killed, so no shutdown handler writes a second coverage report for one test.
            foreach (array_keys(config('database.connections')) as $connection) {
                DB::purge((string) $connection);
            }

            touch($ready);

            $deadline = microtime(true) + 10;

            while (! file_exists($go) && microtime(true) < $deadline) {
                usleep(200);
            }

            [$outcome, $detail] = inviteInThisProcess($round, 'b');

            file_put_contents($result, $outcome."\n".$detail);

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

        [$outcome, $detail] = inviteInThisProcess($round, 'a');

        pcntl_waitpid($pid, $status);

        $lines = explode("\n", (string) file_get_contents($result), 2);
        $theirs = (string) ($lines[0] ?? '');
        $theirDetail = (string) ($lines[1] ?? '');

        $outcomes = [$outcome, $theirs];
        sort($outcomes);

        // One winner that mailed one link, one loser that was told what happened. A 500 -
        // the database's own error - fails here by its class name, and so does a loser
        // that mailed a second link.
        expect($outcomes)->toBe(['mailed', 'refused'], sprintf('round %d: this process got %s (%s), the other got %s (%s)', $round, $outcome, $detail, $theirs, $theirDetail))
            ->and($detail)->toBe($outcome === 'mailed' ? '1' : '0', sprintf('round %d: this process mailed %s links', $round, $detail))
            ->and($theirDetail)->toBe($theirs === 'mailed' ? '1' : '0', sprintf('round %d: the other process mailed %s links', $round, $theirDetail));

        $email = sprintf('collega-%d@example.test', $round);

        expect(DB::connection('shared')->table('admin_users')->where('email', $email)->count())->toBe(1, sprintf('round %d wrote the wrong number of accounts', $round))
            ->and(DB::connection('shared')->table('account_tokens')->where('email', $email)->count())->toBe(1, sprintf('round %d wrote the wrong number of links', $round));

        array_map(unlink(...), glob($directory.'/*') ?: []);
        rmdir($directory);
    }
});
