{{--
    The invitation, as short as a mail should be: one link, how long it works, and what
    happens if it does not. One template for the text and the HTML part, so the two can
    never say different things.
--}}
<p>{{ __('trainee.invitation.salutation', ['name' => $traineeName]) }}</p>

<p>{{ __('trainee.invitation.intro', ['brand' => $brand]) }}</p>

<p><a href="{{ $url }}">{{ __('trainee.invitation.cta') }}</a></p>

<p>{{ __('trainee.invitation.expires', ['moment' => $expiresAt]) }}</p>

<p>{{ __('trainee.invitation.ignore') }}</p>

<p>{{ __('trainee.invitation.signature', ['brand' => $brand]) }}</p>
