{{--
    The admin's language switch: two forms, no javascript, in the panel chrome.

    A form per language because that is what works without javascript, and the value is
    stored on the admin's own account: two admins on one instance may read two
    languages. Filament's own vendor translations cover its interface; this switch
    covers ours.
--}}
@php($current = app()->getLocale())

<div style="display: flex; gap: .35rem; align-items: center; padding: 0 .5rem;">
    @foreach (\Vakproef\Shared\Domain\Translation\Locale::SHIPPED as $locale)
        <form method="POST" action="{{ route('admin.locale') }}">
            @csrf
            <input type="hidden" name="locale" value="{{ $locale }}">
            <button
                type="submit"
                title="{{ __('panel.language.'.$locale) }}"
                aria-pressed="{{ $current === $locale ? 'true' : 'false' }}"
                style="font-size: .75rem; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; padding: .15rem .4rem; border-radius: var(--radius-sm); cursor: pointer; border: 1px solid var(--gray-300); background: transparent; {{ $current === $locale ? 'border-color: var(--primary-600); color: var(--primary-600);' : 'color: var(--gray-600);' }}"
            >{{ $locale }}</button>
        </form>
    @endforeach
</div>
