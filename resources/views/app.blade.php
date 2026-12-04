{{--
    The landing page: what a visitor without an account reads.

    Assembled from the shell components, which is the point: the same header, the same
    landing block and the same stylesheet the panel's preview renders. Nothing here is
    a second copy of the design, so a preview that looks right is the page that ships.

    The stylesheet is inline for the same reason as before: the landing page has to
    render on a fresh checkout, before "make assets" produced a Vite manifest.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if ($visitorMode !== null) data-theme="{{ $visitorMode }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    <x-theme-tokens :tokens="$theme" :media="true" :follow-os="$followOs" />
    <x-shell.icons :links="$faviconLinks" />
    <x-shell.styles :tokens="$theme" />
</head>
<body class="vp centred">
    <x-shell.landing :brand="$theme->brand" :logo-url="$logoUrl" :mode="$visitorMode" :courses="$courses" />
</body>
</html>
