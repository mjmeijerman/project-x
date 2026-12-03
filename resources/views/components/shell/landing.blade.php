{{--
    The front door: five blocks in the order a stranger needs them.

    One component, used by the real page and by the appearance preview, so what an admin
    approves is what a visitor gets. The doors are links nobody has to hover over to find:
    a keyboard reaches them in order, and the focus ring is the shell's own.

    The preview passes interactive="false": the blocks are the same, but a link that
    would navigate away from an editor is a link that loses the admin's draft.
--}}
@props(['brand', 'logoUrl' => null, 'interactive' => true, 'mode' => null, 'courses' => []])

<main class="narrow" id="main">
    {{-- 1. What this is. --}}
    @if ($logoUrl !== null)
        <img class="logo" src="{{ $logoUrl }}" alt="{{ $brand }}">
    @endif

    <p class="brand">{{ $brand }}</p>
    <h1>{{ config('app.name') }}</h1>
    <p class="lede">{{ __('app.tagline') }}</p>
    <p class="lede">{{ __('app.intro') }}</p>

    {{-- 2. The two doors. --}}
    <div class="actions">
        @if ($interactive)
            <x-shell.button :href="route('learner.courses.index')">{{ __('app.door_courses') }}</x-shell.button>
            <x-shell.button :href="route('login')" variant="secondary">{{ __('app.door_login') }}</x-shell.button>
        @else
            <x-shell.button>{{ __('app.door_courses') }}</x-shell.button>
            <x-shell.button variant="secondary">{{ __('app.door_login') }}</x-shell.button>
        @endif
    </div>

    {{-- 3. What this instance offers: the published courses, and nothing in draft. --}}
    <section class="landing-block">
        <h2>{{ __('app.courses_title') }}</h2>

        @if ($courses === [])
            <p class="note">{{ __('app.courses_empty') }}</p>
        @else
            <ul class="course-list">
                @foreach ($courses as $course)
                    <li>
                        @if ($interactive)
                            <a href="{{ route('learner.courses.show', ['course' => $course->id->toString()]) }}">{{ $course->title }}</a>
                        @else
                            {{ $course->title }}
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- 4. How it works, in three steps: the invitation is the only way in. --}}
    <section class="landing-block">
        <h2>{{ __('app.steps_title') }}</h2>
        <ol class="steps">
            <li>{{ __('app.steps.invitation') }}</li>
            <li>{{ __('app.steps.learn') }}</li>
            <li>{{ __('app.steps.certificate') }}</li>
        </ol>
    </section>

    {{-- 5. The footer: who this is, the language switch, and the way in for staff. --}}
    <footer class="shell-footer">
        <span>{{ $brand }}</span> &middot;
        @if ($interactive)
            <a href="/admin">{{ __('app.staff') }}</a> &middot;
        @else
            {{ __('app.staff') }} &middot;
        @endif
        <a href="/up">{{ __('app.health') }}</a>
        <x-shell.preferences :interactive="$interactive" :mode="$mode" />
    </footer>
</main>
