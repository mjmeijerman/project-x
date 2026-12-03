{{--
    The landing block: what a visitor without an account reads.

    One component, used by the real landing page and by the appearance preview. The
    two rows of context names are the shipped explanation of the platform, so they
    travel with the block instead of being re-typed in a preview that would then lie
    about what the page says.
--}}
@props(['brand', 'logoUrl' => null, 'interactive' => true, 'mode' => null])

<main class="narrow">
    @if ($logoUrl !== null)
        <img class="logo" src="{{ $logoUrl }}" alt="{{ $brand }}">
    @endif

    <p class="brand">{{ $brand }}</p>
    <h1>{{ config('app.name') }}</h1>
    <p class="lede">{{ __('app.tagline') }}</p>
    <p class="lede">{{ __('app.intro') }}</p>

    <dl>
        <dt>{{ __('catalog.title') }}</dt>
        <dd>{{ __('catalog.published') }}</dd>
        <dt>{{ __('enrollment.title') }}</dt>
        <dd>{{ __('enrollment.completed.title') }}</dd>
    </dl>

    <div class="actions">
        <x-shell.preferences :interactive="$interactive" :mode="$mode" />
    </div>

    <footer class="shell-footer">
        <a href="/up">/up</a> &middot; {{ __('app.health') }} &middot;
        <a href="/admin">{{ __('app.admin') }}</a>
    </footer>
</main>
