<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account\Console;

use App\Http\Support\ApiAbilities;
use App\Models\AdminUser;
use App\Models\TraineeUser;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Console\Command;
use Vakproef\Shared\Domain\Account\Audience;

/**
 * Hands a machine a token, or takes every one of them away.
 *
 * From the shell and not from the panel, because of what a token is: a secret that
 * lives for months and needs no second factor at every call. Issuing it is therefore an
 * operator's act on the instance, and the operator already has the far stronger thing -
 * root on the box, which can read the database and mint anything. Putting a "create token"
 * button in the panel would add an admin screen, an audit question and a second way to
 * mint tokens, for a job that happens once per integration.
 *
 * The second factor is not bypassed by this command: it is bypassed by nothing, because
 * it is never the weaker of the two doors. A shell on the instance is not reachable with a
 * password and a code.
 *
 * The plain token is printed once and never written down: the row holds a hash, so a dump
 * of the table is not a set of working tokens. Anything that can capture the operator's
 * terminal - a shell history, a log aggregator - can capture the token, which is why the
 * line is a bare `line()` and not an `info()`: `vakproef:api-token ... > token.txt` is a
 * legible way to keep it out of a scrollback.
 */
final class IssueApiTokenCommand extends Command
{
    protected $signature = 'vakproef:api-token
        {email : The address of the account the token is for}
        {--trainee : Issue it for a learner instead of an admin}
        {--ability=* : Narrow the token to these abilities instead of the defaults for the account kind}
        {--revoke : Revoke every token this account holds, and issue nothing}';

    protected $description = 'Issue, or revoke, a personal access token for the JSON API';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $audience = $this->option('trainee') === true ? Audience::Trainee : Audience::Admin;

        $account = $this->account($email, $audience);

        if ($account === null) {
            $this->error(sprintf('No %s account with address %s.', $audience->value, $email));

            return self::FAILURE;
        }

        if ($account->getAttribute('revoked_at') !== null || $account->getAttribute('deleted_at') !== null) {
            $this->error(sprintf('%s has no access, so there is nothing to issue and nothing to revoke.', $email));

            return self::FAILURE;
        }

        if ($this->option('revoke') === true) {
            $this->info(sprintf('Revoked %d token(s) of %s.', $account->tokens()->delete(), $email));

            return self::SUCCESS;
        }

        $abilities = $this->abilities($audience);

        // The row gets a date, the config stays the number: one source of truth for how
        // long a token lives, and no token that lives forever because a key was missing.
        $expiresAt = new DateTimeImmutable(
            sprintf('+%d days', (int) config('api.token_lifetime_days')),
            new DateTimeZone('UTC'),
        );

        $token = $account->createToken(
            sprintf('operator %s', gethostname() === false ? 'unknown' : gethostname()),
            $abilities,
            $expiresAt,
        );

        $this->line($token->plainTextToken);
        $this->info(sprintf(
            'Issued for %s (%s), expires %s, abilities: %s. It is shown once and stored hashed.',
            $email,
            $audience->value,
            $expiresAt->format(DateTimeInterface::ATOM),
            implode(', ', $abilities),
        ));

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function abilities(Audience $audience): array
    {
        /** @var list<string> $given */
        $given = array_values(array_filter(
            array_map(static fn (mixed $ability): string => (string) $ability, (array) $this->option('ability')),
            static fn (string $ability): bool => $ability !== '',
        ));

        return $given === [] ? ApiAbilities::defaultsFor($audience) : $given;
    }

    private function account(string $email, Audience $audience): AdminUser|TraineeUser|null
    {
        // A token names a role, because that is what a policy checks and what a request is
        // made for - never the identity a second door also uses.
        return $audience === Audience::Admin
            ? AdminUser::query()->where('email', $email)->first()
            : TraineeUser::query()->where('email', $email)->first();
    }
}
