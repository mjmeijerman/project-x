{{--
    The skin, rendered once per page as CSS custom properties.

    Two sources, both validated: the instance's brand tokens (ThemeTokens, saved from
    the panel or shipped through THEME_*) and the shared light/dark palette (Palette).
    This file is also where the two palettes are switched: the visitor's own choice
    wins (data-theme, written by the shell), then Filament's own switch (.dark, the
    class its dark-mode script toggles), then the operating system.

    Every value is escaped like any other output: nothing here is rendered raw, and
    there is no way for a token to become markup. A stylesheet may use these names and no
    others, and $media is false in the panel because Filament already decides the mode
    there: a media query would paint our dark palette behind a light panel whenever the
    admin explicitly chose light on a machine that prefers dark.
--}}
<style>
    :root {
        color-scheme: light;
@foreach ($tokens->cssVariables() as $property => $value)
        {{ $property }}: {{ $value }};
@endforeach
@foreach (\Credentia\Shared\Domain\Theme\ThemeTokens::paletteVariables('light') as $property => $value)
        {{ $property }}: {{ $value }};
@endforeach
    }

    :root[data-theme='dark'],
    :root.dark {
        color-scheme: dark;
@foreach (\Credentia\Shared\Domain\Theme\ThemeTokens::paletteVariables('dark') as $property => $value)
        {{ $property }}: {{ $value }};
@endforeach
    }
@if ($media)

    {{-- No choice made yet: follow the operating system, but never overrule a choice. --}}
    @media (prefers-color-scheme: dark) {
        :root:not([data-theme='light']) {
            color-scheme: dark;
@foreach (\Credentia\Shared\Domain\Theme\ThemeTokens::paletteVariables('dark') as $property => $value)
            {{ $property }}: {{ $value }};
@endforeach
        }
    }
@endif
</style>
