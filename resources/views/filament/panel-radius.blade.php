{{--
    The rounding token, spent in the panel.

    The token reached the learner shell and stopped at the admin gate: the panel draws its
    own boxes, from its own stylesheet, against its own radius scale, so an instance that
    saved a soft radius got square panel chrome - the operator report that started this.
    Two rules fix the class of bug rather than the one box:

    - Filament's whole radius scale is derived from the token, so every box it draws
      (cards, buttons, inputs, modals, badges, menu rows, table cells) moves with it. The
      half token is what the shell itself uses for the smaller controls, so a soft
      instance does not get a button that looks like a card.
    - The bar the report names takes it explicitly: Filament draws the top bar as a
      square strip by design, and the sidebar's header with it.

    Rendered at HEAD_END and not HEAD_START, because these are the same `:root`
    properties Filament's own stylesheet declares and source order is what decides
    between them. No literal radius appears here or in the panel's other views: a pixel
    value written in panel CSS is a second truth about the shape.
--}}
<style>
    :root {
        --radius-sm: calc(var(--vakproef-radius) / 2);
        --radius-md: calc(var(--vakproef-radius) / 2);
        --radius-lg: var(--vakproef-radius);
        --radius-xl: var(--vakproef-radius);
    }

    .fi-topbar,
    .fi-sidebar-header {
        border-radius: var(--vakproef-radius);
    }
</style>
