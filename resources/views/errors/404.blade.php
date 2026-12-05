{{--
    The page an old link, a typo or a moved course ends on.

    Handed to Laravel by the framework's own convention (resources/views/errors/404), so an
    unmatched address is answered here rather than by a bare error page. The palette and the
    mark come from the instance, the way back comes from the shell.

    Not indexed: an error page in an index is a result nobody can use.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if (($visitorMode ?? null) !== null) data-theme="{{ $visitorMode }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('catalog.landing.page_missing.title') }} &middot; {{ $theme->brand }}</title>
    <x-theme-tokens :tokens="$theme" :media="true" :follow-os="$followOs ?? null" />
    <x-shell.icons :links="$faviconLinks" />
    <x-shell.styles :tokens="$theme" />
</head>
<body class="vp">
    <a class="skip" href="#main">{{ __('trainee.shell.skip') }}</a>

    <x-shell.header :brand="$theme->brand" :logo-url="$logoUrl" :mode="$visitorMode ?? null" />

    <x-shell.error-page
        :status="404"
        :title="__('catalog.landing.page_missing.title')"
        :explain="__('catalog.landing.page_missing.explain')"
    />
</body>
</html>
