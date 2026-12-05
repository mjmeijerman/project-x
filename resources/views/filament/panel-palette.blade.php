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
--}}
<style>
    :root {
@foreach (['primary', 'success', 'warning', 'danger'] as $token)
@foreach ([50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950] as $shade)
        --{{ $token }}-{{ $shade }}: var(--vakproef-{{ $token }}-{{ $shade }});
@endforeach
@endforeach
    }
</style>
