<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Support\DomainRefusal;
use App\Support\OutboxRetry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Vakproef\Shared\Domain\Id;

/**
 * One outbox page for all five contexts.
 *
 * The page used to show Enrollment's table and nothing else, which is how a dev stack
 * ended up with 289 pending catalog rows and 2 pending trainee rows that nobody could
 * see: the screen an operator opens first said "nothing to do". A context's outbox is
 * operational state, not a domain read, so reading all five here is not a cross-context
 * join - there is no join at all: five queries on five connections, merged in PHP and
 * sorted by the business timestamp.
 *
 * Three counts per context, because "is anything stuck" has three answers: open (will be
 * tried again), failed (will never be tried again unless a person says so) and dispatched
 * (gone). A row is finished when it says so - `failed` - and not because its attempt
 * count looks suspicious, which is what a page guessing at "attempts > 0" taught people
 * to read as a failure that the relay was about to retry.
 *
 * The "Opnieuw" button writes one row back to pending and nothing else: the retry lives
 * in each context's own relay, because the panel reads five tables and writes none of
 * them.
 */
final class Outbox extends Page
{
    /**
     * Context key => [label, connection, table].
     *
     * @var array<string, array{label: string, connection: string, table: string}>
     */
    private const CONTEXTS = [
        'catalog' => ['label' => 'Catalog', 'connection' => 'catalog', 'table' => 'catalog_outbox_messages'],
        'enrollment' => ['label' => 'Enrollment', 'connection' => 'enrollment', 'table' => 'outbox_messages'],
        'certification' => ['label' => 'Certification', 'connection' => 'certification', 'table' => 'certification_outbox_messages'],
        'trainee' => ['label' => 'Trainee', 'connection' => 'trainee', 'table' => 'trainee_outbox_messages'],
        'shared' => ['label' => 'Shared', 'connection' => 'shared', 'table' => 'shared_outbox_messages'],
    ];

    private const PER_CONTEXT = 100;

    protected static ?string $slug = 'outbox';

    protected string $view = 'filament.pages.outbox';

    public static function getNavigationLabel(): string
    {
        return __('outbox.navigation');
    }

    public function getTitle(): string
    {
        return __('outbox.title');
    }

    /**
     * The newest rows across every context, newest first.
     *
     * @return list<array{context: string, label: string, event_id: string, event_name: string, status: string, attempts: int, occurred_at: string, last_error: string|null, failed_at: string|null}>
     */
    public function messages(): array
    {
        $rows = [];

        foreach (self::CONTEXTS as $key => $context) {
            $records = DB::connection($context['connection'])
                ->table($context['table'])
                ->orderByDesc('occurred_at')
                ->limit(self::PER_CONTEXT)
                ->get(['event_id', 'event_name', 'status', 'attempts', 'occurred_at', 'last_error', 'failed_at']);

            foreach ($records as $record) {
                $rows[] = [
                    'context' => $key,
                    'label' => $context['label'],
                    'event_id' => (string) $record->event_id,
                    'event_name' => (string) $record->event_name,
                    'status' => (string) $record->status,
                    'attempts' => (int) $record->attempts,
                    'occurred_at' => (string) $record->occurred_at,
                    'last_error' => $record->last_error === null ? null : (string) $record->last_error,
                    'failed_at' => $record->failed_at === null ? null : (string) $record->failed_at,
                ];
            }
        }

        usort($rows, static fn (array $a, array $b): int => [$b['occurred_at'], $b['event_id']] <=> [$a['occurred_at'], $a['event_id']]);

        return array_slice($rows, 0, self::PER_CONTEXT);
    }

    /**
     * Each context with its open, failed and dispatched count, so "is anything stuck" is
     * one look instead of five.
     *
     * @return array<string, array{label: string, open: int, failed: int, dispatched: int}>
     */
    public function contexts(): array
    {
        $counts = [];

        foreach (self::CONTEXTS as $key => $context) {
            $query = DB::connection($context['connection'])->table($context['table']);

            $counts[$key] = [
                'label' => $context['label'],
                'open' => (clone $query)->where('status', 'pending')->count(),
                'failed' => (clone $query)->where('status', 'failed')->count(),
                'dispatched' => (clone $query)->where('status', 'dispatched')->count(),
            ];
        }

        return $counts;
    }

    /**
     * One row, in its own context, back to pending. Nothing else moves.
     */
    public function retry(string $context, string $eventId): void
    {
        DomainRefusal::guard(function () use ($context, $eventId): void {
            if (! app(OutboxRetry::class)->reopen($context, Id::fromString($eventId))) {
                Notification::make()
                    ->title(__('outbox.retry_impossible'))
                    ->danger()
                    ->send();

                return;
            }

            Notification::make()
                ->title(__('outbox.retry_queued'))
                ->success()
                ->send();
        });
    }
}
