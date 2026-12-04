{{--
    The custom properties of one token set, for one scope.

    Two blocks per mode and never one: the light values sit on the scope itself, the dark
    values on `[data-theme='dark']`, and a nested `[data-theme='light']` block comes last
    so a light mock inside a dark preview (the logo cropper shows both at once) wins by
    source order instead of needing a second stylesheet.

    The operating system's preference is a media query, not a server decision: a page
    that has to know the visitor's OS before it can be rendered would flash the wrong
    palette on every first visit, and it would be uncacheable. The media block renders
    only while nobody has chosen and the instance follows the system, so an instance
    that pins light stays light even on a dark desktop.

    `scope` is what makes the panel's preview honest and harmless: the draft tokens are
    rendered under #appearance-preview, so the preview shows the colours the admin just
    typed without repainting the panel around it.
--}}
@props(['tokens', 'media' => true, 'scope' => ':root', 'followOs' => null, 'id' => null])

@php
    $follow = $followOs ?? $tokens->followsSystem();
    $shared = $tokens->sharedVariables();
    $light = $tokens->variablesForMode('light');
    $dark = $tokens->variablesForMode('dark');
@endphp

<style @if (filled($id)) id="{{ $id }}" @endif>
    {{ $scope }} {
        color-scheme: light;
@foreach ($shared as $property => $value)
        {{ $property }}: {{ $value }};
@endforeach
@foreach ($light as $property => $value)
        {{ $property }}: {{ $value }};
@endforeach
    }

    {{ $scope }}[data-theme='dark'],
    {{ $scope }}.dark {
        color-scheme: dark;
@foreach ($dark as $property => $value)
        {{ $property }}: {{ $value }};
@endforeach
    }

    {{ $scope }}[data-theme='light'],
    {{ $scope }} [data-theme='light'] {
        color-scheme: light;
@foreach ($light as $property => $value)
        {{ $property }}: {{ $value }};
@endforeach
    }

    {{ $scope }} [data-theme='dark'] {
        color-scheme: dark;
@foreach ($dark as $property => $value)
        {{ $property }}: {{ $value }};
@endforeach
    }

    @if ($media && $follow)
        /* Nobody has chosen yet: the operating system decides. The two :not() guards are
           what let an explicit choice win over this block without javascript. */
        @media (prefers-color-scheme: dark) {
            {{ $scope }}:not([data-theme='light']):not([data-theme='dark']) {
                color-scheme: dark;
@foreach ($dark as $property => $value)
                {{ $property }}: {{ $value }};
@endforeach
            }
        }
    @endif
</style>
