<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use App\Models\AdminUser;
use App\Models\TraineeUser;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Account\TwoFactorState;

/**
 * The second factors, on the identity row both doors point at.
 *
 * The factor belongs to the person, not to the role: somebody who is both an admin and a
 * trainee has one authenticator and one set of recovery codes, and enrolling on one door
 * is enrolling on the other - which is what "sign in once" means in practice. The port is
 * still addressed by (door, account id), because that is what the sign-in path holds at
 * the moment it asks; the row it lands on is the identity's.
 *
 * The secret goes in through the model attribute and not through a query builder update:
 * the encrypted cast lives on the model, and an UPDATE that skips it would write plaintext
 * into a column that claims to be encrypted. One class, one row, and the row is the one
 * the sign-in path reads, so a factor cannot exist somewhere the guard does not look.
 */
final readonly class EloquentTwoFactorAccounts implements TwoFactorAccounts
{
    public function state(Audience $audience, string $accountId): ?TwoFactorState
    {
        $row = $this->row($audience, $accountId);

        if ($row === null) {
            return null;
        }

        $method = TwoFactorMethod::fromStored(self::text($row->two_factor_method));

        if ($method === null || $row->two_factor_confirmed_at === null) {
            return null;
        }

        return TwoFactorState::enrolled(
            $method,
            self::text($row->two_factor_secret),
            new \DateTimeImmutable((string) $row->two_factor_confirmed_at, new \DateTimeZone('UTC')),
            self::recoveryCodes($row),
        );
    }

    public function addressOf(Audience $audience, string $accountId): ?string
    {
        $row = $this->row($audience, $accountId);

        return $row === null ? null : (string) $row->email;
    }

    public function enrol(
        Audience $audience,
        string $accountId,
        TwoFactorMethod $method,
        ?string $secret,
        \DateTimeImmutable $confirmedAt,
        array $recoveryCodeHashes,
    ): void {
        $row = $this->row($audience, $accountId);

        if ($row === null) {
            return;
        }

        $row->two_factor_method = $method->value;
        $row->two_factor_secret = $secret;
        $row->two_factor_confirmed_at = $confirmedAt->format('Y-m-d H:i:s');

        $codes = [];

        foreach ($recoveryCodeHashes as $hash) {
            $codes[] = ['hash' => $hash, 'used' => false];
        }

        $row->two_factor_recovery_codes = json_encode($codes, \JSON_THROW_ON_ERROR);

        $row->save();
    }

    public function spendRecoveryCode(Audience $audience, string $accountId, string $codeHash): void
    {
        $row = $this->row($audience, $accountId);

        if ($row === null) {
            return;
        }

        $codes = self::recoveryCodes($row);
        $spent = [];

        foreach ($codes as $code) {
            $spent[] = hash_equals($code['hash'], $codeHash) ? ['hash' => $code['hash'], 'used' => true] : $code;
        }

        $row->two_factor_recovery_codes = json_encode($spent, \JSON_THROW_ON_ERROR);

        $row->save();
    }

    public function clear(Audience $audience, string $accountId): void
    {
        $row = $this->row($audience, $accountId);

        if ($row === null) {
            return;
        }

        $row->two_factor_method = null;
        $row->two_factor_secret = null;
        $row->two_factor_confirmed_at = null;
        $row->two_factor_recovery_codes = null;

        $row->save();
    }

    /**
     * @return list<array{hash: string, used: bool}>
     */
    private static function recoveryCodes(IdentityRecord $row): array
    {
        $raw = self::text($row->two_factor_recovery_codes);

        if ($raw === null) {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return [];
        }

        $codes = [];

        foreach ($decoded as $code) {
            if (is_array($code) && isset($code['hash']) && is_string($code['hash'])) {
                $codes[] = ['hash' => $code['hash'], 'used' => (bool) ($code['used'] ?? false)];
            }
        }

        return $codes;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * The identity behind the door's own row: the panel's guard resolves an admin role, the
     * learner's a trainee role, and both name one person.
     */
    private function row(Audience $audience, string $accountId): ?IdentityRecord
    {
        $identityId = $audience->isAdmin()
            ? AdminUser::query()->whereKey($accountId)->value('identity_id')
            : TraineeUser::query()->whereKey($accountId)->value('identity_id');

        if (! is_string($identityId) || $identityId === '') {
            return null;
        }

        return IdentityRecord::query()->whereKey($identityId)->first();
    }
}
