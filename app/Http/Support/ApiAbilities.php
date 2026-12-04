<?php

declare(strict_types=1);

namespace App\Http\Support;

use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Vakproef\Shared\Domain\Account\Audience;

/**
 * The words a token's ability list is made of.
 *
 * An ability is scope, not identity: it says which *kind* of work a token may ask for,
 * and the policy that reads the account decides whether this caller may do it. An admin
 * token without courses:write is refused (403) before a controller runs; a learner token
 * with it gets past the scope and is refused by the policy, which is the second, separate
 * question.
 *
 * One constant per capability the API offers, so a route, the command that issues a token
 * and a test cannot spell them differently.
 */
final class ApiAbilities
{
    public const COURSES_WRITE = 'courses:write';

    public const ENROLLMENTS_WRITE = 'enrollments:write';

    public const CERTIFICATES_REVOKE = 'certificates:revoke';

    /**
     * What a token gets when the operator does not narrow it: everything its account kind
     * is allowed to reach, and nothing across the line. A learner's token never carries
     * courses:write, because there is no flow in which it would be the right answer.
     *
     * @return list<string>
     */
    public static function defaultsFor(Audience $audience): array
    {
        return match ($audience) {
            Audience::Admin => [self::COURSES_WRITE, self::CERTIFICATES_REVOKE],
            Audience::Trainee => [self::ENROLLMENTS_WRITE],
        };
    }

    /**
     * Sanctum's ability middleware for one ability, named in full.
     *
     * The framework registers no `abilities` alias of its own, and the route file says
     * what it means: the class, then the ability, the same way `auth:sanctum` names its
     * guard.
     */
    public static function middleware(string $ability): string
    {
        return CheckAbilities::class.':'.$ability;
    }
}
