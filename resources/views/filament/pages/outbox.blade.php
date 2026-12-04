{{--
    Every context's outbox on one page.

    Deliberately plain markup: five queries on five connections, merged in the page
    class, and no Filament table behind it (a table wants one query on one connection,
    and the five contexts do not share one - ADR-0004). Section and badge components
    keep it inside the panel's look without inventing a styling system of its own.
--}}
<x-filament-panels::page>
    <x-filament::section :heading="__('outbox.section.contexts')" :description="__('outbox.section.contexts_help')">
        <div class="fi-outbox-contexts">
            @foreach ($this->contexts() as $key => $context)
                <p wire:key="outbox-context-{{ $key }}">
                    <strong>{{ $context['label'] }}</strong>
                    — {{ __('outbox.open', ['count' => $context['open']]) }}
                    · {{ __('outbox.failed', ['count' => $context['failed']]) }}
                    · {{ __('outbox.dispatched_count', ['count' => $context['dispatched']]) }}
                </p>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section :heading="__('outbox.section.messages')" :description="__('outbox.section.messages_help')">
        <table class="fi-outbox-table">
            <thead>
                <tr>
                    <th scope="col">{{ __('outbox.column.context') }}</th>
                    <th scope="col">{{ __('outbox.column.event') }}</th>
                    <th scope="col">{{ __('outbox.column.status') }}</th>
                    <th scope="col">{{ __('outbox.column.attempts') }}</th>
                    <th scope="col">{{ __('outbox.column.when') }}</th>
                    <th scope="col">{{ __('outbox.column.error') }}</th>
                    <th scope="col"><span class="sr-only">{{ __('outbox.retry') }}</span></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($this->messages() as $message)
                    <tr wire:key="outbox-{{ $message['context'] }}-{{ $message['event_id'] }}">
                        <td>{{ $message['label'] }}</td>
                        {{-- The name the event carries is a wire format. This is the sentence a
                             person reads; a name without one shows as its raw key, and a test
                             fails before that reaches a screen. --}}
                        <td>{{ __('outbox.event.'.$message['event_name']) }}</td>
                        <td>
                            <x-filament::badge :color="$message['status'] === 'pending' ? 'warning' : ($message['status'] === 'failed' ? 'danger' : 'success')">
                                {{ __('outbox.status.'.$message['status']) }}
                            </x-filament::badge>
                        </td>
                        <td>{{ $message['attempts'] }}</td>
                        <td>{{ $message['failed_at'] ?? $message['occurred_at'] }}</td>
                        {{-- The reason the listener gave, with the code in brackets: a person
                             reads the sentence, a developer greps the code. --}}
                        <td>{{ $message['last_error'] ?? '—' }}</td>
                        <td>
                            {{-- One action, one row, in that row's own context: the panel reads
                                 five tables and writes none of them, so the button asks the
                                 context's relay to re-open it. A dispatched row gets no button
                                 - there is nothing left to publish. --}}
                            @if ($message['status'] !== 'dispatched')
                                <x-filament::button
                                    size="xs"
                                    color="gray"
                                    wire:click="retry('{{ $message['context'] }}', '{{ $message['event_id'] }}')"
                                >
                                    {{ __('outbox.retry') }}
                                </x-filament::button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">{{ __('outbox.empty') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </x-filament::section>
</x-filament-panels::page>
