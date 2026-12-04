<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * One person, one sign-in: the secrets move off the two role tables.
     *
     * Until now the panel's row and the learner's row each carried a password hash and a
     * second factor, so the same person holding both roles was two accounts with two
     * passwords and two codes. They are one person, and the schema now says so: an
     * identity carries what proves who somebody is (the password hash, the factor and its
     * recovery codes), and `admin_users` and `trainees` keep what a role needs and point at
     * it with `identity_id`.
     *
     * The address stays on both role tables on purpose. It is the key each door is looked
     * up by, and the framework's account lookup is a plain `where email = ?` on the door's
     * own table - a lookup that cannot reach another table without a provider method this
     * repository's name fence forbids us to write. The identity keeps the unique index on
     * the address, so it is still the one place an address can be claimed, and the two
     * copies are written together by the repositories (`EloquentTraineeRepository`,
     * `EloquentAdminAccounts`); an address that drifts is a bug in a write path, and a test
     * asserts the two agree after every invitation.
     *
     * Additive and reversible, in that order:
     *
     * 1. the identities table is created;
     * 2. every existing role row gets an identity, carrying the secrets it already had -
     *    the columns are copied as bytes, so a secret encrypted with this instance's key
     *    stays readable, and two rows with the same address share one identity instead of
     *    colliding on the unique index;
     * 3. only then are the secret columns dropped from the role tables.
     *
     * The role rows keep their ids: an enrollment, a certificate, an API token and a route
     * parameter all name a trainee or an admin by id, and none of them may come out of this
     * pointing at nothing. There is no foreign key between an identity and a role row,
     * because the two live on connections a deploy may split (ADR-0004): the id is the link,
     * exactly as `course_id` is elsewhere.
     *
     * `down()` puts the columns back and copies the secrets back to every role row that
     * points at an identity. A role row that shared an identity then gets a copy of it - the
     * split is the one thing this rollback cannot undo, because the schema it returns to has
     * no place to keep the two roles joined.
     */
    private const SECRET_COLUMNS = [
        'password',
        'two_factor_method',
        'two_factor_secret',
        'two_factor_confirmed_at',
        'two_factor_recovery_codes',
    ];

    public function up(): void
    {
        Schema::connection('shared')->create('identities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // The address is the identity's, and this unique index is what makes "one
            // person, one password" true instead of a convention two tables ignore.
            $table->string('email')->unique();
            // Null until somebody chooses one: an account nobody has accepted yet has no
            // hash, and an account without a hash cannot sign in - there is no temporary
            // password anywhere.
            $table->string('password')->nullable();
            $table->string('two_factor_method', 10)->nullable();
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamps();
        });

        foreach (self::roleTables() as $connection => $table) {
            Schema::connection($connection)->table($table, function (Blueprint $blueprint): void {
                $blueprint->uuid('identity_id')->nullable()->index()->after('id');
            });
        }

        $this->backfill('shared', 'admin_users');
        $this->backfill('trainee', 'trainees');

        foreach (self::roleTables() as $connection => $table) {
            Schema::connection($connection)->table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn(self::SECRET_COLUMNS);
            });
        }
    }

    public function down(): void
    {
        foreach (self::roleTables() as $connection => $table) {
            Schema::connection($connection)->table($table, function (Blueprint $blueprint): void {
                $blueprint->string('password')->nullable()->after('email');
                $blueprint->string('two_factor_method', 10)->nullable();
                $blueprint->text('two_factor_secret')->nullable();
                $blueprint->timestamp('two_factor_confirmed_at')->nullable();
                $blueprint->text('two_factor_recovery_codes')->nullable();
            });
        }

        foreach (self::roleTables() as $connection => $table) {
            $this->restore($connection, $table);
        }

        foreach (self::roleTables() as $connection => $table) {
            Schema::connection($connection)->table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn('identity_id');
            });
        }

        Schema::connection('shared')->dropIfExists('identities');
    }

    /**
     * @return array<string, string>
     */
    private static function roleTables(): array
    {
        return ['shared' => 'admin_users', 'trainee' => 'trainees'];
    }

    /**
     * Gives every role row an identity, reusing one that already holds the address.
     *
     * Two rows with one address - an admin who was also invited as a learner before this
     * change - end up sharing one identity, which is the state this migration exists to
     * produce. The first row wins on the secrets, because it is the one that could sign in.
     */
    private function backfill(string $connection, string $table): void
    {
        $rows = DB::connection($connection)->table($table)->orderBy('id')->get();

        foreach ($rows as $row) {
            $email = (string) $row->email;
            $existing = DB::connection('shared')->table('identities')->where('email', $email)->first();

            if ($existing === null) {
                $id = (string) Str::uuid();

                DB::connection('shared')->table('identities')->insert([
                    'id' => $id,
                    'email' => $email,
                    'password' => $row->password,
                    'two_factor_method' => $row->two_factor_method,
                    'two_factor_secret' => $row->two_factor_secret,
                    'two_factor_confirmed_at' => $row->two_factor_confirmed_at,
                    'two_factor_recovery_codes' => $row->two_factor_recovery_codes,
                    'created_at' => $row->created_at ?? now(),
                    'updated_at' => $row->updated_at ?? now(),
                ]);
            } else {
                $id = (string) $existing->id;
            }

            DB::connection($connection)->table($table)->where('id', $row->id)->update(['identity_id' => $id]);
        }
    }

    /**
     * Copies the secrets back onto the role rows, for a rollback to the two-table shape. A
     * role row whose identity is gone keeps what it can: its id and its name.
     */
    private function restore(string $connection, string $table): void
    {
        $rows = DB::connection($connection)->table($table)->get();

        foreach ($rows as $row) {
            $identity = $row->identity_id === null
                ? null
                : DB::connection('shared')->table('identities')->where('id', $row->identity_id)->first();

            if ($identity === null) {
                continue;
            }

            DB::connection($connection)->table($table)->where('id', $row->id)->update([
                'password' => $identity->password,
                'two_factor_method' => $identity->two_factor_method,
                'two_factor_secret' => $identity->two_factor_secret,
                'two_factor_confirmed_at' => $identity->two_factor_confirmed_at,
                'two_factor_recovery_codes' => $identity->two_factor_recovery_codes,
            ]);
        }
    }
};
