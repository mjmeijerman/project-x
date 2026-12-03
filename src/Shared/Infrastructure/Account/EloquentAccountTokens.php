<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use Vakproef\Shared\Domain\Account\AccountToken;
use Vakproef\Shared\Domain\Account\AccountTokens;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\IssuedToken;
use Vakproef\Shared\Domain\Id;

/**
 * The token rows, on the shared connection.
 *
 * Only the hash is stored. Asking never writes, so refreshing the page behind a link
 * cannot burn it; consuming stamps used_at once, and the second click is refused.
 */
final readonly class EloquentAccountTokens implements AccountTokens
{
    public function issue(Audience $audience, string $email, AccountToken $token, \DateTimeImmutable $at): void
    {
        AccountTokenRecord::query()->create([
            'id' => Id::generate()->toString(),
            'audience' => $audience->value,
            'email' => $email,
            'token_hash' => $token->hash(),
            'expires_at' => AccountToken::expiryFrom($at)->format('Y-m-d H:i:s'),
            'used_at' => null,
        ]);
    }

    public function find(string $tokenHash): ?IssuedToken
    {
        $row = AccountTokenRecord::query()->where('token_hash', $tokenHash)->first();

        if ($row === null) {
            return null;
        }

        return new IssuedToken(
            Audience::from((string) $row->audience),
            (string) $row->email,
            $row->expires_at->toDateTimeImmutable(),
            $row->used_at !== null,
        );
    }

    public function consume(string $tokenHash, \DateTimeImmutable $at): void
    {
        AccountTokenRecord::query()
            ->where('token_hash', $tokenHash)
            ->whereNull('used_at')
            ->update(['used_at' => $at->format('Y-m-d H:i:s')]);
    }

    public function revokeAllFor(Audience $audience, string $email, \DateTimeImmutable $at): void
    {
        AccountTokenRecord::query()
            ->where('audience', $audience->value)
            ->where('email', $email)
            ->whereNull('used_at')
            ->update(['used_at' => $at->format('Y-m-d H:i:s')]);
    }
}
