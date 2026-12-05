<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Enrollment\Application\Command\EnrollLearner;
use Vakproef\Enrollment\Domain\Exception\AlreadyEnrolled;
use Vakproef\Shared\Application\CommandBus;

/*
 * PW-01: two enrollments, one seat, the same second.
 *
 * A rule alone is a question asked a microsecond before the write it guards, and two
 * requests in flight both get the answer "not enrolled yet". The unique index on
 * (learner_id, course_id) is what actually holds the line; this test is what proves it
 * holds, in the case that made the rule insufficient in the first place.
 *
 * Two processes, one row, twenty rounds: a fork, an OS-level barrier file so both
 * commands are inside the transaction together, and an assertion on the rows afterwards.
 * The loser has to hear `trainee_already_in_course` - a duplicate-key 500 would pass a
 * "one row" assertion and still be the wrong answer to give a caller.
 */

beforeEach(function (): void {
    emptyEnrollmentSchema();
    emptyCatalogSchema();

    seedCourseCurriculum(uuid(3), [uuid(10), uuid(11)]);
});

/**
 * One EnrollLearner command, as the listener would build it.
 */
function enrolCommand(int $seed): EnrollLearner
{
    return new EnrollLearner(
        uuid($seed),
        uuid(2),
        learnerName('Anna de Vries'),
        uuid(3),
        at('2026-01-01 09:00:00'),
    );
}

it('writes exactly one row for two simultaneous enrollments, twenty times (PW-01)', function (): void {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('The race test needs pcntl: two processes on one index is the finding.');
    }

    // RefreshDatabase wraps a test in a transaction, and a second process cannot see work
    // that was never committed: the fixtures go in before the first fork, so both sides
    // race on rows that exist in the database and not only in this process's view of it.
    foreach (array_keys(config('database.connections')) as $connection) {
        $database = DB::connection((string) $connection);

        while ($database->transactionLevel() > 0) {
            $database->commit();
        }
    }

    for ($round = 1; $round <= 20; $round++) {
        DB::connection('enrollment')->table('enrollments')->delete();
        DB::connection('enrollment')->table('outbox_messages')->delete();

        $directory = sys_get_temp_dir().'/vakproef-enrolment-race-'.$round.'-'.getmypid();
        mkdir($directory, 0700, true);

        $ready = $directory.'/ready';
        $go = $directory.'/go';
        $result = $directory.'/result';

        $pid = pcntl_fork();

        if ($pid === -1) {
            throw new RuntimeException('pcntl_fork() failed: this test needs two processes.');
        }

        if ($pid === 0) {
            // The child: its own connection on the same schema, one command, the answer in
            // a file. Nothing of PHPUnit runs here, and the process is killed afterwards so
            // no shutdown handler writes a second coverage report for one test.
            try {
                foreach (array_keys(config('database.connections')) as $connection) {
                    DB::purge((string) $connection);
                }

                touch($ready);

                $deadline = microtime(true) + 10;

                while (! file_exists($go) && microtime(true) < $deadline) {
                    usleep(200);
                }

                app(CommandBus::class)->dispatch(enrolCommand($round + 1000));

                file_put_contents($result, 'ok');
            } catch (Throwable $error) {
                file_put_contents($result, $error::class.'|'.$error->getMessage());
            }

            if (function_exists('posix_kill')) {
                posix_kill((int) getmypid(), SIGKILL);
            }

            exit(0);
        }

        // The child closes the connections it inherited on its way in, which ends this
        // process's server session too - they are the same session. New ones are opened on
        // this side of the fork, so nothing the child closes is one this process still uses.
        foreach (array_keys(config('database.connections')) as $connection) {
            DB::purge((string) $connection);
        }

        $deadline = microtime(true) + 10;

        while (! file_exists($ready) && microtime(true) < $deadline) {
            usleep(200);
        }

        touch($go);

        $mine = 'ok';

        try {
            app(CommandBus::class)->dispatch(enrolCommand($round));
        } catch (Throwable $error) {
            $mine = $error::class.'|'.$error->getMessage();
        }

        pcntl_waitpid($pid, $status);

        // The child closed the connections it inherited on its way out - the same server
        // session this process still holds - so this side asks for fresh ones before it
        // reads the rows. A stale socket here would fail the test for the wrong reason.
        foreach (array_keys(config('database.connections')) as $connection) {
            DB::purge((string) $connection);
        }

        $theirs = (string) file_get_contents($result);

        $rows = DB::connection('enrollment')->table('enrollments')
            ->where('learner_id', uuid(2)->toString())
            ->where('course_id', uuid(3)->toString())
            ->count();

        // One seat, and one winner: whoever lost was told the rule, not handed a 500 from
        // the index. Both answers are one `AlreadyEnrolled` away from each other, so the
        // pair is compared as a set rather than by which process happened to win.
        expect($rows)->toBe(1, sprintf('round %d: %d rows, mine=%s, theirs=%s', $round, $rows, $mine, $theirs));

        $answers = [$mine, $theirs];

        $winners = array_filter($answers, static fn (string $answer): bool => $answer === 'ok');
        $refusals = array_filter($answers, static fn (string $answer): bool => str_starts_with($answer, AlreadyEnrolled::class.'|'));

        expect($winners)->toHaveCount(1, sprintf('round %d: no winner (mine=%s, theirs=%s)', $round, $mine, $theirs))
            ->and($refusals)->toHaveCount(1, sprintf('round %d: not one named refusal (mine=%s, theirs=%s)', $round, $mine, $theirs));

        array_map(unlink(...), glob($directory.'/*') ?: []);
        rmdir($directory);
    }
});

it('refuses the second enrollment of one learner through the command (PW-01)', function (): void {
    app(CommandBus::class)->dispatch(enrolCommand(1));

    expect(fn () => app(CommandBus::class)->dispatch(enrolCommand(2)))
        ->toThrow(AlreadyEnrolled::class);

    expect(DB::connection('enrollment')->table('enrollments')->count())->toBe(1);
});
