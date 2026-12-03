{{--
    The shell every trainee page shares: the brand, the two preferences and - once
    signed in - the way around.

    No javascript, and every choice is a form: the language and the light/dark mode are
    cookies the server reads, so the first paint is already the right one. The CSS uses
    the tokens of the instance (PR 11) and nothing else, and it is inline for the same
    reason the landing page is: the shell has to render on a deployment whose assets
    were never built.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if ($visitorMode !== null) data-theme="{{ $visitorMode }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') &middot; {{ $theme->brand }}</title>
    <x-theme-tokens :tokens="$theme" :media="true" />
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background: var(--vakproef-bg);
            color: var(--vakproef-text);
            font-family: var(--vakproef-font-stack);
            -webkit-font-smoothing: antialiased;
        }
        a { color: var(--vakproef-primary); }
        header {
            border-bottom: 1px solid var(--vakproef-border);
            background: var(--vakproef-surface);
        }
        .bar {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            align-items: center;
            justify-content: space-between;
            max-width: 56rem;
            margin: 0 auto;
            padding: .9rem 1.5rem;
        }
        .brand { margin: 0; font-size: .95rem; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; }
        .brand span { border-left: 3px solid var(--vakproef-accent); padding-left: .5rem; }
        nav { display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; font-size: .9rem; }
        nav a[aria-current='page'] { font-weight: 600; text-decoration: none; }
        .prefs { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; }
        .prefs form { display: inline; }
        .prefs button, .prefs a, .linkish {
            border: 1px solid var(--vakproef-border);
            background: transparent;
            color: var(--vakproef-text);
            border-radius: calc(var(--vakproef-radius) / 2);
            padding: .2rem .5rem;
            font: inherit;
            font-size: .8rem;
            cursor: pointer;
            text-decoration: none;
        }
        .prefs button[aria-pressed='true'] { border-color: var(--vakproef-primary); color: var(--vakproef-primary); }
        main { max-width: 56rem; margin: 0 auto; padding: 2.5rem 1.5rem 4rem; }
        h1 { margin: 0 0 .35rem; font-size: 2rem; letter-spacing: -.02em; }
        .lede { margin: 0 0 2rem; color: var(--vakproef-muted); }
        .card {
            border: 1px solid var(--vakproef-border);
            background: var(--vakproef-surface);
            border-radius: var(--vakproef-radius);
            padding: 1.25rem 1.5rem;
            margin-bottom: 1rem;
        }
        .card h2 { margin: 0 0 .25rem; font-size: 1.15rem; }
        .meta { margin: 0; color: var(--vakproef-muted); font-size: .9rem; }
        .progress { height: .4rem; border-radius: 999px; background: var(--vakproef-border); margin: .8rem 0; overflow: hidden; }
        .progress span { display: block; height: 100%; background: var(--vakproef-primary); }
        .empty { padding: 2rem 1.5rem; border: 1px dashed var(--vakproef-border); border-radius: var(--vakproef-radius); color: var(--vakproef-muted); }
        ol.lessons { list-style: none; margin: 0; padding: 0; }
        ol.lessons li {
            display: flex;
            flex-wrap: wrap;
            gap: 1rem;
            align-items: center;
            justify-content: space-between;
            padding: 1rem 0;
            border-top: 1px solid var(--vakproef-border);
        }
        ol.lessons li:first-child { border-top: 0; }
        .lesson-title { font-weight: 600; }
        .done { color: var(--vakproef-success); font-size: .85rem; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; }
        button.primary, input[type='submit'] {
            border: 1px solid var(--vakproef-primary);
            background: var(--vakproef-primary);
            color: var(--vakproef-on-primary);
            border-radius: calc(var(--vakproef-radius) / 2);
            padding: .5rem 1rem;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
        }
        label { display: block; margin-bottom: .35rem; font-size: .85rem; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; color: var(--vakproef-muted); }
        input[type='email'], input[type='password'], input[type='text'] {
            width: 100%;
            padding: .6rem .75rem;
            border: 1px solid var(--vakproef-border);
            border-radius: calc(var(--vakproef-radius) / 2);
            background: var(--vakproef-bg);
            color: var(--vakproef-text);
            font: inherit;
        }
        .field { margin-bottom: 1.1rem; }
        .note { margin: 1.5rem 0 0; font-size: .9rem; color: var(--vakproef-muted); }
        .alert {
            margin: 0 0 1.5rem;
            padding: .85rem 1.1rem;
            border-left: 4px solid var(--vakproef-success);
            background: var(--vakproef-surface);
            border-radius: var(--vakproef-radius);
        }
        .alert.error { border-left-color: var(--vakproef-danger); color: var(--vakproef-danger); }
        .danger { border-left-color: var(--vakproef-danger); }
    </style>
</head>
<body>
    <header>
        <div class="bar">
            <p class="brand"><span>{{ $theme->brand }}</span></p>

            <nav>
                @auth('trainee')
                    <a href="{{ route('learner.courses.index') }}"@if (request()->routeIs('learner.courses.*')) aria-current="page"@endif>{{ __('trainee.shell.courses') }}</a>
                    <a href="{{ route('learner.certificates.index') }}"@if (request()->routeIs('learner.certificates.*')) aria-current="page"@endif>{{ __('trainee.shell.certificates') }}</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="linkish">{{ __('trainee.login.logout') }}</button>
                    </form>
                @endauth
            </nav>

            <div class="prefs">
                <form method="POST" action="{{ route('preferences.locale') }}">
                    @csrf
                    <button type="submit" name="locale" value="nl" aria-pressed="{{ app()->getLocale() === 'nl' ? 'true' : 'false' }}">NL</button>
                    <button type="submit" name="locale" value="en" aria-pressed="{{ app()->getLocale() === 'en' ? 'true' : 'false' }}">EN</button>
                </form>
                <form method="POST" action="{{ route('preferences.theme') }}">
                    @csrf
                    <button type="submit" name="mode" value="light" aria-pressed="{{ ($visitorMode ?? '') === 'light' ? 'true' : 'false' }}">{{ __('trainee.shell.light') }}</button>
                    <button type="submit" name="mode" value="dark" aria-pressed="{{ ($visitorMode ?? '') === 'dark' ? 'true' : 'false' }}">{{ __('trainee.shell.dark') }}</button>
                </form>
            </div>
        </div>
    </header>

    <main>
        @if (session('status'))
            <p class="alert">{{ session('status') }}</p>
        @endif

        @yield('content')
    </main>
</body>
</html>
