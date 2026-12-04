<?php

declare(strict_types=1);

use App\Filament\Pages\Outbox;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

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

function outboxRow(string $connection, string $table, string $eventName, string $status = 'pending', int $attempts = 0, ?string $reason = null): void
{
    DB::connection($connection)->table($table)->insert([
        'event_id' => uuid(700 + $attempts)->toString(),
        'event_name' => $eventName,
        'payload' => '{}',
        'occurred_at' => '2026-01-01 09:00:00',
        'correlation_id' => null,
        'status' => $status,
        'attempts' => $attempts,
        'last_error' => $reason ?? ($attempts > 0 ? 'The listener threw' : null),
        'failed_at' => $status === 'failed' ? '2026-01-01 09:05:00' : null,
    ]);
}

it('shows a pending fact from every context, not only from Enrollment', function (): void {
    outboxRow('catalog', 'catalog_outbox_messages', 'catalog.lesson_added');
    outboxRow('trainee', 'trainee_outbox_messages', 'trainee.trainee_invited');
    outboxRow('enrollment', 'outbox_messages', 'enrollment.learner_enrolled');

    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/outbox')
        ->assertOk()
        // The sentence, not the wire format: an operator reads "Les toegevoegd".
        ->assertSee(__('outbox.event.catalog.lesson_added'))
        ->assertSee(__('outbox.event.trainee.trainee_invited'))
        ->assertSee(__('outbox.event.enrollment.learner_enrolled'))
        ->assertDontSee('catalog.lesson_added')
        ->assertDontSee('trainee.trainee_invited')
        ->assertSee('Catalog')
        ->assertSee('Trainee');
});

it('counts what is open, what failed and what went out, per context', function (): void {
    outboxRow('catalog', 'catalog_outbox_messages', 'catalog.lesson_added');
    outboxRow('catalog', 'catalog_outbox_messages', 'catalog.lesson_added', 'failed', 3);
    outboxRow('trainee', 'trainee_outbox_messages', 'trainee.trainee_invited', 'dispatched', 1);

    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/outbox')
        ->assertOk()
        // Three answers, and the page gives all three per context: one open catalog row,
        // one that will not be tried again unless somebody says so, one that went out.
        ->assertSee(__('outbox.open', ['count' => 1]))
        ->assertSee(__('outbox.failed', ['count' => 1]))
        ->assertSee(__('outbox.dispatched_count', ['count' => 1]))
        ->assertSee('Catalog')
        ->assertSee('Trainee')
        // A status is a word, not the column value: `dispatched` is not a sentence.
        ->assertSee(__('outbox.status.failed'))
        ->assertSee(__('outbox.status.dispatched'))
        ->assertDontSee('>dispatched<', false)
        ->assertDontSee('>failed<', false);
});

it('shows the reason of a failed message and one retry action for it', function (): void {
    outboxRow('trainee', 'trainee_outbox_messages', 'trainee.trainee_invited', 'failed', 6, 'Course x is not published (course_not_published)');
    outboxRow('trainee', 'trainee_outbox_messages', 'trainee.seat_granted', 'dispatched', 1);

    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/outbox')
        ->assertOk()
        ->assertSee(__('outbox.status.failed'))
        ->assertSee('Course x is not published (course_not_published)')
        // One action, on the one row that can use it: a sent message has nothing to retry.
        ->assertSeeInOrder([__('outbox.status.failed'), __('outbox.retry')])
        ->assertDontSee(__('outbox.retry_impossible'));
});

it('re-opens one failed row and leaves every other row where it was', function (): void {
    Filament::setCurrentPanel('admin');

    outboxRow('trainee', 'trainee_outbox_messages', 'trainee.trainee_invited', 'failed', 6, 'Course x is not published (course_not_published)');
    outboxRow('trainee', 'trainee_outbox_messages', 'trainee.seat_granted', 'failed', 2);

    Livewire::actingAs(anAdmin(), 'admin')
        ->test(Outbox::class)
        ->call('retry', 'trainee', uuid(706)->toString())
        ->assertHasNoErrors();

    $reopened = DB::connection('trainee')->table('trainee_outbox_messages')->where('event_id', uuid(706)->toString())->first();
    $untouched = DB::connection('trainee')->table('trainee_outbox_messages')->where('event_id', uuid(702)->toString())->first();

    // The row is back in the queue, honestly: the attempts it burned and the reason it
    // burned them on are still there for whoever re-opened it.
    expect($reopened?->status)->toBe('pending')
        ->and($reopened?->failed_at)->toBeNull()
        ->and($reopened?->attempts)->toBe(6)
        ->and($reopened?->last_error)->toBe('Course x is not published (course_not_published)')
        ->and($untouched?->status)->toBe('failed')
        ->and($untouched?->attempts)->toBe(2);
});

it('is behind the admin guard like the rest of the panel', function (): void {
    $this->get('/admin/outbox')->assertRedirect();
});
