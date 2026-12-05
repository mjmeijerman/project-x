{{--
    The front door: the page a stranger reads before they have an account.

    Assembled from the shell the learner pages use - the same header, the same two
    preference switches in the same slot, the same stylesheet and the same tokens - so the
    palette an admin saves paints this page too, and the sample certificate on it is drawn
    from this instance's own brand rather than a screenshot of somebody else's.

    The furniture lives here rather than in a layout because this is the one page a search
    engine, a chat app and a print of the link read: a title, a description and the
    og:/twitter: pair, all from lang/ so an instance reads its own language.

    The stylesheet is inline for the same reason as before: the landing page has to render
    on a fresh checkout, before "make assets" produced a Vite manifest.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if ($visitorMode !== null) data-theme="{{ $visitorMode }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $theme->brand }} &middot; {{ __('catalog.landing.promise') }}</title>
    <meta name="description" content="{{ __('catalog.landing.lede') }}">
    <link rel="canonical" href="{{ route('home') }}">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $theme->brand }}">
    <meta property="og:title" content="{{ $theme->brand }} &middot; {{ __('catalog.landing.promise') }}">
    <meta property="og:description" content="{{ __('catalog.landing.lede') }}">
    <meta property="og:url" content="{{ route('home') }}">
    <meta property="og:locale" content="{{ app()->getLocale() === 'nl' ? 'nl_NL' : 'en_GB' }}">
    @if ($logoUrl !== null)
        {{-- The instance's own mark, at an absolute address: a chat app fetches this one
             itself, and a relative path is a picture it cannot find. --}}
        <meta property="og:image" content="{{ url($logoUrl) }}">
    @endif

    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="{{ $theme->brand }} &middot; {{ __('catalog.landing.promise') }}">
    <meta name="twitter:description" content="{{ __('catalog.landing.lede') }}">
    @if ($logoUrl !== null)
        <meta name="twitter:image" content="{{ url($logoUrl) }}">
    @endif

    <x-theme-tokens :tokens="$theme" :media="true" :follow-os="$followOs" />
    <x-shell.icons :links="$faviconLinks" />
    <x-shell.styles :tokens="$theme" />
</head>
<body class="vp">
    <a class="skip" href="#main">{{ __('trainee.shell.skip') }}</a>

    <x-shell.header :brand="$theme->brand" :logo-url="$logoUrl" :mode="$visitorMode" />

    <x-shell.landing :brand="$theme->brand" :courses="$courses" />
</body>
</html>
