{{--
    One labelled form field, exactly as the shell styles it.

    The preview renders this component too: a token change that hurts the label, the
    border or the placeholder shows up here before it is saved, in the same markup the
    login page uses.

    A password field passes reveal, which adds the eye the spec asks for: a real button,
    an accessible name that flips between "show" and "hide", aria-pressed telling the
    truth, and one script for the whole page. No password is ever sent back: the value
    stays in the input and the toggle only changes its type.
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
                data-show="{{ __('app.password_show') }}"
                data-hide="{{ __('app.password_hide') }}"
            >{{ __('app.password_show') }}</button>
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
                    input.type = shown ? 'password' : 'text';
                    button.setAttribute('aria-pressed', shown ? 'false' : 'true');
                    button.textContent = shown ? button.dataset.show : button.dataset.hide;
                });
            });
        </script>
    @endpush
@endonce
