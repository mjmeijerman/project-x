<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use App\Models\AdminUser;
use App\Models\ApiToken;
use App\Models\TraineeUser;
use Vakproef\Shared\Domain\Account\ApiTokens;
use Vakproef\Shared\Domain\Account\Audience;

/**
 * Ends an account's API tokens by deleting the rows that hold them.
 *
 * Deleting is the right shape here, unlike a session that is signed out but stays a row:
 * the hash is what is stored, and a token nobody holds is not worth keeping. The next call
 * with the same token finds no row, which is a 401 - the same answer as a token that was
 * never issued, so the caller learns nothing about when the access was taken away.
 *
 * The morph class is read from the model instead of written out, because the type the
 * token table stores is the framework's word for the account, not ours.
 */
final readonly class SanctumApiTokens implements ApiTokens
{
    public function revokeAllFor(Audience $audience, string $accountId): void
    {
        ApiToken::query()
            ->where('tokenable_type', self::morphClass($audience))
            ->where('tokenable_id', $accountId)
            ->delete();
    }

    /**
     * @return class-string<AdminUser|TraineeUser>
     */
    private static function accountModel(Audience $audience): string
    {
        return $audience === Audience::Admin ? AdminUser::class : TraineeUser::class;
    }

    private static function morphClass(Audience $audience): string
    {
        $model = self::accountModel($audience);

        return (new $model)->getMorphClass();
    }
}
