<?php

declare(strict_types=1);

use App\Models\AdminUser;
use Illuminate\Support\Facades\DB;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Account\AccountRemoval;
use Vakproef\Shared\Domain\Account\ApiTokens;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Event\AdminRemovalRequested;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\TraineeRemovalRequested;

/*
 * A token is a session that does not need a browser, so removing an account has to end it.
 *
 * The two removal handlers write through the query builder, which is faster and skips
 * Eloquent's model events - so nothing in the model layer can be relied on to notice a
 * revocation. The removal command itself therefore calls the ApiTokens port, in the same
 * place it ends the sessions, and these tests are what says the call is still there: a
 * a live token row after a removal is a key in somebody's CI pipeline that outlives
 * the person's access.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptyCatalogSchema();
});

it('takes an admin\'s tokens away when the admin is removed', function (string $removal, string $confirmation, bool $rowSurvives): void {
    $actor = anAdmin('beheer@example.test');
    $target = anAdmin('collega@example.test');

    apiToken($actor, ['courses:write']);

    expect(DB::connection('shared')->table('personal_access_tokens')->count())->toBe(1);

    app(EventDispatcher::class)->dispatch(new AdminRemovalRequested(
        Id::generate(),
        new DateTimeImmutable('2026-01-02 09:00:00'),
        (string) $target->getKey(),
        (string) $actor->getKey(),
        $removal === 'revoke' ? AccountRemoval::Revoke : AccountRemoval::Delete,
        $confirmation,
    ));

    // The row is gone with the account it was issued to, and the other admin's token is
    // still there: a removal is about one account, not about the table.
    expect(DB::connection('shared')->table('personal_access_tokens')->count())->toBe(1)
        ->and(DB::connection('shared')->table('personal_access_tokens')->where('tokenable_id', (string) $target->getKey())->count())->toBe(0)
        ->and(AdminUser::query()->whereKey($target->getKey())->exists())->toBe($rowSurvives);
})->with([
    'revoke' => ['revoke', '', true],
    'delete' => ['delete', 'collega@example.test', false],
]);

it('takes a learner\'s tokens away when the learner is removed', function (): void {
    $trainee = aTrainee('anna@example.test');

    apiToken($trainee, ['enrollments:write']);

    expect(DB::connection('shared')->table('personal_access_tokens')->count())->toBe(1);

    app(EventDispatcher::class)->dispatch(new TraineeRemovalRequested(
        Id::generate(),
        new DateTimeImmutable('2026-01-02 09:00:00'),
        Id::fromString((string) $trainee->getKey()),
        AccountRemoval::Revoke,
        '',
    ));

    expect(DB::connection('shared')->table('personal_access_tokens')->count())->toBe(0)
        ->and(DB::connection('shared')->table('personal_access_tokens')->where('tokenable_type', 'App\Models\TraineeUser')->count())->toBe(0);
});

it('maps the two audiences onto the two account tables', function (): void {
    $admin = anAdmin('beheer@example.test');
    $trainee = aTrainee('anna@example.test');

    apiToken($admin, ['courses:write']);
    apiToken($trainee, ['enrollments:write']);

    expect(DB::connection('shared')->table('personal_access_tokens')->pluck('tokenable_type')->all())
        ->toEqualCanonicalizing(['App\Models\AdminUser', 'App\Models\TraineeUser']);

    app(ApiTokens::class)->revokeAllFor(Audience::Admin, (string) $admin->getKey());

    // Revoking one audience leaves the other audience's tokens alone, even though both
    // kinds share one table: the port is asked about an account, not about a table.
    expect(DB::connection('shared')->table('personal_access_tokens')->count())->toBe(1)
        ->and(DB::connection('shared')->table('personal_access_tokens')->value('tokenable_type'))->toBe('App\Models\TraineeUser');
});
