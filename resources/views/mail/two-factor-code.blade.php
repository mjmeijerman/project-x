{{--
    The code mail, as a mail and not as nine paragraphs of default Times.

    Built like the invitation and the reset mail: tables, inline styles, every colour
    from the instance's own tokens. One difference, and it is the point of the mail:
    there is no link and no button. The code is what the person types into the page
    they already have open, so the mail cannot be a way in on its own.

    The style variables are named, never `$code`: this view is rendered with the
    mailable's own public properties in scope, and a local `$code` shadowed the six
    digits - the paragraph printed the CSS string where the code belongs, and the mail
    contained no code at all. The `<p>` holds `{{ $code }}` and nothing else.

    Foreground and surface are both set, inline: the head declares `light dark`, so a
    paragraph without a colour is painted by the client, which is white on white in a
    dark client. The `<style>` block holds only the dark overrides, so a client that
    drops it still gets the finished light mail.
--}}
@php
    $light = $tokens->variablesForMode('light');
    $dark = $tokens->variablesForMode('dark');
    $radius = $tokens->radius.'px';
    $font = \Vakproef\Shared\Domain\Theme\ThemeTokens::FONT_STACKS[$tokens->fontStack];
    $body = 'margin:0 0 16px;font-family:'.$font.';font-size:15px;line-height:1.6;color:'.$light['--vakproef-text'].';';
    $codeStyle = 'margin:0 0 16px;font-family:'.$font.';font-size:32px;line-height:1.2;letter-spacing:0.3em;font-weight:bold;color:'.$light['--vakproef-text'].';';
    $small = 'margin:0;font-family:'.$font.';font-size:12px;line-height:1.5;color:'.$light['--vakproef-muted'].';';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ __('two_factor.mail.subject', ['brand' => $tokens->brand]) }}</title>
    <style type="text/css">
        /* Dark clients only. Without this block the mail is the light one above. */
        @media (prefers-color-scheme: dark) {
            .vp-mail-body { background: {{ $dark['--vakproef-bg'] }} !important; }
            .vp-mail-card { background: {{ $dark['--vakproef-surface'] }} !important; border-color: {{ $dark['--vakproef-border'] }} !important; }
            .vp-mail-text { color: {{ $dark['--vakproef-text'] }} !important; }
            .vp-mail-muted { color: {{ $dark['--vakproef-muted'] }} !important; }
            .vp-mail-rule { border-color: {{ $dark['--vakproef-border'] }} !important; }
        }
    </style>
</head>
<body class="vp-mail-body" style="margin:0;padding:0;background:{{ $light['--vakproef-bg'] }};">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="vp-mail-body" style="width:100%;background:{{ $light['--vakproef-bg'] }};">
    <tr>
        <td align="center" style="padding:32px 12px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="vp-mail-card" style="width:100%;max-width:520px;background:{{ $light['--vakproef-surface'] }};border:1px solid {{ $light['--vakproef-border'] }};border-radius:{{ $radius }};">
                <tr>
                    <td style="padding:32px 32px 8px;">
                        @if ($logoUrl !== null)
                            <img src="{{ $logoUrl }}" alt="{{ $tokens->brand }}" height="{{ $tokens->logoHeight }}" style="display:block;height:{{ $tokens->logoHeight }}px;width:auto;max-width:100%;margin:0 0 20px;border:0;outline:none;text-decoration:none;">
                        @endif

                        <p class="vp-mail-text" style="{{ $body }}">{{ __('two_factor.mail.salutation', ['brand' => $tokens->brand]) }}</p>
                        <p class="vp-mail-text" style="{{ $body }}">{{ __('two_factor.mail.intro') }}</p>
                        <p class="vp-mail-text" style="{{ $codeStyle }}">{{ $code }}</p>
                        <p class="vp-mail-text" style="{{ $body }}">{{ __('two_factor.mail.expires', ['minutes' => $minutes]) }}</p>

                        {{-- No link, no button: the code is typed into the page already open. --}}
                        <p class="vp-mail-muted" style="{{ $small }}margin-bottom:16px;">{{ __('two_factor.mail.ignore') }}</p>
                    </td>
                </tr>
                <tr>
                    <td class="vp-mail-rule" style="padding:16px 32px 24px;border-top:1px solid {{ $light['--vakproef-border'] }};">
                        <p class="vp-mail-muted" style="{{ $small }}">{{ __('two_factor.mail.footer', ['brand' => $tokens->brand, 'host' => $host]) }}</p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
