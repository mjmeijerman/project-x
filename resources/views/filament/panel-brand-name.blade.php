{{--
    The instance's name, under the logo.

    Filament renders the logo *instead of* the name once a panel has one
    (`x-filament-panels::logo` picks `filled($brandLogo)`), so an instance that uploaded a
    wordmark had its own name nowhere on the admin page - the operator report that started
    this. This hook puts the name back, under the logo in the top bar.

    It is `x-shell.brand`, the component the public header draws, reading the one brand
    rule (`components/shell/brand-styles.blade.php`): the name here used to be a second
    copy of the markup with type of its own - 12 px, medium weight, grey, no capitals, no
    tracking - so the admin bar showed something the site does not call a brand. What stays
    the panel's own is the size: its bar has its own type scale, and `--text-xs` is the step
    the bar is built on. Everything that makes the name *the brand* comes from the shell.

    The bar keeps its height: neither part is capped by us, so the logo is drawn at the
    height token the admin set (a width cap on the box letterboxes a wide wordmark - that
    was the report that the panel's logo was smaller than the height the Appearance page's
    own specimen showed), and only the name is bounded, so a long one ellipses instead of
    pushing the bar's neighbours. No name is rendered when there is no logo, because
    Filament already draws one then.
--}}
@php
    $tokens = app(\Vakproef\Shared\Application\Appearance\CurrentAppearance::class)->tokens();
    $logo = app(\Vakproef\Shared\Infrastructure\Theme\PublicLogo::class)->url($tokens->logo);
@endphp

@if ($logo !== null)
    <x-shell.brand :name="$tokens->brand" />

    <style>
        @include('components.shell.brand-styles')

        /* Logo above, name below: the two are one brand block, not two items in a row -
           the same block the public header draws. */
        .fi-topbar-start {
            flex-direction: column;
            align-items: flex-start;
            gap: 0;
            min-width: 0;
            /* The shell's bar gives the brand block a margin of air above and below
               (`.vp .bar` is padded); the panel's bar has none, and a mark at the height
               token then sits flush against the screen's top edge. Half a rem is the
               panel's own step, and the bar is what grows - never the mark. */
            padding-block: .5rem;
        }

        /* No width cap here: the token says how tall the mark is, and capping the box
           while the picture is centred inside it is how a wordmark ended up drawn at half
           the height the specimen showed. */
        .fi-topbar-start .fi-logo {
            margin-inline-start: 0;
            margin-bottom: 0;
            min-width: 0;
        }

        /* The panel's own type step for the name; the open-ended cap is what the ellipsis
           needs, so a long instance name loses its tail instead of the bar its room. */
        .fi-topbar-start .vp-panel-brand {
            font-size: var(--text-xs);
            max-width: 16rem;
        }
    </style>
@endif
