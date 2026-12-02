<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $certificate->number }} &middot; {{ config('app.name') }}</title>
    <x-theme-tokens :tokens="$theme" />
    {{-- Self-contained for the same reason as the landing page: a certificate has to
         open on a deployment whose assets were never built. --}}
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
        main { width: 100%; max-width: 44rem; margin: 0 auto; padding: 2rem 1.5rem; }
        .brand { color: var(--credentia-primary); font-size: .8rem; font-weight: 600; letter-spacing: .15em; text-transform: uppercase; }
        .logo { display: block; max-height: 3rem; margin-bottom: 1rem; }
        .label { margin: 1.5rem 0 .25rem; font-size: .8rem; letter-spacing: .1em; text-transform: uppercase; color: var(--credentia-accent); }
        h1 { margin: 0; font-size: 2.25rem; letter-spacing: -.02em; }
        h2 { margin: 0; font-size: 1.4rem; font-weight: 600; }
        .number { margin: 1.5rem 0 0; font-family: ui-monospace, "SFMono-Regular", monospace; font-size: 1.1rem; letter-spacing: .08em; }
        .notice {
            margin: 2rem 0 0;
            padding: 1rem 1.25rem;
            border-left: 4px solid var(--credentia-danger);
            background: rgba(220, 38, 38, .12);
            border-radius: var(--credentia-radius);
        }
        .notice strong { display: block; margin-bottom: .35rem; color: var(--credentia-danger); letter-spacing: .1em; text-transform: uppercase; font-size: .8rem; }
        footer { margin-top: 2.5rem; font-size: .9rem; color: #64748b; }
    </style>
</head>
<body>
    <main>
        @if ($logoUrl !== null)
            <img class="logo" src="{{ $logoUrl }}" alt="{{ $theme->brand }}">
        @endif
        <p class="brand">{{ $theme->brand }} &middot; {{ __('certification.title') }}</p>

        <p class="label">{{ __('certification.holder') }}</p>
        <h1>{{ $certificate->learnerName }}</h1>

        @if ($certificate->courseTitle !== null)
            <p class="label">{{ __('certification.course') }}</p>
            <h2>{{ $certificate->courseTitle }}</h2>
        @endif

        <p class="label">{{ __('certification.issued') }}</p>
        <p>{{ \Illuminate\Support\Carbon::parse($certificate->issuedAt)->locale(app()->getLocale())->translatedFormat('j F Y') }}</p>

        <p class="number">{{ $certificate->number }}</p>

        @if ($certificate->isRevoked())
            <div class="notice">
                <strong>{{ __('certification.revoked') }}</strong>
                <p>{{ __('certification.revoked_on', ['date' => \Illuminate\Support\Carbon::parse($certificate->revokedAt)->locale(app()->getLocale())->translatedFormat('j F Y')]) }}</p>
                @if ($certificate->revokeReason !== null)
                    <p>{{ __('certification.reason') }}: {{ $certificate->revokeReason }}</p>
                @endif
            </div>
        @endif

        <footer>{{ __('certification.check', ['number' => $certificate->number]) }}</footer>
    </main>
</body>
</html>
