{{--
    The tokenless notice: the same card as the invitation, and deliberately no
    set-password button. The one link it carries opens the learner's own courses.

    The course is named in the subject, in the page title and in the first sentence of
    the body, escaped like every other value here: a course title is typed by an admin,
    and an admin typing markup must not become markup in somebody's inbox.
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
    <title>{{ __('trainee.mail.notice.subject', ['brand' => $brand, 'course' => $courseTitle]) }}</title>
    <style type="text/css">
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

                        <p class="vp-mail-text" style="{{ $heading }}">{{ __('trainee.mail.notice.salutation', ['name' => $name]) }}</p>
                        <p class="vp-mail-text" style="{{ $body }}">{{ __('trainee.mail.notice.intro', ['brand' => $brand, 'course' => $courseTitle]) }}</p>

                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0;">
                            <tr>
                                <td class="vp-mail-button" align="center" bgcolor="{{ $light['--vakproef-primary'] }}" style="border-radius:{{ $radius }};background:{{ $light['--vakproef-primary'] }};">
                                    <a href="{{ $url }}" class="vp-mail-button" style="display:inline-block;padding:14px 24px;font-family:{{ $font }};font-size:15px;font-weight:600;line-height:1;color:{{ $light['--vakproef-on-primary'] }};text-decoration:none;border-radius:{{ $radius }};">{{ __('trainee.mail.notice.cta') }}</a>
                                </td>
                            </tr>
                        </table>

                        <p class="vp-mail-text" style="{{ $body }}margin-bottom:0;">{{ __('trainee.mail.notice.signature', ['brand' => $brand]) }}</p>
                    </td>
                </tr>
                <tr>
                    <td class="vp-mail-rule" style="padding:16px 32px 24px;border-top:1px solid {{ $light['--vakproef-border'] }};">
                        <p class="vp-mail-muted" style="{{ $small }}">{{ __('trainee.mail.notice.footer', ['brand' => $brand, 'host' => $host]) }}</p>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
