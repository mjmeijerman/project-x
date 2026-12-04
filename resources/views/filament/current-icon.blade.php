{{--
    The favicon's own control: one square, four real sizes.

    The defect this replaces: the favicon upload opened the logo's cropper, so an admin
    with a proper 1:1 mark was offered a 4:1 frame, the logo's help text and the logo's
    renditions - the one shape a square tab icon must not be. A favicon is not a crop of
    anything: it is one square, shown at the sizes a person really meets it.

    So this view renders no cropper and no drag. It shows the square in force (1:1 by
    aspect ratio, so the frame is square whatever file the instance serves) and the same
    icon at 16, 32, 96 and 180 pixels - the browser tab at 1x, the same tab on a 2x
    display, the bookmark tile and the phone's home screen. Each preview is the file the
    page really links, drawn at exactly that many CSS pixels, because "looks fine in a
    big square" says nothing about 16.

    The 16px preview reuses the 32px file: the server writes 32, 96 and 180
    (`FaviconRenditions::SIZES`), and the browser's own downscale to 16 is what a classic
    tab does with it. A 16px rendition nobody asked for is a file per instance for nothing.

    Every colour and both radii come from the panel's tokens, and the drawing is CSS
    only. The one button here hands the stored file to the square cropper next to this
    block (`favicon-cropper.blade.php`, which skips SVG by design); it posts nothing and
    races no Livewire render.

    @var list<array{label: string, size: int, href: string}> $previews
    @var string $state
    @var string|null $cropLabel
--}}
@php
    $bySize = collect($previews)->keyBy('size');
    $largest = $bySize->has(180) ? $bySize[180]['href'] : ($bySize->first()['href'] ?? '');
    $thirtyTwo = $bySize->has(32) ? $bySize[32]['href'] : $largest;

    $stateSentence = match ($state) {
        'own' => __('panel.brand.favicon_state_own'),
        'logo' => __('panel.brand.favicon_state_logo'),
        default => __('panel.brand.favicon_state_default'),
    };

    // Role first, pixels second: the same icon is a tab at 16 and 32, a tile at 96 and a
    // home-screen icon at 180, and the number under each is the size it is drawn at.
    $sizes = [
        16 => ['href' => $thirtyTwo, 'label' => __('panel.brand.favicon_preview_tab')],
        32 => ['href' => $thirtyTwo, 'label' => __('favicon.preview_tab_2x')],
        96 => ['href' => $bySize[96]['href'] ?? $largest, 'label' => __('panel.brand.favicon_preview_bookmark')],
        180 => ['href' => $largest, 'label' => __('panel.brand.favicon_preview_phone')],
    ];
@endphp

<div id="favicon-control" class="favicon-control">
    <figure class="favicon-frame">
        <img
            data-favicon-frame
            class="favicon-frame-image"
            src="{{ $largest }}"
            alt=""
            width="180"
            height="180"
        >
        <figcaption>{{ __('favicon.frame_caption') }}</figcaption>
    </figure>

    <div class="favicon-sizes">
        <p class="favicon-sizes-caption">{{ __('favicon.sizes_caption') }}</p>
        <ul class="favicon-size-list">
            @foreach ($sizes as $size => $preview)
                <li class="favicon-size">
                    <img
                        data-favicon-preview="{{ $size }}"
                        src="{{ $preview['href'] }}"
                        alt=""
                        width="{{ $size }}"
                        height="{{ $size }}"
                        style="width: {{ $size }}px; height: {{ $size }}px;"
                    >
                    <span class="favicon-size-label">{{ $preview['label'] }}</span>
                    <span class="favicon-size-pixels">{{ $size }} × {{ $size }}</span>
                </li>
            @endforeach
        </ul>
    </div>
</div>

<p class="favicon-state">{{ $stateSentence }}</p>

{{-- Re-shaping what is already stored: the same route the pages use, same origin, so the
     cropper's canvas is not tainted and nothing has to be found on disk again. --}}
<button
    type="button"
    class="favicon-crop-current"
    data-favicon-cropper-current="{{ $largest }}"
>{{ $cropLabel ?? '' }}</button>

<style>
    /* No literal colour, and no fixed radius: the square follows the mode and the shape
       token the rest of the panel follows. */
    #favicon-control { display: flex; flex-wrap: wrap; gap: 1.5rem; align-items: flex-start; }
    #favicon-control .favicon-frame { margin: 0; display: flex; flex-direction: column; gap: .4rem; }
    /* Square by rule, not by luck: the frame is 1:1 even when the file the instance
       serves is not (the shipped .ico is), and the icon inside it is contained, never
       stretched and never cropped. */
    #favicon-control .favicon-frame-image {
        width: 180px;
        aspect-ratio: 1 / 1;
        height: auto;
        object-fit: contain;
        background: var(--vakproef-surface);
        border: 1px solid var(--vakproef-border);
        border-radius: var(--vakproef-radius-sm);
    }
    #favicon-control .favicon-frame figcaption { max-width: 180px; font-size: .75rem; line-height: 1.35; color: var(--vakproef-muted); }
    #favicon-control .favicon-sizes { display: grid; gap: .4rem; }
    #favicon-control .favicon-sizes-caption { margin: 0; font-size: .8rem; color: var(--vakproef-muted); }
    #favicon-control .favicon-size-list { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 1.25rem; align-items: flex-end; }
    #favicon-control .favicon-size { display: flex; flex-direction: column; align-items: center; gap: .25rem; }
    /* Drawn at its own pixel size: a 16 is 16 CSS pixels, so the smudge is visible here
       rather than in the tab after saving. The edge is an outline, which is painted
       outside the box: a border would eat two of the sixteen pixels it is framing. */
    #favicon-control .favicon-size img {
        display: block;
        background: var(--vakproef-surface);
        outline: 1px solid var(--vakproef-border);
        border-radius: var(--vakproef-radius-xs);
    }
    #favicon-control .favicon-size-label { font-size: .7rem; line-height: 1.2; text-align: center; }
    #favicon-control .favicon-size-pixels { font-size: .7rem; color: var(--vakproef-muted); font-variant-numeric: tabular-nums; }
    .favicon-state { margin: .75rem 0 0; font-size: .85rem; color: var(--vakproef-muted); }
    .favicon-crop-current { margin-top: .5rem; font: inherit; font-size: .85rem; text-decoration: underline; cursor: pointer; background: none; border: 0; padding: 0; color: inherit; }
    .favicon-crop-current:focus-visible { outline: 2px solid var(--vakproef-primary); outline-offset: 2px; }
</style>
