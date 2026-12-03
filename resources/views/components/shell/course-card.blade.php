{{--
    One course in the learner's list: its title, how far they are, and the way in.

    Shared with the appearance preview, which is why the progress bar is a component and
    not four lines of markup repeated on the page. `label` carries the sentence ("7 of 20
    lessons, a quiz after each lesson"), so a card says what the course is like rather
    than only how much of it is left.
--}}
@props([
    'title',
    'done' => 0,
    'total' => 0,
    'href' => null,
    'open' => null,
    'label' => null,
    'action' => null,
    'variant' => 'secondary',
    'current' => false,
])

<section class="card{{ $current ? ' current' : '' }}">
    <div class="card-head">
        <h2>
            @if ($href !== null)
                <a href="{{ $href }}">{{ $title }}</a>
            @else
                {{ $title }}
            @endif
        </h2>

        @if ($current)
            <span class="done">{{ __('trainee.courses.current') }}</span>
        @endif
    </div>

    <x-shell.progress :done="$done" :total="$total" :label="$label" />

    @if ($href !== null)
        <div class="card-actions">
            <x-shell.button :href="$href" :variant="$variant">{{ $action ?? $open ?? __('trainee.courses.open') }}</x-shell.button>
        </div>
    @endif
</section>
