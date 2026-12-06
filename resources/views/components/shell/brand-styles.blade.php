{{--
    The brand's type and its mark, in one place.

    Plain CSS with no `<style>` around it, because it is included *inside* two stylesheets
    that each own the tag: the shell's (`components/shell/styles.blade.php`, which serves
    every public page and the panel's preview) and the panel's top bar
    (`filament/panel-brand-name.blade.php`). A second rule set for the admin bar is how the
    bar ended up with type of its own; there is one, and both read it.

    `.vp .logo` is in the same mark rule as the block, because the certificate prints the
    same logo above the same name: the height token has one reader, and a certificate that
    scaled it its own way would be the same defect in print.
--}}
.vp .logo,
.vp-brand-block > .logo {
    display: block;
    width: auto;
    max-height: var(--vakproef-logo-height);
    margin: 0 0 1rem;
}

/* In a block the name follows the mark directly: the two are one brand, not two items. */
.vp-brand-block > .logo { margin: 0; }

/* Logo above, name below - one block wherever it is drawn. */
.vp-brand-block {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0;
    min-width: 0;
}

/* The name: the shell's brand type, at the size of the surface it is drawn on. The panel
   sets that size (its bar has its own scale); everything that makes the name *the brand* -
   the weight, the tracking, the capitals, the rule, the colour - is here, once. */
.vp .brand,
.vp-panel-brand {
    display: block;
    margin: 0;
    padding-left: .55rem;
    border-left: 3px solid var(--vakproef-accent);
    font-family: var(--vakproef-font-stack);
    font-size: .8rem;
    font-weight: 600;
    letter-spacing: .15em;
    line-height: 1.5;
    text-transform: uppercase;
    color: var(--vakproef-primary);
    min-width: 0;
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

/* 375 px is the narrowest phone we support: the bar's brand tightens instead of wrapping. */
@media (max-width: 40rem) {
    .vp .bar .brand,
    .vp-panel-brand { font-size: .7rem; letter-spacing: .1em; }
}
