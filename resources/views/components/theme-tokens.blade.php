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

    `filament` adds the panel's own colour scale to the same block (see the note where it is
    built): the panel reads its ten shades per colour from here, so a save that replaces
    this block moves the panel's buttons with it.
--}}
@props(['tokens', 'media' => true, 'scope' => ':root', 'followOs' => null, 'id' => null, 'filament' => false])

@php
    $follow = $followOs ?? $tokens->followsSystem();
    $shared = $tokens->sharedVariables();
    $light = $tokens->variablesForMode('light');
    $dark = $tokens->variablesForMode('dark');

    /*
     * The panel's colour scale, in the token block and nowhere else.
     *
     * Filament paints itself from ten shades per colour (`--primary-50` .. `--primary-950`),
     * and the panel provider used to hand it a palette computed when the layout rendered. A
     * Livewire save never re-renders the layout, so the brand colour moved in the block and
     * stayed put in every button - the operator's "ik moet nog steeds refreshen".
     *
     * The ramp is emitted here instead, from the same token set as every other value, so the
     * block the save replaces is the block the panel reads. The numbers are Filament's own
     * generator (`Color::hex`), not a second idea of what a 600 is, and only the panel asks
     * for them: the learner shell spends its tokens directly and would carry ten variables
     * per colour for nothing.
     *
     * A ramp per mode, from the colour that mode renders: a shade declared once, from the
     * light colour, was a dark override that reached the shell and stopped at the panel's
     * buttons - the same asymmetry the surface tokens had.
     */
    $ramps = [];
    $darkRamps = [];

    if ($filament) {
        foreach (['primary', 'success', 'warning', 'danger'] as $token) {
            $ramps[$token] = \Filament\Support\Colors\Color::hex($tokens->brandColour($token, 'light'));
            $darkRamps[$token] = \Filament\Support\Colors\Color::hex($tokens->brandColour($token, 'dark'));
        }
    }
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
@foreach ($ramps as $token => $ramp)
@foreach ($ramp as $shade => $value)
        --vakproef-{{ $token }}-{{ $shade }}: {{ $value }};
@endforeach
@endforeach
    }

    {{ $scope }}[data-theme='dark'],
    {{ $scope }}.dark {
        color-scheme: dark;
@foreach ($dark as $property => $value)
        {{ $property }}: {{ $value }};
@endforeach
@foreach ($darkRamps as $token => $ramp)
@foreach ($ramp as $shade => $value)
        --vakproef-{{ $token }}-{{ $shade }}: {{ $value }};
@endforeach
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
@foreach ($darkRamps as $token => $ramp)
@foreach ($ramp as $shade => $value)
        --vakproef-{{ $token }}-{{ $shade }}: {{ $value }};
@endforeach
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
@foreach ($darkRamps as $token => $ramp)
@foreach ($ramp as $shade => $value)
                --vakproef-{{ $token }}-{{ $shade }}: {{ $value }};
@endforeach
@endforeach
            }
        }
    @endif
</style>
