{{--
    The two switches every shell shares: the visitor's language, and the palette.

    `interactive` is false in the panel's preview: a preview may not post a form (it is
    already inside one, and it must not change anything). The same labels, the same
    states, the same component - only the action is dropped, so what the admin sees is
    what the visitor gets.
--}}
@props(['interactive' => true, 'mode' => null])

<div class="prefs">
    <span>{{ __('app.language') }}</span>

    @if ($interactive)
        <form method="POST" action="{{ route('preferences.locale') }}">
            @csrf
            @foreach (\Vakproef\Shared\Domain\Translation\Locale::SHIPPED as $locale)
                <button type="submit" name="locale" value="{{ $locale }}" aria-pressed="{{ app()->getLocale() === $locale ? 'true' : 'false' }}">{{ strtoupper($locale) }}</button>
            @endforeach
        </form>
    @else
        @foreach (\Vakproef\Shared\Domain\Translation\Locale::SHIPPED as $locale)
            <button type="button" aria-pressed="{{ app()->getLocale() === $locale ? 'true' : 'false' }}" disabled>{{ strtoupper($locale) }}</button>
        @endforeach
    @endif

    <span>{{ __('app.appearance') }}</span>

    @php($options = [...\Vakproef\Shared\Domain\Theme\ThemeTokens::MODES, 'system'])

    @if ($interactive)
        <form method="POST" action="{{ route('preferences.theme') }}">
            @csrf
            @foreach ($options as $option)
                <button type="submit" name="mode" value="{{ $option }}" aria-pressed="{{ $mode === $option ? 'true' : 'false' }}">{{ __('app.'.$option) }}</button>
            @endforeach
        </form>
    @else
        @foreach ($options as $option)
            <button type="button" aria-pressed="{{ $mode === $option ? 'true' : 'false' }}" disabled>{{ __('app.'.$option) }}</button>
        @endforeach
    @endif
</div>
