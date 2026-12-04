{{--
    The page an employer opens: no login, no javascript, and the same html a print of
    the page produces.

    The block itself is the shell's certificate component, shared with the panel's
    appearance preview, so the palette an admin approves is the palette this page
    prints with - light, because paper is light.

    Nothing indexed and nothing followed: a person's name and the reference that reaches
    it are not for a search engine, and a page a crawler walks is an enumeration that a
    rate limiter never sees.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if ($visitorMode !== null) data-theme="{{ $visitorMode }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- A page with a person's name on it, reachable by whoever holds the reference: never
         in an index. The controller sends the same rule as an X-Robots-Tag header, and the
         page has no link for a crawler to follow - an anchor added here brings its own
         rel="nofollow", which the functional test asserts. --}}
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $certificate->number }} &middot; {{ config('app.name') }}</title>
    <x-theme-tokens :tokens="$theme" :media="true" :follow-os="$followOs" />
    <x-shell.icons :links="$faviconLinks" />
    <x-shell.styles :tokens="$theme" />
</head>
<body class="vp centred">
    <x-shell.certificate
        :brand="$theme->brand"
        :logo-url="$logoUrl"
        :learner="$certificate->learnerName"
        :course="$certificate->courseTitle"
        :number="$certificate->number"
        :issued="\Illuminate\Support\Carbon::parse($certificate->issuedAt)->locale(app()->getLocale())->translatedFormat('j F Y')"
        :revoked="$certificate->isRevoked()"
        :revoked-on="$certificate->revokedAt === null ? null : \Illuminate\Support\Carbon::parse($certificate->revokedAt)->locale(app()->getLocale())->translatedFormat('j F Y')"
        :reason="$certificate->revokeReason"
    />
</body>
</html>
