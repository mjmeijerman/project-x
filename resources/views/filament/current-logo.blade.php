{{--
    The logo this instance serves now.

    Shown separately from the upload field on purpose: the file input carries a *new*
    upload, and this block is what a visitor currently sees - through the same route the
    pages use, so a logo that 404s is visible here before it is saved anywhere.
--}}
@php
    $url = $url ?? null;
@endphp

@if ($url === null)
    <p style="margin: 0; font-size: .85rem; opacity: .8;">{{ __('panel.brand.logo_help') }}</p>
@else
    <div style="display: flex; flex-wrap: wrap; gap: .75rem; align-items: center;">
        <img src="{{ $url }}" alt="" style="max-height: 3rem; width: auto;">
        <button
            type="button"
            data-logo-cropper-current="{{ $url }}"
            style="font-size: .85rem; text-decoration: underline; cursor: pointer; background: none; border: 0; padding: 0; color: inherit;"
        >{{ $cropLabel ?? '' }}</button>
    </div>
@endif
