<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Every connection in the transaction, not just the default one.
     *
     * RefreshDatabase wraps the default connection in a transaction and rolls it back
     * after each test. The contexts write on their own connections (catalog, enrollment,
     * certification, shared, trainee), so a test that saved an enrollment used to leave
     * the row behind for whatever ran next on that worker: a serial run hid it because
     * the order never changed, and a parallel run put the same rows in front of tests
     * that had never seen them.
     *
     * A property and not a method: RefreshDatabase brings its own
     * `connectionsToTransact()`, a trait method beats a method inherited from this class,
     * and the trait reads this property when it exists. Filled before the trait runs.
     *
     * @var list<string>
     */
    protected $connectionsToTransact = [];

    /**
     * One database per parallel worker, and a refusal to run anywhere else.
     *
     * `make test` runs the suites with Pest's parallel runner, and eight workers cannot
     * share one schema: RefreshDatabase's transaction covers one connection, while the
     * suites also write on the context connections, and two workers emptying the same
     * table is a failure that has nothing to do with the code under test.
     *
     * `make test-db` builds `vakproef_testing_template` once, migrated, and clones it to
     * `vakproef_testing_test_1..8` - the name Laravel's own parallel support picks for a
     * worker, so its switch and this clone are one database. This hook points every
     * connection at the clone that belongs to the worker's TEST_TOKEN, before
     * RefreshDatabase looks at the tree. The
     * clone already carries every migration, so the worker says so and skips
     * `migrate:fresh` - otherwise eight workers would migrate eight times for a schema
     * that exists.
     *
     * Serial runs (coverage, a filtered run, a single file) get no token: nothing is
     * switched and nothing is skipped. A worker with no clone of its own falls back to
     * the base database, so the suites still run before `make test-db` has ever run.
     *
     * The guard is the safety the phpunit.xml constant used to provide: the database
     * name comes from the environment now, so a bare `php artisan test` in the
     * development container would point at the development schema. It fails here, on
     * the first test, before a migration can drop a table.
     *
     * setUpTraits() and not a Pest hook: it runs once the application exists (config and
     * facades need it) and before the traits run, which is the first moment a test can
     * migrate anything.
     *
     * @return array<string, bool>
     */
    protected function setUpTraits(): array
    {
        $this->useTestingDatabase();

        return parent::setUpTraits();
    }

    private function useTestingDatabase(): void
    {
        $database = (string) config('database.connections.mysql.database');

        if (! str_starts_with($database, 'vakproef_testing')) {
            throw new RuntimeException(sprintf(
                'The suites refuse to run against "%s": only a vakproef_testing schema is a test schema.',
                $database,
            ));
        }

        $connections = [];

        foreach ((array) config('database.connections') as $name => $connection) {
            if (is_array($connection) && in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
                $connections[] = (string) $name;
            }
        }

        $this->connectionsToTransact = $connections;

        $token = ParallelTesting::token();

        if ($token === null || $token === '' || $token === 0 || $token === '0') {
            return;
        }

        // Laravel switches the default connection to `<database>_test_<token>` before
        // this runs, for the tests that use its database traits, and not at all for the
        // others. Strip that suffix first: the clone to look for is the same either way.
        $base = (string) preg_replace('/_test_\d+$/', '', $database);
        $worker = $base.'_test_'.$token;

        // No clone for this token (a plain parallel run without `make test-db`): stay on
        // the base database and let Laravel migrate it, as a serial run does.
        if (DB::selectOne('select schema_name from information_schema.schemata where schema_name = ?', [$worker]) === null) {
            return;
        }

        $switched = [];

        foreach (array_keys(config('database.connections')) as $name) {
            $name = (string) $name;
            $connection = config('database.connections.'.$name);

            if (! is_array($connection) || ! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
                continue;
            }

            config()->set('database.connections.'.$name.'.database', $worker);
            $switched[] = $name;
        }

        foreach ($switched as $name) {
            DB::purge($name);
        }

        if (Schema::hasTable('migrations')) {
            RefreshDatabaseState::$migrated = true;
        }
    }
}
