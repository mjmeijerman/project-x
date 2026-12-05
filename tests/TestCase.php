<?php

declare(strict_types=1);

namespace Tests;

use App\Http\Support\TwoFactorGate;
use Illuminate\Cache\RateLimiter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Vakproef\Shared\Domain\Account\Audience;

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
     * Signs an account in as one that has already passed its second factor.
     *
     * Every signed-in page now sits behind the gate, and a test about a course list is
     * not a test about signing in: "this account is signed in" means the whole of a
     * finished sign-in, which includes the factor. Setting the same session flag the
     * challenge sets is the smallest honest fixture - it is state the application itself
     * produces, and it is what the browser has after typing a code.
     *
     * The tests that are about the gate call actingAsWithoutSecondFactor(), so the two
     * preconditions cannot be confused.
     */
    final public function actingAs(Authenticatable $user, $guard = null): self
    {
        parent::actingAs($user, $guard);

        $this->passSecondFactor($guard ?? 'admin', (string) $user->getAuthIdentifier());

        return $this;
    }

    /**
     * Mark the second factor as answered for the session this test is building.
     *
     * Straight into the store, not through withSession(): starting a store ages the flash
     * data the previous request in the same test left behind, and "the sentence the
     * redirect flashed" is exactly what a functional test reads back. The array handler
     * persists nothing, so a later StartSession loads nothing over this.
     *
     * A test that is about the second factor itself uses actingAsWithoutSecondFactor()
     * and walks the pages, so the flag here never stands in for the journey.
     *
     * The account and the door go with the flag because the application asks all three:
     * a pass belongs to one account on one door, and a session that answered the factor
     * for somebody else - a colleague the panel acted on, a trainee signed in next in the
     * same browser - must not carry that answer.
     */
    final public function passSecondFactor(?string $guard = null, ?string $accountId = null): self
    {
        [$door, $id] = $this->secondFactorAccount($guard, $accountId);

        $this->app['session']->put([
            TwoFactorGate::PASSED => true,
            TwoFactorGate::ACCOUNT => $id,
            TwoFactorGate::AUDIENCE => $door->value,
        ]);

        return $this;
    }

    /**
     * Signs an account in the way a half-finished sign-in looks: signed in, factor open.
     */
    final public function actingAsWithoutSecondFactor(Authenticatable $user, ?string $guard = null): self
    {
        return parent::actingAs($user, $guard);
    }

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
        $this->useOwnCache();
        $this->useOwnTempDisk();

        return parent::setUpTraits();
    }

    /**
     * Which account the pass is for: the one asked for, or the one the test signed in.
     *
     * Guessing is the one thing this must not do - a pass written for the wrong account
     * hides a gate that is still shut - so an unresolvable call throws instead of
     * writing a flag nothing will match.
     *
     * @return array{0: Audience, 1: string}
     */
    private function secondFactorAccount(?string $guard, ?string $accountId): array
    {
        $door = $guard === null
            ? match (true) {
                $this->app['auth']->guard('trainee')->check() => Audience::Trainee,
                $this->app['auth']->guard('admin')->check() => Audience::Admin,
                default => null,
            }
        : ($guard === 'trainee' ? Audience::Trainee : Audience::Admin);

        $id = $accountId ?? ($door === null ? null : (string) $this->app['auth']->guard(TwoFactorGate::guard($door))->id());

        if ($door === null || $id === null || $id === '') {
            throw new RuntimeException('passSecondFactor() needs an account: sign one in first, or pass the guard and the id.');
        }

        return [$door, $id];
    }

    /**
     * Every test gets a cache nobody else shares.
     *
     * The test stack's container runs the browser journey too, and that journey names a
     * second store for the second factor, because its own state has to survive from the
     * POST that starts a sign-in to the GET that asks for the code. An environment
     * variable is whatever the container last set, and a suite that shares "the step this
     * code has spent" with the test before it fails for a reason that has nothing to do
     * with the code under test. So the suite says it here, where no env file can argue:
     * one store, the array driver, for everything.
     */
    private function useOwnCache(): void
    {
        $this->app['config']->set('cache.default', 'array');
        $this->app['config']->set('two_factor.cache_store', null);
        // Filament asks for a store by name, and its own cache store is the file store in
        // the browser stack. A test pushes and pulls its toast inside one request, so the
        // array store answers it - and sixteen workers sharing one file tree do not.
        $this->app['config']->set('filament.cache_store', 'array');
        $this->app->forgetInstance('cache');
        $this->app->forgetInstance('cache.store');

        // The limiter counts in that store, and a count that belongs to the previous
        // test is a 429 for a request that has not been made: it has to be rebuilt from
        // the store this test is on.
        $this->app->forgetInstance(RateLimiter::class);
    }

    /**
     * Every worker uploads into a directory nobody else writes to.
     *
     * Livewire names the `tmp-for-tests` disk under APP_ENV=testing - that disk is a real
     * directory for the browser journey, so it is not faked by the tests that need it - and
     * all eight parallel workers were writing into the same tree. Livewire's own cleanup
     * lists that tree, checks `exists()`, then calls `lastModified()`, so a file another
     * worker moved away in that window fails as `UnableToRetrieveMetadata` / "filemtime():
     * stat failed" in whichever upload was in flight: an upload test failing on a directory
     * it does not own.
     *
     * `Storage::fake()` is the mechanism, because it is the one Laravel already gives a
     * per-worker root to (`_test_{token}` behind the configured path) and it empties the
     * directory at the start of every test. A serial run gets no token: it must keep the
     * configured root, which is the one the browser journey running beside it also uses.
     */
    private function useOwnTempDisk(): void
    {
        $token = ParallelTesting::token();

        if ($token === null || $token === false || $token === '') {
            return;
        }

        Storage::fake('tmp-for-tests');

        // The manager knows the new root; the config array is what a test (and the next
        // reader) looks at, so the two say the same thing without anybody repeating
        // Laravel's `_test_{token}` naming.
        $this->app['config']->set(
            'filesystems.disks.tmp-for-tests.root',
            rtrim(Storage::disk('tmp-for-tests')->path(''), '/'),
        );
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
