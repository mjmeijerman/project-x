{{--
    The plain-text part: the same words as the HTML mail, in the order a reader of a
    terminal expects them. Mail clients choose one part or the other, so they must not
    disagree - which is why this file uses the same translation keys.
--}}
{{ __('admin.invitation.salutation', ['name' => $name]) }}

{{ __('admin.invitation.intro', ['brand' => $brand]) }}

{{ __('admin.invitation.cta') }}: {{ $url }}

{{ __('admin.invitation.expires', ['moment' => $expiresAt]) }}

{{ __('admin.invitation.ignore') }}

{{ __('admin.invitation.signature', ['brand' => $brand]) }}

--
{{ __('admin.invitation.footer', ['brand' => $brand, 'host' => $host]) }}
