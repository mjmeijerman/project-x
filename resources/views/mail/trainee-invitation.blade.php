{{--
    The invitation, as a mail and not as nine paragraphs of default Times.

    How it is built, and why:

    - Tables, `role="presentation"`, and inline styles on every cell. Outlook renders with
      Word's engine, where a flexbox is a rumour; inline styles are the only thing Gmail
      keeps.
    - Every colour, the radius and the font come from the instance's own tokens (ADR-0007),
      never from a literal: the mail is the customer's brand, and a hex written here is a
      colour an admin cannot change.
    - The light variant is complete on its own, inline. The `<style>` block at the top
      holds *only* the dark overrides: the item asks for both a style-block-free mail and
      `prefers-color-scheme`, and those cannot both be absolute. Gmail throws the block
      away and the reader gets the finished light mail; Apple Mail, iOS and Outlook.com
      keep it and get the instance's dark palette instead of a black-on-black guess.
    - The link is a button *and* a line of text, because some clients strip buttons and
      some readers cannot tap one.
--}}
@php
    $light = $tokens->variablesForMode('light');
    $dark = $tokens->variablesForMode('dark');
    $radius = $tokens->radius.'px';
    $font = \Vakproef\Shared\Domain\Theme\ThemeTokens::FONT_STACKS[$tokens->fontStack];
    $heading = 'margin:0 0 16px;font-family:'.$font.';font-size:18px;line-height:1.4;color:'.$light['--vakproef-text'].';';
    $body = 'margin:0 0 16px;font-family:'.$font.';font-size:15px;line-height:1.6;color:'.$light['--vakproef-text'].';';
    $small = 'margin:0;font-family:'.$font.';font-size:12px;line-height:1.5;color:'.$light['--vakproef-muted'].';';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ __('trainee.invitation.subject', ['brand' => $brand]) }}</title>
    <style type="text/css">
        /* Dark clients only. Without this block the mail is the light one above. */
        @media (prefers-color-scheme: dark) {
            .vp-mail-body { background: {{ $dark['--vakproef-bg'] }} !important; }
            .vp-mail-card { background: {{ $dark['--vakproef-surface'] }} !important; border-color: {{ $dark['--vakproef-border'] }} !important; }
            .vp-mail-text { color: {{ $dark['--vakproef-text'] }} !important; }
            .vp-mail-muted { color: {{ $dark['--vakproef-muted'] }} !important; }
            .vp-mail-rule { border-color: {{ $dark['--vakproef-border'] }} !important; }
            .vp-mail-button { background: {{ $dark['--vakproef-primary'] }} !important; color: {{ $dark['--vakproef-on-primary'] }} !important; }
            .vp-mail-link { color: {{ $dark['--vakproef-primary'] }} !important; }
        }
    </style>
</head>
<body class="vp-mail-body" style="margin:0;padding:0;background:{{ $light['--vakproef-bg'] }};">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="vp-mail-body" style="width:100%;background:{{ $light['--vakproef-bg'] }};">
    <tr>
        <td align="center" style="padding:32px 12px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="vp-mail-card" style="width:100%;max-width:600px;background:{{ $light['--vakproef-surface'] }};border:1px solid {{ $light['--vakproef-border'] }};border-radius:{{ $radius }};">
                <tr>
                    <td style="padding:32px 32px 8px;">
                        @if ($logoUrl !== null)
                            <img src="{{ $logoUrl }}" alt="{{ $brand }}" height="{{ $tokens->logoHeight }}" style="display:block;height:{{ $tokens->logoHeight }}px;width:auto;max-width:100%;border:0;outline:none;text-decoration:none;">
                        @endif
                        <p class="vp-mail-text" style="margin:{{ $logoUrl === null ? '0' : '20px' }} 0 24px;font-family:{{ $font }};font-size:20px;line-height:1.3;font-weight:600;color:{{ $light['--vakproef-text'] }};">{{ $brand }}</p>

                        <p class="vp-mail-text" style="{{ $heading }}">{{ __('trainee.invitation.salutation', ['name' => $traineeName]) }}</p>
                        <p class="vp-mail-text" style="{{ $body }}">{{ __('trainee.invitation.intro', ['brand' => $brand]) }}</p>

                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0;">
                            <tr>
                                <td class="vp-mail-button" align="center" bgcolor="{{ $light['--vakproef-primary'] }}" style="border-radius:{{ $radius }};background:{{ $light['--vakproef-primary'] }};">
                                    <a href="{{ $url }}" class="vp-mail-button" style="display:inline-block;padding:14px 24px;font-family:{{ $font }};font-size:15px;font-weight:600;line-height:1;color:{{ $light['--vakproef-on-primary'] }};text-decoration:none;border-radius:{{ $radius }};">{{ __('trainee.invitation.cta') }}</a>
                                </td>
                            </tr>
                        </table>

                        {{-- For the clients that strip the button; the link also stays copyable. --}}
                        <p class="vp-mail-text" style="{{ $body }}">
                            <a href="{{ $url }}" class="vp-mail-link" style="font-family:{{ $font }};font-size:14px;color:{{ $light['--vakproef-primary'] }};word-break:break-all;">{{ $url }}</a>
                        </p>

                        <p class="vp-mail-muted" style="{{ $small }}margin-bottom:16px;">{{ __('trainee.invitation.expires', ['moment' => $expiresAt]) }}</p>
                        <p class="vp-mail-muted" style="{{ $small }}margin-bottom:16px;">{{ __('trainee.invitation.ignore') }}</p>
                        <p class="vp-mail-text" style="{{ $body }}margin-bottom:0;">{{ __('trainee.invitation.signature', ['brand' => $brand]) }}</p>
                    </td>
                </tr>
                <tr>
                    <td class="vp-mail-rule" style="padding:16px 32px 24px;border-top:1px solid {{ $light['--vakproef-border'] }};">
                        <p class="vp-mail-muted" style="{{ $small }}">{{ __('trainee.invitation.footer', ['brand' => $brand, 'host' => $host]) }}</p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
