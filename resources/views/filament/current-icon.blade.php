{{--
    The favicon this instance serves now, at the three sizes a person really meets it.

    Drawn at pixel size on purpose: a 32-pixel tab icon shown at 32 pixels is the only
    honest preview of a 32-pixel tab icon, and an admin who uploads a photo sees the
    smudge before saving rather than after. The sentence under it names which of the
    three states is in force, because "the logo is being used" is not something a picture
    can say.

    @var list<array{label: string, size: int, href: string}> $previews
    @var string $state
--}}
@php
    $sentence = match ($state) {
        'own' => __('panel.brand.favicon_state_own'),
        'logo' => __('panel.brand.favicon_state_logo'),
        default => __('panel.brand.favicon_state_default'),
    };
@endphp

<div style="display: flex; flex-wrap: wrap; gap: 1.5rem; align-items: flex-end;">
    @foreach ($previews as $preview)
        <figure style="margin: 0; display: flex; flex-direction: column; align-items: center; gap: .35rem;">
            <img
                src="{{ $preview['href'] }}"
                alt=""
                width="{{ $preview['size'] }}"
                height="{{ $preview['size'] }}"
                style="width: {{ $preview['size'] }}px; height: {{ $preview['size'] }}px; display: block;"
            >
            <figcaption style="font-size: .75rem; line-height: 1.3; text-align: center; opacity: .8;">
                {{ __('panel.brand.favicon_preview_'.$preview['label']) }}<br>
                {{ $preview['size'] }} × {{ $preview['size'] }}
            </figcaption>
        </figure>
    @endforeach
</div>

<p style="margin: .75rem 0 0; font-size: .85rem; opacity: .8;">{{ $sentence }}</p>
