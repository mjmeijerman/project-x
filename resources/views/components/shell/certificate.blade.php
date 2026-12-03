{{--
    One certificate, as its holder sees it and as the public check page shows it.

    Shared with the appearance preview: a certificate is the page a customer prints and
    forwards, so it is the block an admin most wants to see before saving a palette.
--}}
@props([
    'brand',
    'logoUrl' => null,
    'learner',
    'course' => null,
    'number',
    'issued' => null,
    'revoked' => false,
    'revokedOn' => null,
    'reason' => null,
])

<main class="narrow">
    @if ($logoUrl !== null)
        <img class="logo" src="{{ $logoUrl }}" alt="{{ $brand }}">
    @endif

    <p class="brand">{{ $brand }} &middot; {{ __('certification.title') }}</p>

    <p class="label">{{ __('certification.holder') }}</p>
    <h1>{{ $learner }}</h1>

    @if ($course !== null)
        <p class="label">{{ __('certification.course') }}</p>
        <h2>{{ $course }}</h2>
    @endif

    @if ($issued !== null)
        <p class="label">{{ __('certification.issued') }}</p>
        <p>{{ $issued }}</p>
    @endif

    <p class="number">{{ $number }}</p>

    @if ($revoked)
        <div class="notice">
            <strong>{{ __('certification.revoked') }}</strong>
            @if ($revokedOn !== null)
                <p>{{ __('certification.revoked_on', ['date' => $revokedOn]) }}</p>
            @endif
            @if ($reason !== null)
                <p>{{ __('certification.reason') }}: {{ $reason }}</p>
            @endif
        </div>
    @endif

    <footer class="shell-footer">{{ __('certification.check', ['number' => $number]) }}</footer>
</main>
