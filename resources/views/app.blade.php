<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if ($visitorMode !== null) data-theme="{{ $visitorMode }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    <x-theme-tokens :tokens="$theme" :media="true" />
    {{-- Deliberately self-contained: the landing page must render on a fresh
         checkout, before "make assets" has produced a Vite manifest. Every colour is
         a token from the palette, which is why this page is legible in dark mode
         without a stylesheet. --}}
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            background: var(--credentia-bg);
            color: var(--credentia-text);
            font-family: var(--credentia-font-stack);
            -webkit-font-smoothing: antialiased;
        }
        main { width: 100%; max-width: 40rem; margin: 0 auto; padding: 2rem 1.5rem; }
        /* The accent is decoration, never text: at the shipped value it is 2.05:1 on this
           background, so words use the muted token and the accent is a bar. */
        .brand { color: var(--credentia-primary); border-left: 3px solid var(--credentia-accent); padding-left: .6rem; font-size: .8rem; font-weight: 600; letter-spacing: .15em; text-transform: uppercase; }
        .logo { display: block; max-height: 3rem; margin-bottom: 1rem; }
        h1 { margin: .75rem 0 0; font-size: 2.5rem; letter-spacing: -.02em; }
        p.lead { margin: 1rem 0 0; font-size: 1.1rem; line-height: 1.6; color: var(--credentia-muted); }
        dl { margin: 2rem 0 0; display: grid; grid-template-columns: auto 1fr; gap: .35rem 1rem; font-size: .95rem; color: var(--credentia-muted); }
        dt { color: var(--credentia-muted); }
        footer { margin-top: 2.5rem; font-size: .9rem; color: var(--credentia-muted); }
        a { color: inherit; text-decoration-color: var(--credentia-primary); text-underline-offset: 4px; }
        .preferences { margin-top: 2rem; display: flex; gap: 1.5rem; flex-wrap: wrap; align-items: center; font-size: .9rem; }
        .preferences form { display: inline; }
        .preferences span { color: var(--credentia-muted); }
        .preferences button {
            background: none;
            border: 1px solid var(--credentia-border);
            border-radius: var(--credentia-radius);
            color: var(--credentia-text);
            cursor: pointer;
            font: inherit;
            padding: .15rem .5rem;
        }
        .preferences button[aria-current='true'] { border-color: var(--credentia-primary); color: var(--credentia-primary); font-weight: 600; }
    </style>
</head>
<body>
    <main>
        @if ($logoUrl !== null)
            <img class="logo" src="{{ $logoUrl }}" alt="{{ $theme->brand }}">
        @endif
        <p class="brand">{{ $theme->brand }}</p>
        <h1>{{ config('app.name') }}</h1>
        <p class="lead">{{ __('app.tagline') }}</p>
        <p class="lead">{{ __('app.intro') }}</p>
        <dl>
            <dt>{{ __('catalog.title') }}</dt>
            <dd>{{ __('catalog.published') }}</dd>
            <dt>{{ __('enrollment.title') }}</dt>
            <dd>{{ __('enrollment.completed.title') }}</dd>
        </dl>

        {{-- Two preferences, no javascript: each button posts the value and the
             server writes the cookie the next page is rendered from. --}}
        <div class="preferences">
            <span>{{ __('app.language') }}</span>
            @foreach (\Credentia\Shared\Domain\Translation\Locale::SHIPPED as $locale)
                <form method="POST" action="{{ route('preferences.locale') }}">
                    @csrf
                    <input type="hidden" name="locale" value="{{ $locale }}">
                    <button type="submit" aria-current="{{ app()->getLocale() === $locale ? 'true' : 'false' }}">{{ $locale }}</button>
                </form>
            @endforeach
            <span>{{ __('app.appearance') }}</span>
            @foreach (\Credentia\Shared\Domain\Theme\Palette::MODES as $mode)
                <form method="POST" action="{{ route('preferences.theme') }}">
                    @csrf
                    <input type="hidden" name="mode" value="{{ $mode }}">
                    <button type="submit" aria-current="{{ $visitorMode === $mode ? 'true' : 'false' }}">{{ __('app.'.$mode) }}</button>
                </form>
            @endforeach
        </div>

        <footer>
            <a href="/up">/up</a> &middot; {{ __('app.health') }} &middot;
            <a href="/admin">{{ __('app.admin') }}</a>
        </footer>
    </main>
</body>
</html>
