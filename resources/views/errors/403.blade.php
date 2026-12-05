{{--
    The page a signed-in account opens without the right to be there.

    Same shell, same way back as the 404, and one sentence that says what to do instead -
    "log in with your administrator account" - because a 403 that only says "forbidden" is
    a dead end for the person who came from a bookmark.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if (($visitorMode ?? null) !== null) data-theme="{{ $visitorMode }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('catalog.landing.page_forbidden.title') }} &middot; {{ $theme->brand }}</title>
    <x-theme-tokens :tokens="$theme" :media="true" :follow-os="$followOs ?? null" />
    <x-shell.icons :links="$faviconLinks" />
    <x-shell.styles :tokens="$theme" />
</head>
<body class="vp">
    <a class="skip" href="#main">{{ __('trainee.shell.skip') }}</a>

    <x-shell.header :brand="$theme->brand" :logo-url="$logoUrl" :mode="$visitorMode ?? null" />

    <x-shell.error-page
        :status="403"
        :title="__('catalog.landing.page_forbidden.title')"
        :explain="__('catalog.landing.page_forbidden.explain')"
    />
</body>
</html>
