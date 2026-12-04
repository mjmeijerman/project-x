<?php

declare(strict_types=1);

use App\Http\Support\ApiAbilities;
use App\Models\AdminUser;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Vakproef\Shared\Domain\Account\Audience;

/*
 * Issuing a token is an operator's act on the instance, done from the shell.
 *
 * What the tests pin is the contract the operator and the integration depend on: a token
 * that works, printed once; a token that carries the account kind's scopes unless it was
 * narrowed; a refused issue for an account that has no access; and a revocation that
 * revokes all of them. Nothing here reads the plain token back out of the database,
 * because nothing can: the row holds a hash.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptyTraineeSchema();
});

/**
 * The plain token as the operator's terminal shows it: the one line that is not prose.
 */
function issuedToken(): string
{
    $found = preg_match('/^[0-9]+\|[A-Za-z0-9]+$/m', Artisan::output(), $matches);

    if ($found !== 1) {
        throw new RuntimeException('The command printed no token: '.Artisan::output());
    }

    return $matches[0];
}

it('issues a working token for an admin, with the scopes of its kind', function (): void {
    anAdmin();

    expect(Artisan::call('vakproef:api-token', ['email' => 'beheer@example.com']))->toBe(0);

    $token = issuedToken();

    withApiToken($token)
        ->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(201);

    $row = DB::connection('shared')->table('personal_access_tokens')->firstOrFail();

    expect(json_decode((string) $row->abilities, true))->toBe(ApiAbilities::defaultsFor(Audience::Admin))
        ->and($row->token)->not->toBe($token)
        ->and($row->expires_at)->not->toBeNull();
});

it('issues a learner token that may enrol and nothing else', function (): void {
    aTrainee();

    expect(Artisan::call('vakproef:api-token', [
        'email' => 'anna@example.com',
        '--trainee' => true,
    ]))->toBe(0);

    $token = issuedToken();

    withApiToken($token)
        ->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(403);

    expect(json_decode((string) DB::connection('shared')->table('personal_access_tokens')->value('abilities'), true))
        ->toBe(ApiAbilities::defaultsFor(Audience::Trainee));
});

it('narrows a token to the abilities it was given', function (): void {
    anAdmin();

    expect(Artisan::call('vakproef:api-token', [
        'email' => 'beheer@example.com',
        '--ability' => [ApiAbilities::COURSES_WRITE],
    ]))->toBe(0);

    $token = issuedToken();

    withApiToken($token)
        ->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(201);

    withApiToken($token)
        ->postJson(sprintf('/certificates/%s/revoke', uuid(7)->toString()), ['reason' => 'Fraud'])
        ->assertStatus(403);
});

it('refuses an address that is not an account', function (): void {
    expect(Artisan::call('vakproef:api-token', ['email' => 'niemand@example.com']))->toBe(1);

    expect(Artisan::output())->toContain('No admin account with address niemand@example.com.')
        ->and(DB::connection('shared')->table('personal_access_tokens')->count())->toBe(0);
});

it('refuses an account whose access was revoked', function (): void {
    $admin = anAdmin();

    DB::connection('shared')->table('admin_users')
        ->where('id', $admin->getKey())
        ->update(['revoked_at' => '2026-01-02 09:00:00']);

    expect(Artisan::call('vakproef:api-token', ['email' => 'beheer@example.com']))->toBe(1);

    expect(Artisan::output())->toContain('has no access')
        ->and(DB::connection('shared')->table('personal_access_tokens')->count())->toBe(0);
});

it('revokes every token of an account and issues nothing', function (): void {
    $admin = anAdmin();
    $admin->createToken('eerste', ApiAbilities::defaultsFor(Audience::Admin), at('+1 hour'));
    $admin->createToken('tweede', ApiAbilities::defaultsFor(Audience::Admin), at('+1 hour'));

    expect(DB::connection('shared')->table('personal_access_tokens')->count())->toBe(2);

    expect(Artisan::call('vakproef:api-token', [
        'email' => 'beheer@example.com',
        '--revoke' => true,
    ]))->toBe(0);

    expect(Artisan::output())->toContain('Revoked 2 token(s)')
        ->and(DB::connection('shared')->table('personal_access_tokens')->count())->toBe(0)
        ->and(AdminUser::query()->where('email', 'beheer@example.com')->exists())->toBeTrue();
});
