{{--
    The panel's colour scale, pointed at the token block.

    Filament's components read `--primary-600` (and its nine siblings, for four colours) from
    the `:root` block the panel provider's `colors()` produces. That block is computed when the
    layout renders, and a Livewire action never re-renders the layout: the admin saved a new
    brand colour, the token block in the head showed it, and every button kept the old hue
    until F5.

    So the scale is declared a second time, and this is the declaration that wins: the panel
    provider's `colors()` still hands Filament the same palette (its contrast-aware components
    read the shades from PHP), but every consumer of the *variables* reads the token block,
    which is the one block a save replaces. `var()` resolves at paint time, so the value is
    re-read the moment the block under it changes - no re-emit of this rule, no second place
    to forget.

    Rendered at HEAD_END, after Filament's own `:root` block, because source order is what
    decides between two declarations of the same property.

    No value is written here: every line is a reference. A shade that appears in this list and
    not in the token block is a panel colour that silently falls back to Filament's default,
    so `tests/Functional/Panel/AppearanceLiveTest.php` holds the two lists together.

    The grey scale is pointed at the instance's five surface tokens for the same reason, and it
    is the fix for the operator's "in dark mode the page does not change": Filament paints the
    panel's own furniture from `--gray-*` - `.fi-body` is `--gray-950` in dark and `--gray-50`
    in light, a card is `--gray-900` in dark and white in light, a border `--gray-800` - and
    nothing in the panel read a surface token at all. An instance whose dark palette is navy
    kept Filament's slate in the admin, in both modes; light only *looked* right because the
    shipped light palette and Filament's slate happen to be the same shade.

    The rungs are the tokens or a mix of two of them, so the ladder keeps its order (50
    lightest, 950 darkest) in either mode while the colours are the instance's own. Mixed, not
    written: a second literal palette here would be a second truth about the brand.
--}}
<style>
    :root {
@foreach (['primary', 'success', 'warning', 'danger'] as $token)
@foreach ([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950] as $shade)
        --{{ $token }}-{{ $shade }}: var(--vakproef-{{ $token }}-{{ $shade }});
@endforeach
@endforeach

        /* Light: the page is the background token, and the ladder darkens towards the text. */
        --gray-50: var(--vakproef-bg);
        --gray-100: color-mix(in oklab, var(--vakproef-border) 8%, var(--vakproef-bg));
        --gray-200: color-mix(in oklab, var(--vakproef-border) 22%, var(--vakproef-surface));
        --gray-300: color-mix(in oklab, var(--vakproef-border) 42%, var(--vakproef-surface));
        --gray-400: var(--vakproef-muted);
        --gray-500: var(--vakproef-muted);
        --gray-600: color-mix(in oklab, var(--vakproef-muted) 62%, var(--vakproef-text));
        --gray-700: color-mix(in oklab, var(--vakproef-muted) 40%, var(--vakproef-text));
        --gray-800: color-mix(in oklab, var(--vakproef-muted) 18%, var(--vakproef-text));
        --gray-900: var(--vakproef-text);
        --gray-950: var(--vakproef-text);
    }

    :root.dark {
        /* Dark: the ladder turns over, so 950 is the page and 50 is the text. */
        --gray-950: var(--vakproef-bg);
        --gray-900: var(--vakproef-surface);
        --gray-800: color-mix(in oklab, var(--vakproef-border) 22%, var(--vakproef-surface));
        --gray-700: color-mix(in oklab, var(--vakproef-border) 48%, var(--vakproef-surface));
        --gray-600: color-mix(in oklab, var(--vakproef-border) 78%, var(--vakproef-muted));
        --gray-500: color-mix(in oklab, var(--vakproef-muted) 55%, var(--vakproef-border));
        --gray-400: var(--vakproef-muted);
        --gray-300: color-mix(in oklab, var(--vakproef-text) 35%, var(--vakproef-muted));
        --gray-200: color-mix(in oklab, var(--vakproef-text) 68%, var(--vakproef-muted));
        --gray-100: var(--vakproef-text);
        --gray-50: var(--vakproef-text);
    }
</style>
