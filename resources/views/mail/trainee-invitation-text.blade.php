{{--
    The plain-text part: the same words as the HTML mail, in the order a reader of a
    terminal expects them. Mail clients choose one part or the other, so they must not
    disagree - which is why this file uses the same translation keys.
--}}
{{ __('trainee.invitation.salutation', ['name' => $traineeName]) }}

{{ __('trainee.invitation.intro', ['brand' => $brand]) }}

{{ __('trainee.invitation.cta') }}: {{ $url }}

{{ __('trainee.invitation.expires', ['moment' => $expiresAt]) }}

{{ __('trainee.invitation.ignore') }}

{{ __('trainee.invitation.signature', ['brand' => $brand]) }}

--
{{ __('trainee.invitation.footer', ['brand' => $brand, 'host' => $host]) }}
