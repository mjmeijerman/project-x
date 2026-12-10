{{--
    The shell every trainee page shares: the brand, the two preferences and - once
    signed in - the way around.

    The markup and the styles are the shell components, not a copy of them: the panel's
    appearance preview renders the same header, the same cards and the same stylesheet,
    so what an admin approves is what a learner gets. Nothing here is javascript and
    every choice is a form: the language and the mode are cookies the server reads, so
    the first paint is already the right one.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if ($visitorMode !== null) data-theme="{{ $visitorMode }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') &middot; {{ $theme->brand }}</title>
    <x-theme-tokens :tokens="$theme" :media="true" :follow-os="$followOs" />
    <x-shell.icons :links="$faviconLinks" />
    <x-shell.styles :tokens="$theme" />
</head>
<body class="vp">
    <a class="skip" href="#main">{{ __('trainee.shell.skip') }}</a>

    <x-shell.header :brand="$theme->brand" :logo-url="$logoUrl" :mode="$visitorMode">
        @auth('trainee')
            {{-- Three universal meanings in three boxes, each named for a screen reader and
                 for a pointer: the words are in the tooltip, so signing out is one box
                 instead of a word that widens the bar on every page. --}}
            <a
                class="nav-icon"
                href="{{ route('learner.courses.index') }}"
                title="{{ __('trainee.shell.courses') }}"
                aria-label="{{ __('trainee.shell.courses') }}"
                @if (request()->routeIs('learner.courses.*') || request()->routeIs('learner.lessons.*') || request()->routeIs('learner.exam.*')) aria-current="page" @endif
            ><x-shell.icon name="list" /></a>
            <a
                class="nav-icon"
                href="{{ route('learner.certificates.index') }}"
                title="{{ __('trainee.shell.certificates') }}"
                aria-label="{{ __('trainee.shell.certificates') }}"
                @if (request()->routeIs('learner.certificates.*')) aria-current="page" @endif
            ><x-shell.icon name="certificate" /></a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button
                    type="submit"
                    class="nav-icon"
                    title="{{ __('trainee.login.logout') }}"
                    aria-label="{{ __('trainee.login.logout') }}"
                ><x-shell.icon name="logout" /></button>
            </form>
        @endauth
    </x-shell.header>

    {{-- While an admin borrows this session the page says so, on every screen, and the
         way out is one form: nothing here hides whose eyes you are looking through. --}}
    @if (session()->has('impersonator_id'))
        <div class="impersonation" role="status">
            <p>{{ __('trainee.shell.impersonating', ['name' => auth('trainee')->user()?->name ?? '']) }}</p>
            <form method="POST" action="{{ route('admin.impersonate.stop') }}">
                @csrf
                <button type="submit" class="linkish">{{ __('trainee.shell.back_to_admin') }}</button>
            </form>
        </div>
    @endif

    <main id="main" tabindex="-1">
        @if (session('status'))
            <x-shell.alert>{{ session('status') }}</x-shell.alert>
        @endif

        @yield('content')

        <footer class="shell-footer">
            {{ __('trainee.shell.footer', ['brand' => $theme->brand]) }}
            <x-shell.credit />
        </footer>
    </main>

    @stack('scripts')
</body>
</html>
