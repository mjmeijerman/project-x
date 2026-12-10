{{--
    The account shell: a page for somebody who is not signed in yet.

    No navigation, because there is nowhere to navigate to: a set-password link and a
    forgotten-password form are both reached from a mail. The theme, the logo and the
    stylesheet are the shell's own, so these pages look like the rest of the instance,
    and the top bar carries the two preferences for the same reason it does everywhere
    else: a stranger who reads English meets a Dutch set-password form here, and a page
    that cannot be switched is a page they leave. The bar renders no nav: the slot is
    empty, so the landmark is not there either.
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
<body class="vp plain">
    <a class="skip" href="#main">{{ __('trainee.shell.skip') }}</a>

    <x-shell.header :brand="$theme->brand" :logo-url="$logoUrl" :mode="$visitorMode" />

    <main id="main" tabindex="-1" class="narrow">

        @if (session('status'))
            <x-shell.alert>{{ session('status') }}</x-shell.alert>
        @endif

        @if ($errors->any())
            <x-shell.alert kind="error">{{ $errors->first() }}</x-shell.alert>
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
