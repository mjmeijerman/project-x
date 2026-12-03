<?php

declare(strict_types=1);

/*
 * "Inloggen als": an admin borrows a learner's session, the shell says so on every page,
 * the panel is closed while the banner is up, and ending it is one form. The audit trail
 * is a pair of facts on the shared outbox, so a start without an end is visible.
 */

use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    emptyTraineeSchema();
    emptySharedSchema();
});

it('signs an admin in as a learner, and back out again', function (): void {
    $admin = anAdmin('kijker@example.test');
    aTrainee('anna@example.test');

    $traineeId = (string) DB::connection('trainee')->table('trainees')->value('id');

    $this->actingAs($admin, 'admin')
        ->post(route('admin.impersonate.start', ['trainee' => $traineeId]))
        ->assertRedirect(route('learner.courses.index'));

    expect((string) auth('trainee')->id())->toBe($traineeId)
        ->and(session('impersonator_id'))->toBe((string) $admin->getKey());

    // Every page of the shell says whose eyes these are, and the panel is shut.
    $this->get(route('learner.courses.index'))
        ->assertOk()
        ->assertSee(__('trainee.shell.impersonating', ['name' => 'Anna de Vries']))
        ->assertSee(__('trainee.shell.back_to_admin'));

    $this->get('/admin')->assertForbidden();

    // One form ends it: the learner session is gone, the admin session is not.
    $this->post(route('admin.impersonate.stop'))
        ->assertRedirect('/admin');

    expect(auth('trainee')->id())->toBeNull()
        ->and(session()->has('impersonator_id'))->toBeFalse()
        ->and((string) auth('admin')->id())->toBe((string) $admin->getKey());

    $this->get('/admin')->assertOk();
});

it('records the start and the end as facts, and refuses an unknown learner', function (): void {
    $admin = anAdmin();
    aTrainee('anna@example.test');

    $traineeId = (string) DB::connection('trainee')->table('trainees')->value('id');

    $this->actingAs($admin, 'admin')
        ->post(route('admin.impersonate.start', ['trainee' => $traineeId]))
        ->assertRedirect();

    $this->post(route('admin.impersonate.stop'))->assertRedirect('/admin');

    $names = DB::connection('shared')
        ->table('shared_outbox_messages')
        ->pluck('event_name')
        ->all();

    expect($names)->toContain('admin.impersonation_started')
        ->and($names)->toContain('admin.impersonation_stopped');

    $this->actingAs($admin, 'admin')
        ->post(route('admin.impersonate.start', ['trainee' => '00000000-0000-4000-8000-000000000001']))
        ->assertNotFound();
});
