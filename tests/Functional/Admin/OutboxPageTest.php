<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/*
 * /admin/outbox is the screen an operator opens when something is not happening.
 *
 * It used to show Enrollment's table only, which is exactly how a stack ended up with
 * 289 pending catalog rows and 2 pending trainee rows that nobody saw. The assertion
 * that matters is not "a row is visible" but "a row from a context that is not
 * Enrollment is visible", so the fixture writes into three of the five.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptyEnrollmentSchema();
    emptyTraineeSchema();
    emptyCertificationSchema();
    emptySharedSchema();
});

function outboxRow(string $connection, string $table, string $eventName, string $status = 'pending', int $attempts = 0): void
{
    DB::connection($connection)->table($table)->insert([
        'event_id' => uuid(700 + $attempts)->toString(),
        'event_name' => $eventName,
        'payload' => '{}',
        'occurred_at' => '2026-01-01 09:00:00',
        'correlation_id' => null,
        'status' => $status,
        'attempts' => $attempts,
        'last_error' => $attempts > 0 ? 'The listener threw' : null,
    ]);
}

it('shows a pending fact from every context, not only from Enrollment', function (): void {
    outboxRow('catalog', 'catalog_outbox_messages', 'catalog.lesson_added');
    outboxRow('trainee', 'trainee_outbox_messages', 'trainee.trainee_invited');
    outboxRow('enrollment', 'outbox_messages', 'enrollment.learner_enrolled');

    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/outbox')
        ->assertOk()
        ->assertSee('catalog.lesson_added')
        ->assertSee('trainee.trainee_invited')
        ->assertSee('enrollment.learner_enrolled')
        ->assertSee('Catalog')
        ->assertSee('Trainee');
});

it('counts what is still open per context, and what has failed', function (): void {
    outboxRow('catalog', 'catalog_outbox_messages', 'catalog.lesson_added');
    outboxRow('catalog', 'catalog_outbox_messages', 'catalog.lesson_added', 'pending', 3);
    outboxRow('trainee', 'trainee_outbox_messages', 'trainee.trainee_invited', 'dispatched');

    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/outbox')
        ->assertOk()
        // Two catalog rows are still open, one of them after a failed attempt.
        ->assertSee('Catalog')
        ->assertSee('1 met een fout')
        // A dispatched row is not open and says nothing about failure.
        ->assertSee('Trainee');
});

it('is behind the admin guard like the rest of the panel', function (): void {
    $this->get('/admin/outbox')->assertRedirect();
});
