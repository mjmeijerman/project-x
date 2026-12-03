{{--
    The plain-text part: the same words as the HTML mail, in the order a reader of a
    terminal expects them. Mail clients choose one part or the other, so they must not
    disagree - which is why this file uses the same translation keys.
--}}
{{ __('admin.reset.salutation', ['name' => $name]) }}

{{ __('admin.reset.intro', ['brand' => $brand]) }}

{{ __('admin.reset.cta') }}: {{ $url }}

{{ __('admin.reset.expires', ['moment' => $expiresAt]) }}

{{ __('admin.reset.ignore') }}

{{ __('admin.reset.signature', ['brand' => $brand]) }}

--
{{ __('admin.reset.footer', ['brand' => $brand, 'host' => $host]) }}
