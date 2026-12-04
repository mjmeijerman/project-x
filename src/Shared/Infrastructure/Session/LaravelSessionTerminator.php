<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Session;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\SessionTerminator;

/**
 * Ends an account's sessions by deleting the rows that hold them.
 *
 * Laravel's session guard writes `login_<guard>_<sha1 of the guard class>` into the
 * session, so a session row can be recognised from its payload alone. That is what this
 * class does: decode the payload of every row, and delete the ones whose login key names
 * this account and this guard.
 *
 * Only the database session driver can be read this way; a stack that keeps sessions in
 * Redis or on disk is signed out by the account provider on its next request instead,
 * which is the same promise measured one page later. Nothing here is a domain rule, so
 * it may name the framework.
 */
final readonly class LaravelSessionTerminator implements SessionTerminator
{
    public function __construct(private DatabaseManager $database) {}

    public function terminate(Audience $audience, string $accountId): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        $connection = $this->connection();
        $table = (string) config('session.table', 'sessions');
        $prefix = 'login_'.$audience->value.'_';

        $doomed = [];

        foreach ($connection->table($table)->select(['id', 'payload'])->cursor() as $row) {
            $data = self::sessionData((string) $row->payload);

            foreach ($data as $key => $value) {
                if (str_starts_with((string) $key, $prefix) && (string) $value === $accountId) {
                    $doomed[] = $row->id;

                    break;
                }
            }
        }

        foreach (array_chunk($doomed, 200) as $chunk) {
            $connection->table($table)->whereIn('id', $chunk)->delete();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function sessionData(string $payload): array
    {
        $decoded = base64_decode($payload, true);

        if ($decoded === false) {
            return [];
        }

        $data = @unserialize($decoded, ['allowed_classes' => false]);

        return is_array($data) ? $data : [];
    }

    private function connection(): ConnectionInterface
    {
        $name = config('session.connection');

        return $this->database->connection(is_string($name) && $name !== '' ? $name : null);
    }
}
