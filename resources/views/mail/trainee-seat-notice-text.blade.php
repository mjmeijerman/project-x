{{ __('trainee.mail.notice.salutation', ['name' => $name]) }}

{{ __('trainee.mail.notice.intro') }}

{{ __('trainee.mail.notice.cta') }}: {{ $url }}

{{ __('trainee.mail.notice.signature', ['brand' => $brand]) }}

--
{{ __('trainee.mail.notice.footer', ['brand' => $brand, 'host' => $host]) }}
