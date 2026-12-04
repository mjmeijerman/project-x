<?php

declare(strict_types=1);

namespace App\Models;

use Laravel\Sanctum\PersonalAccessToken;

/**
 * A personal access token, on the shared connection.
 *
 * Sanctum's own model writes to the default connection, which holds nothing here: the
 * tokens belong to the instance, so they sit beside the accounts in the shared schema.
 * The class carries no rule of its own - what a token may do is in its ability list and in
 * the policy that reads the account.
 */
final class ApiToken extends PersonalAccessToken
{
    protected $connection = 'shared';

    protected $table = 'personal_access_tokens';
}
