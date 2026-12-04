<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Account;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The account provider both guards use, and the reason a revoked account cannot sign in.
 *
 * Laravel asks this class twice: once to find the row behind a typed address, and once
 * per request to revive the session's user. Filtering at the model query refuses both,
 * and it refuses with no sentence of its own - a revoked account fails exactly like a
 * wrong password, because the caller never finds a row to compare against.
 *
 * It also ends a session that was opened before the revocation: the next request cannot
 * resolve its user, so the guard is a guest and the page is the login page.
 */
final class ActiveAccountProvider extends EloquentUserProvider
{
    /**
     * @param  Model|null  $model
     */
    /**
     * @param  Model|string|null  $model
     * @return Builder<Model>
     */
    protected function newModelQuery($model = null): Builder
    {
        if (! $model instanceof Model) {
            $model = $this->createModel();
        }

        return parent::newModelQuery($model)
            ->whereNull($model->qualifyColumn('revoked_at'))
            ->whereNull($model->qualifyColumn('deleted_at'));
    }
}
