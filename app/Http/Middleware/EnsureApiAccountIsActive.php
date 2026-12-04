<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A token whose account lost its access is worth nothing on the next call.
 *
 * `auth:sanctum` resolves the row a token points at, and does not ask an account provider:
 * there is no session to re-check, so the check the two session guards get from the
 * `active-accounts` provider has to happen here, once, for both kinds of account. The
 * answer is a 401 and not a 403 - the caller is not "signed in with too few rights", the
 * token is simply no longer one - which is also what a token that was deleted looks
 * like, so a revocation and a removal are indistinguishable from outside.
 *
 * Revoking also deletes the rows (`ApiTokens` port), so this is the second lock: the first
 * one fires on the next write of the account, this one on the next request.
 */
final class EnsureApiAccountIsActive
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->user();

        $lost = $account === null
            || $account->getAttribute('revoked_at') !== null
            || $account->getAttribute('deleted_at') !== null;

        if ($lost) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        return $next($request);
    }
}
