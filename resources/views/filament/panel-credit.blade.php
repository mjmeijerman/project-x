{{--
    The credit, in the panel's footer, on every panel page.

    Registered once as the panel's FOOTER render hook (AdminPanelProvider) rather than
    added to each page: Filament renders that hook in `layout/index` and in
    `layout/simple`, so the admin's dashboard and the login form both carry it and a page
    nobody has written yet carries it too.

    The sentence is `x-shell.credit` - the same component, the same key, the same
    promoted anchor as every public footer. A second copy of the line here is how the
    panel ends up crediting somebody else a release later.

    What is the panel's own is the frame: Filament has no `.shell-footer`, so this wrapper
    lends the line the panel's type step (`--text-xs`, the same one the top bar's brand
    name reads) and a muted colour that follows the mode. That colour is
    `var(--vakproef-muted)`: the token block in the head declares the dark value under
    `:root.dark`, which is the class Filament toggles on `<html>`, so the line darkens and
    lightens with the panel instead of staying one shade on two surfaces. No literal
    colour is written here, and the anchor keeps the brand colour's underline because the
    panel's palette is the same token the public footer uses.
--}}
<div class="vakproef-credit">
    <x-shell.credit />
</div>

<style>
    .vakproef-credit {
        padding: 1rem 1.5rem 1.5rem;
        color: var(--vakproef-muted);
        font-size: var(--text-xs);
        text-align: center;
    }

    .vakproef-credit p {
        margin: 0;
    }

    .vakproef-credit a {
        color: inherit;
        text-decoration-color: var(--vakproef-primary);
    }
</style>
