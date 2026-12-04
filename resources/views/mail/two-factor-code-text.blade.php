{{ __('two_factor.mail.salutation', ['brand' => $tokens->brand]) }}

{{ __('two_factor.mail.intro') }}

{{ $code }}

{{ __('two_factor.mail.expires', ['minutes' => $minutes]) }}

{{ __('two_factor.mail.ignore') }}

{{ __('two_factor.mail.footer', ['brand' => $tokens->brand, 'host' => $host]) }}
