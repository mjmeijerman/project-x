{{--
    One labelled form field, exactly as the shell styles it.

    The preview renders this component too: a token change that hurts the label, the
    border or the placeholder shows up here before it is saved, in the same markup the
    login page uses.
--}}
@props(['label', 'name', 'type' => 'text', 'value' => null, 'autocomplete' => null, 'required' => false, 'autofocus' => false])

<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <input
        id="{{ $name }}"
        type="{{ $type }}"
        name="{{ $name }}"
        @if ($value !== null) value="{{ $value }}" @endif
        @if ($autocomplete !== null) autocomplete="{{ $autocomplete }}" @endif
        @if ($required) required @endif
        @if ($autofocus) autofocus @endif
    >
</div>
