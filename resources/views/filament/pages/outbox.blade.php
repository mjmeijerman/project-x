{{--
    Every context's outbox on one page.

    Deliberately plain markup: five queries on five connections, merged in the page
    class, and no Filament table behind it (a table wants one query on one connection,
    and the five contexts do not share one - ADR-0004). Section and badge components
    keep it inside the panel's look without inventing a styling system of its own.
--}}
<x-filament-panels::page>
    <x-filament::section heading="Per context">
        <div class="fi-outbox-contexts">
            @foreach ($this->contexts() as $key => $context)
                <p>
                    <strong>{{ $context['label'] }}</strong>
                    — {{ $context['pending'] }} open
                    @if ($context['failed'] > 0)
                        · {{ $context['failed'] }} met een fout
                    @endif
                </p>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section heading="Nieuwste berichten" description="De laatste honderd over alle contexten, nieuwste eerst.">
        <table class="fi-outbox-table">
            <thead>
                <tr>
                    <th scope="col">Context</th>
                    <th scope="col">Event</th>
                    <th scope="col">Status</th>
                    <th scope="col">Pogingen</th>
                    <th scope="col">Wanneer</th>
                    <th scope="col">Fout</th>
                    <th scope="col"><span class="sr-only">Opnieuw</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->messages() as $message)
                    <tr wire:key="outbox-{{ $message['context'] }}-{{ $message['event_id'] }}">
                        <td>{{ $message['label'] }}</td>
                        <td>{{ $message['event_name'] }}</td>
                        <td>
                            <x-filament::badge :color="$message['status'] === 'pending' ? 'warning' : 'success'">
                                {{ $message['status'] }}
                            </x-filament::badge>
                        </td>
                        <td>{{ $message['attempts'] }}</td>
                        <td>{{ $message['occurred_at'] }}</td>
                        <td>{{ $message['last_error'] ?? '—' }}</td>
                        <td>
                            {{-- Retrying is Enrollment's command today: the other contexts
                                 publish through their own relay, and a button here that
                                 pretended otherwise would be a second write path. --}}
                            @if ($message['context'] === 'enrollment' && $message['status'] === 'pending')
                                <x-filament::button size="xs" color="gray" wire:click="retry('{{ $message['event_id'] }}')">
                                    Opnieuw
                                </x-filament::button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">Geen berichten: elke context heeft zijn outbox leeg.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </x-filament::section>
</x-filament-panels::page>
