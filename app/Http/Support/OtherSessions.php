<?php

declare(strict_types=1);

namespace App\Http\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Vakproef\Shared\Domain\Account\Audience;

/**
 * Every session of one account, except the one asking.
 *
 * A password change is the moment everybody else's session has to end: people reset
 * because somebody may have had their password, and a session that outlives the reset
 * is the hole the reset was meant to close. The session that made the change stays,
 * because a person who is already signed in on this device is not signed out by their
 * own recovery.
 *
 * Laravel's session guard writes `login_<audience>_<sha1 of the guard class>` into the
 * session, so a row can be recognised from its payload alone. That recognises the
 * audience as well as the account, which is what the two doors need: ending a learner's
 * sessions must not end the panel session of the same person.
 *
 * The shared port (`SessionTerminator`) ends all of an account's sessions and takes no
 * exception; this is the narrower promise, next to the HTTP layer that makes it, and it
 * can retire once the port can say "except this one".
 *
 * Only the database session driver can be read this way. A stack that keeps sessions in
 * Redis or on disk ends them on the account provider's next request instead, which is
 * the same promise measured one page later.
 */
final readonly class OtherSessions
{
    public function __construct(private DatabaseManager $database) {}

    /**
     * @return int how many sessions were ended, which is what a log line and a test read
     */
    public function endFor(Audience $audience, string $accountId, ?string $exceptSessionId = null): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        $connection = $this->connection();
        $table = (string) config('session.table', 'sessions');
        $prefix = 'login_'.$audience->value.'_';

        $ended = 0;

        foreach ($connection->table($table)->select(['id', 'payload'])->cursor() as $row) {
            $id = (string) $row->id;

            if ($exceptSessionId !== null && $id === $exceptSessionId) {
                continue;
            }

            if (! self::holds($audience, $prefix, (string) $row->payload, $accountId)) {
                continue;
            }

            $connection->table($table)->where('id', $id)->delete();

            $ended++;
        }

        return $ended;
    }

    /**
     * Whether this payload is the login of that account on that door.
     *
     * The guard name is the prefix, not the whole key: the sha1 after it is the guard
     * class, which no test may depend on.
     */
    private static function holds(Audience $audience, string $prefix, string $payload, string $accountId): bool
    {
        $decoded = base64_decode($payload, true);

        if ($decoded === false) {
            return false;
        }

        $data = @unserialize($decoded, ['allowed_classes' => false]);

        if (! is_array($data)) {
            return false;
        }

        foreach ($data as $key => $value) {
            if (str_starts_with((string) $key, $prefix) && (string) $value === $accountId) {
                return true;
            }
        }

        return false;
    }

    private function connection(): ConnectionInterface
    {
        $name = config('session.connection');

        return $this->database->connection(is_string($name) && $name !== '' ? $name : null);
    }
}
