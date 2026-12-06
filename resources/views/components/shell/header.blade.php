{{--
    The top bar of the shell: the brand, the way around (a slot) and the preferences.

    Shared by the learner pages and the panel's preview, so the preview shows the same
    bar the visitor sees - including an uploaded logo at the height token the instance
    set, and the instance's name in the brand's own type (`x-shell.brand`, which the
    panel's top bar draws too).
--}}
@props(['brand', 'logoUrl' => null, 'interactive' => true, 'mode' => null])

<header>
    <div class="bar">
        <div class="vp-brand-block">
            @if ($logoUrl !== null)
                <img class="logo" src="{{ $logoUrl }}" alt="{{ $brand }}">
            @endif
            <x-shell.brand :name="$brand" />
        </div>

        {{-- A page with nothing to navigate to (the front door) gets no empty landmark. --}}
        @if (trim((string) $slot) !== '')
            <nav>{{ $slot }}</nav>
        @endif

        <x-shell.preferences :interactive="$interactive" :mode="$mode" />
    </div>
</header>
