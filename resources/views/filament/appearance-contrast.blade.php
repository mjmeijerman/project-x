{{--
    The contrast warnings of one mode.

    A warning, never a refusal: an instance may be wrong on purpose, and a panel that
    refuses to save would be a second bug. The pairs are the three the shell actually
    renders - text on background, muted text on background, borders on background -
    measured with the same Contrast value object the unit tests use against the
    shipped palettes, so the panel and the gate cannot disagree about what 4.5:1 means.
--}}
@php
    $mode = $mode ?? 'light';
    $warnings = array_values(array_filter(
        $warnings ?? [],
        static fn (array $warning): bool => ($warning['mode'] ?? null) === $mode,
    ));
@endphp

<div style="margin-top: 1rem; font-size: .85rem;">
    @if ($warnings === [])
        <p style="color: var(--vakproef-success); margin: 0;">{{ __('panel.contrast.ok') }}</p>
    @else
        <p style="font-weight: 600; margin: 0 0 .35rem;">{{ __('panel.contrast.warning_title') }}</p>
        <ul style="margin: 0 0 .35rem; padding-left: 1.1rem;">
            @foreach ($warnings as $warning)
                <li>
                    {{ __('panel.contrast.warning', [
                        'pair' => ucfirst($warning['pair']),
                        'ratio' => number_format($warning['ratio'], 2, ',', '.'),
                        'minimum' => number_format($warning['minimum'], 1, ',', '.'),
                    ]) }}
                </li>
            @endforeach
        </ul>
        <p style="margin: 0; opacity: .8;">{{ __('panel.contrast.allowed') }}</p>
    @endif
</div>
