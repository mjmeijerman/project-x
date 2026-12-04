{{--
    The code mail, as a mail and not as nine paragraphs of default Times.

    Built like the invitation: tables, inline styles, every colour from the instance's
    own tokens. One difference, and it is the point of the mail: there is no link and
    no button. The code is what the person types into the page they already have open,
    so the mail cannot be a way in on its own.
--}}
@php
    $font = \Vakproef\Shared\Domain\Theme\ThemeTokens::FONT_STACKS[$tokens->fontStack];
    $body = 'margin:0 0 16px;font-family:'.$font.';font-size:15px;line-height:1.6;';
    $code = 'margin:0 0 16px;font-family:'.$font.';font-size:32px;letter-spacing:0.3em;font-weight:bold;';
    $small = 'margin:0;font-family:'.$font.';font-size:12px;line-height:1.5;';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>{{ __('two_factor.mail.subject', ['brand' => $tokens->brand]) }}</title>
</head>
<body>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:520px;">
                <tr>
                    <td style="padding:24px;">
                        @if ($logoUrl !== null)
                            <img src="{{ $logoUrl }}" alt="{{ $tokens->brand }}" height="{{ $tokens->logoHeight }}" style="display:block;margin:0 0 24px;">
                        @endif

                        <p style="{{ $body }}">{{ __('two_factor.mail.salutation', ['brand' => $tokens->brand]) }}</p>
                        <p style="{{ $body }}">{{ __('two_factor.mail.intro') }}</p>
                        <p style="{{ $code }}">{{ $code }}</p>
                        <p style="{{ $body }}">{{ __('two_factor.mail.expires', ['minutes' => $minutes]) }}</p>
                        <p style="{{ $small }}">{{ __('two_factor.mail.ignore') }}</p>
                        <p style="{{ $small }}">{{ __('two_factor.mail.footer', ['brand' => $tokens->brand, 'host' => $host]) }}</p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
