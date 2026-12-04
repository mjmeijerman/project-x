{{--
    The two switches every shell shares: the visitor's language, and the palette.

    The defect this replaces: the palette was three words ("licht", "donker", "systeem")
    and a word is as wide as its word is, so switching the mode changed the width of the
    row and moved everything beside it. Every control here is now one fixed-size box, and
    the state is drawn inside that box - the top bar does not reflow when a person has a
    preference.

    Where a glyph is universal the control is a glyph: the appearance switch is a sun, a
    moon and a screen (your device decides), which is the shape the whole industry uses
    for exactly these three. Where it is not, the word stays: a globe says "language" but
    not *which* language, so the language buttons keep the two-letter code - as the name
    they answer to, in their own language tag, which is what a screen reader needs to
    pronounce "EN" as English.

    Names are not decoration. The two switches are named groups, so a person hears which
    switch a button belongs to before the button; an icon-only control carries its name in
    `aria-label` and the same words in `title`; a control with a word on it keeps that word
    as its name and explains itself in `title`. Nothing here is a character the browser
    drew at us.
    Colour is never the only signal for which option is on: the pressed control gains a
    thicker border, a heavier weight and a bar under the glyph (see the shell stylesheet),
    so "on" survives a high-contrast scheme and a black-and-white printout.

    `interactive` is false in the panel's preview: a preview may not post a form (it is
    already inside one, and it must not change anything). The same labels, the same
    states, the same component - only the action is dropped, so what the admin sees is
    what the visitor gets.
--}}
@props(['interactive' => true, 'mode' => null])

@php($locales = \Vakproef\Shared\Domain\Translation\Locale::SHIPPED)
@php($options = [...\Vakproef\Shared\Domain\Theme\ThemeTokens::MODES, 'system'])
@php($glyphs = ['light' => 'sun', 'dark' => 'moon', 'system' => 'device'])
@php($language = __('app.language'))
@php($appearance = __('app.appearance'))

<div class="prefs">
    <div class="prefs-switch" role="group" aria-label="{{ $language }}">
        <x-shell.icon name="globe" class="prefs-switch-icon" />

        @if ($interactive)
            <form method="POST" action="{{ route('preferences.locale') }}">
                @csrf
                @foreach ($locales as $locale)
                    <button
                        type="submit"
                        name="locale"
                        value="{{ $locale }}"
                        class="prefs-button"
                        lang="{{ $locale }}"
                        title="{{ __('app.language_code.'.$locale) }}"
                        aria-pressed="{{ app()->getLocale() === $locale ? 'true' : 'false' }}"
                    >{{ strtoupper($locale) }}</button>
                @endforeach
            </form>
        @else
            @foreach ($locales as $locale)
                <button type="button" class="prefs-button" lang="{{ $locale }}" title="{{ __('app.language_code.'.$locale) }}" aria-pressed="{{ app()->getLocale() === $locale ? 'true' : 'false' }}" disabled>{{ strtoupper($locale) }}</button>
            @endforeach
        @endif
    </div>

    <div class="prefs-switch" role="group" aria-label="{{ $appearance }}">
        <x-shell.icon name="contrast" class="prefs-switch-icon" />

        @if ($interactive)
            <form method="POST" action="{{ route('preferences.theme') }}">
                @csrf
                @foreach ($options as $option)
                    @php($name = $appearance.': '.__('app.'.$option))
                    <button
                        type="submit"
                        name="mode"
                        value="{{ $option }}"
                        class="prefs-button prefs-button--icon"
                        title="{{ $name }}"
                        aria-label="{{ $name }}"
                        aria-pressed="{{ $mode === $option ? 'true' : 'false' }}"
                    ><x-shell.icon :name="$glyphs[$option]" /></button>
                @endforeach
            </form>
        @else
            @foreach ($options as $option)
                @php($name = $appearance.': '.__('app.'.$option))
                <button type="button" class="prefs-button prefs-button--icon" title="{{ $name }}" aria-label="{{ $name }}" aria-pressed="{{ $mode === $option ? 'true' : 'false' }}" disabled><x-shell.icon :name="$glyphs[$option]" /></button>
            @endforeach
        @endif
    </div>
</div>
