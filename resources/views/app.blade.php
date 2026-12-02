<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    <x-theme-tokens :tokens="$theme" />
    {{-- Deliberately self-contained: the landing page must render on a fresh
         checkout, before "make assets" has produced a Vite manifest. --}}
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            background: var(--credentia-secondary);
            color: #e2e8f0;
            font-family: var(--credentia-font-stack);
            -webkit-font-smoothing: antialiased;
        }
        main { width: 100%; max-width: 40rem; margin: 0 auto; padding: 2rem 1.5rem; }
        .brand { color: var(--credentia-primary); font-size: .8rem; font-weight: 600; letter-spacing: .15em; text-transform: uppercase; }
        .logo { display: block; max-height: 3rem; margin-bottom: 1rem; }
        h1 { margin: .75rem 0 0; font-size: 2.5rem; letter-spacing: -.02em; }
        p.lead { margin: 1rem 0 0; font-size: 1.1rem; line-height: 1.6; color: #cbd5e1; }
        dl { margin: 2rem 0 0; display: grid; grid-template-columns: auto 1fr; gap: .35rem 1rem; font-size: .95rem; color: #cbd5e1; }
        dt { color: var(--credentia-accent); }
        footer { margin-top: 2.5rem; font-size: .9rem; color: #64748b; }
        a { color: inherit; text-decoration-color: var(--credentia-primary); text-underline-offset: 4px; }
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
        <footer>
            <a href="/up">/up</a> &middot; {{ __('app.health') }} &middot;
            <a href="/admin">{{ __('app.admin') }}</a>
        </footer>
    </main>
</body>
</html>
