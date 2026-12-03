{{--
    One labelled form field, exactly as the shell styles it.

    The preview renders this component too: a token change that hurts the label, the
    border or the placeholder shows up here before it is saved, in the same markup the
    login page uses.

    A password field passes reveal, which adds the eye: a real button with an inline SVG
    (an eye, and an eye with a slash while the password is visible) drawn in currentColor,
    an accessible name that flips between "show" and "hide", aria-pressed telling the
    truth, a 44x44 hit area, a focus ring, and one script for the whole page. No password
    is ever sent back: the value stays in the input and the toggle only changes its type.
    The words are the button's name, not its face, so the button is the same size whether
    it says "Toon" or "Verberg" - no layout shift when it flips.
--}}
@props(['label', 'name', 'type' => 'text', 'value' => null, 'autocomplete' => null, 'required' => false, 'autofocus' => false, 'reveal' => false, 'help' => null])

<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <div class="field-control">
        <input
            id="{{ $name }}"
            type="{{ $type }}"
            name="{{ $name }}"
            @if ($value !== null) value="{{ $value }}" @endif
            @if ($autocomplete !== null) autocomplete="{{ $autocomplete }}" @endif
            @if ($required) required @endif
            @if ($autofocus) autofocus @endif
        >
        @if ($reveal)
            <button
                type="button"
                class="reveal"
                data-reveal="{{ $name }}"
                aria-controls="{{ $name }}"
                aria-pressed="false"
                aria-label="{{ __('app.password_show') }}"
                title="{{ __('app.password_show') }}"
                data-show="{{ __('app.password_show') }}"
                data-hide="{{ __('app.password_hide') }}"
            >
                <svg class="reveal-icon reveal-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <path d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12Z" />
                    <circle cx="12" cy="12" r="3" />
                </svg>
                <svg class="reveal-icon reveal-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                    <path d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12Z" />
                    <circle cx="12" cy="12" r="3" />
                    <path d="M4 20 20 4" />
                </svg>
            </button>
        @endif
    </div>
    @if ($help !== null)
        <p class="note">{{ $help }}</p>
    @endif
</div>

@once
    @push('scripts')
        <script>
            document.querySelectorAll('[data-reveal]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var input = document.getElementById(button.dataset.reveal);
                    var shown = input.type === 'text';
                    var name = shown ? button.dataset.show : button.dataset.hide;

                    input.type = shown ? 'password' : 'text';
                    button.setAttribute('aria-pressed', shown ? 'false' : 'true');
                    button.setAttribute('aria-label', name);
                    button.setAttribute('title', name);
                    // The icon says the state without a word changing width.
                    button.classList.toggle('is-shown', !shown);
                });
            });
        </script>
    @endpush
@endonce
