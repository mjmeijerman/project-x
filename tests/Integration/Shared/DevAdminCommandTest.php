<?php

declare(strict_types=1);

use App\Models\AdminUser;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Vakproef\Shared\Infrastructure\Console\CreateDevAdminCommand;

/*
 * The demo admin is a convenience with a password that is in the README, so the
 * command that creates it owns two promises: it exists in a local stack without
 * anyone running a command, and it cannot exist in an instance real people sign in
 * to. A password someone changed survives, because the account is only created.
 */

beforeEach(function (): void {
    emptySharedSchema();
});

it('creates the demo admin and reports it', function (): void {
    expect(Artisan::call('vakproef:dev-admin'))->toBe(0)
        ->and(Artisan::output())->toContain('created');

    $admin = AdminUser::query()->where('email', CreateDevAdminCommand::EMAIL)->firstOrFail();

    expect(Hash::check(CreateDevAdminCommand::PASSWORD, (string) $admin->password))->toBeTrue();
});

it('creates the demo admin only once, so a changed password survives a restart', function (): void {
    AdminUser::query()->create([
        'email' => CreateDevAdminCommand::EMAIL,
        'identity_id' => anIdentity(CreateDevAdminCommand::EMAIL, 'een-heel-ander-wachtwoord'),
        'name' => 'Zelf ingesteld',
    ]);

    expect(Artisan::call('vakproef:dev-admin'))->toBe(0)
        ->and(Artisan::output())->toContain('left untouched');

    $admin = AdminUser::query()->where('email', CreateDevAdminCommand::EMAIL)->sole();

    expect($admin->name)->toBe('Zelf ingesteld')
        ->and(Hash::check('een-heel-ander-wachtwoord', (string) $admin->password))->toBeTrue();
});

it('answers whether the demo admin exists, for the from-empty check', function (): void {
    expect(Artisan::call('vakproef:dev-admin', ['--check' => true]))->toBe(1);

    Artisan::call('vakproef:dev-admin');

    expect(Artisan::call('vakproef:dev-admin', ['--check' => true]))->toBe(0);
});

it('refuses to create the demo admin anywhere real people sign in', function (string $environment): void {
    app()->detectEnvironment(fn (): string => $environment);

    expect(Artisan::call('vakproef:dev-admin'))->toBe(1)
        ->and(Artisan::output())->toContain('Refusing');

    expect(AdminUser::query()->count())->toBe(0);
})->with(['production', 'staging']);
