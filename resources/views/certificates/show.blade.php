{{--
    The page an employer opens: no login, no javascript, and the same html a print of
    the page produces.

    The block itself is the shell's certificate component, shared with the panel's
    appearance preview, so the palette an admin approves is the palette this page
    prints with - light, because paper is light.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if ($visitorMode !== null) data-theme="{{ $visitorMode }}"@endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $certificate->number }} &middot; {{ config('app.name') }}</title>
    <x-theme-tokens :tokens="$theme" :media="true" :follow-os="$followOs" />
    <x-shell.icons :logo-url="$logoUrl" :icons="$logoIcons" />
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
