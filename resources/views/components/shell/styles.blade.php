{{--
    The one stylesheet of the public shell, and the reason the appearance preview can
    be trusted.

    Every public page (landing, learner shell, login, certificate) and the panel's
    preview render *these* rules, from the same tokens. There is no second renderer and
    no second stylesheet: a colour that looks one way in the preview looks that way on
    the page, because it is the same rule reading the same custom property.

    Everything lives under `.vp` so the shell can be rendered inside a page that has its
    own design system (the panel) without either of them leaking into the other.

    No colour literal anywhere: the only values here are custom properties, which is
    what keeps dark mode a property of the skin instead of a page.
--}}
@props(['tokens' => null])

<style>
    .vp, .vp * { box-sizing: border-box; }

    .vp {
        margin: 0;
        min-height: 100vh;
        background: var(--vakproef-bg);
        color: var(--vakproef-text);
        font-family: var(--vakproef-font-stack);
        -webkit-font-smoothing: antialiased;
        line-height: 1.5;
    }

    .vp.centred { display: flex; align-items: center; }
    /* The account shell (set a password, forgotten password, an admin's first login):
       the top bar across the screen, the card centred in what is left of it. The bar is a
       sibling of `main`, so these two rules replace the single centred row the shell used
       before it had one. */
    .vp.plain { display: flex; flex-direction: column; }
    .vp.plain main { display: flex; flex-direction: column; justify-content: center; flex: 1 0 auto; width: 100%; }

    .vp a { color: var(--vakproef-primary); text-underline-offset: 3px; }
    .vp header { border-bottom: 1px solid var(--vakproef-border); background: var(--vakproef-surface); }

    .vp .bar {
        display: flex;
        flex-wrap: wrap;
        gap: 1rem;
        align-items: center;
        justify-content: space-between;
        max-width: 56rem;
        margin: 0 auto;
        padding: .9rem 1.5rem;
    }

    /* The brand mark and the brand name: one rule set, shared with the panel's top bar. */
    @include('components.shell.brand-styles')

    .vp nav { display: flex; flex-wrap: wrap; gap: .35rem; align-items: center; font-size: .9rem; }
    .vp nav a[aria-current='page'] { font-weight: 600; text-decoration: none; }

    /* The way around, drawn instead of spelled: three boxes the same size as a preference
       box, so the bar is one row of squares and the words live in the tooltip. `currentColor`
       keeps them the colour of the bar in every palette, and the box an icon sits in never
       changes width, so switching language does not move the row. */
    .vp .nav-icon {
        display: grid;
        place-items: center;
        inline-size: 2.25rem;
        block-size: 2.25rem;
        padding: 0;
        border: 1px solid var(--vakproef-border);
        border-radius: calc(var(--vakproef-radius) / 2);
        background: none;
        color: var(--vakproef-muted);
        cursor: pointer;
    }
    .vp .nav-icon:hover { color: var(--vakproef-text); border-color: var(--vakproef-muted); }
    .vp .nav-icon[aria-current='page'] { color: var(--vakproef-primary); border-color: var(--vakproef-primary); }
    .vp .nav-icon [data-icon] { inline-size: 1.15rem; block-size: 1.15rem; }

    /* A mark inside a word: the external-link glyph beside "Openen" is part of the button,
       so it is sized like the text it follows and never adds a line box of its own. */
    .vp .external[data-icon] { display: inline-block; vertical-align: -.15em; inline-size: .95em; block-size: .95em; margin-inline-start: .35rem; }

    /* The two switches, as a row of fixed-size boxes.

       Each control is one square whatever it holds - a two-letter code, a sun, a moon.
       That is the whole point: a word is as wide as its word is, so the old palette
       switch ("licht", "donker", "systeem") changed the row's width when a visitor
       switched and moved everything beside it. A fixed box makes the row the same
       rectangle before and after, which is what the browser test measures. */
    .vp .prefs, .vp .preferences { display: flex; flex-wrap: wrap; gap: .35rem; align-items: center; font-size: .85rem; }
    .vp .prefs form, .vp .preferences form { display: inline-flex; margin: 0; gap: .35rem; }
    .vp .prefs-switch { display: inline-flex; align-items: center; gap: .35rem; color: var(--vakproef-muted); }

    .vp .prefs button, .vp .preferences button {
        position: relative;
        box-sizing: border-box;
        inline-size: 2.25rem;
        block-size: 2.25rem;
        padding: 0;
        display: inline-grid;
        place-items: center;
        border: 1px solid var(--vakproef-border);
        background: transparent;
        color: var(--vakproef-text);
        border-radius: calc(var(--vakproef-radius) / 2);
        font: inherit;
        font-size: .8rem;
        cursor: pointer;
    }

    /* Everything else that is a small control keeps its word and its own width: a
       sentence's button is not a square. */
    .vp .prefs a, .vp .linkish {
        border: 1px solid var(--vakproef-border);
        background: transparent;
        color: var(--vakproef-text);
        border-radius: calc(var(--vakproef-radius) / 2);
        padding: .2rem .55rem;
        font: inherit;
        font-size: .8rem;
        cursor: pointer;
        text-decoration: none;
    }

    /* Pressed is more than a colour: a second border, a heavier word and a bar under the
       glyph, so "on" survives a high-contrast scheme and a printed page. */
    .vp .prefs button[aria-pressed='true'],
    .vp .preferences button[aria-current='true'] {
        border-width: 2px;
        border-color: var(--vakproef-primary);
        color: var(--vakproef-primary);
        font-weight: 600;
    }

    .vp .prefs button[aria-pressed='true']::after {
        content: '';
        position: absolute;
        inset-inline: .5rem;
        inset-block-end: .3rem;
        block-size: 2px;
        background: currentColor;
        border-radius: 999px;
    }

    .vp .prefs button[disabled] { cursor: default; opacity: .6; }

    /* One sprite, one size. An icon is as tall as the word it stands beside and takes the
       control's colour, because the drawing is `stroke: currentColor` - which is what a
       light palette, a dark palette and an instance's own brand all reach without a
       second copy of the glyph. The hook is `data-icon`, not a class, so a control keeps
       whatever class it already had. */
    .vp [data-icon] { display: block; inline-size: 1.05rem; block-size: 1.05rem; flex: none; }
    .vp .prefs-button--icon [data-icon] { inline-size: 1.15rem; block-size: 1.15rem; }

    .vp main { max-width: 56rem; margin: 0 auto; padding: 2.5rem 1.5rem 4rem; }
    .vp main.narrow { max-width: 40rem; padding-top: 2rem; }
    .vp h1 { margin: 0 0 .35rem; font-size: 2.25rem; letter-spacing: -.02em; }
    .vp h2 { margin: 0 0 .25rem; font-size: 1.2rem; }
    .vp .lede { margin: 0 0 1.75rem; color: var(--vakproef-muted); font-size: 1.05rem; }
    .vp .meta { margin: 0; color: var(--vakproef-muted); font-size: .9rem; }
    .vp .done { color: var(--vakproef-success); font-size: .8rem; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; }

    .vp .card {
        border: 1px solid var(--vakproef-border);
        background: var(--vakproef-surface);
        border-radius: var(--vakproef-radius);
        padding: var(--vakproef-density-row) 1.5rem;
        margin-bottom: var(--vakproef-density-section);
    }

    .vp .card h2 a { text-decoration: none; }
    .vp .progress { height: .4rem; border-radius: 999px; background: var(--vakproef-border); margin: .8rem 0; overflow: hidden; }
    .vp .progress span { display: block; height: 100%; background: var(--vakproef-primary); }
    .vp .empty { padding: 2rem 1.5rem; border: 1px dashed var(--vakproef-border); border-radius: var(--vakproef-radius); color: var(--vakproef-muted); }

    .vp ol.lessons { list-style: none; margin: 0; padding: 0; }
    /* The density token, spent: a row's padding and the gap between two sections. Three
       densities are three pages, not three stored strings. */
    .vp ol.lessons li { display: flex; flex-wrap: wrap; gap: 1rem; align-items: center; justify-content: space-between; padding: var(--vakproef-density-row) 0; border-top: 1px solid var(--vakproef-border); }
    .vp ol.lessons li:first-child { border-top: 0; }
    .vp .lesson-title { font-weight: 600; }

    /* The course as a list somebody walks: one row per lesson, the row you are on marked,
       and a lesson that is not open yet as plain text with a lock - a lock is a state, not
       something to press. `nav` wants to be a row of links, so the list takes the block
       back rather than turning twenty lessons into one line. */
    /* The list folds: a twenty-lesson course would otherwise push the lesson somebody came
       for off the first screen. Native details, so there is no state to keep and nothing to
       load before it works. The summary is the position, so a closed list still answers. */
    /* The list's marker is a glyph from the sprite, not the browser's triangle and not a
       character: it points along the reading direction while the list is closed and turns
       down when it is open. */
    .vp .lesson-fold { display: block; margin-bottom: var(--vakproef-density-section); }
    .vp .lesson-fold > summary { list-style: none; display: flex; gap: .5rem; align-items: center; cursor: pointer; padding: var(--vakproef-density-row) 0; border-bottom: 1px solid var(--vakproef-border); font-weight: 600; }
    .vp .lesson-fold > summary::-webkit-details-marker { display: none; }
    .vp .lesson-fold > summary:focus-visible { outline: 3px solid var(--vakproef-accent); outline-offset: 2px; }
    .vp .fold-marker { transition: transform .15s ease; }
    .vp .lesson-fold[open] .fold-marker { transform: rotate(90deg); }
    .vp nav.lesson-index { display: block; margin-top: .75rem; }
    .vp .lesson-index ol { list-style: none; margin: 0; padding: 0; }
    .vp .lesson-index li { padding: var(--vakproef-density-row) 0; border-top: 1px solid var(--vakproef-border); }
    .vp .lesson-index li:first-child { border-top: 0; }
    .vp .index-row { display: flex; flex-wrap: wrap; gap: .25rem 1rem; align-items: baseline; }
    .vp a.index-row { text-decoration: none; }
    .vp a.index-row:hover .index-title, .vp a.index-row:focus .index-title { text-decoration: underline; }
    .vp a.index-row[aria-current='page'] .index-title { font-weight: 700; }
    .vp .index-row--locked { color: var(--vakproef-muted); }
    .vp .index-row--locked .index-title { font-weight: 400; }
    .vp .index-number { min-width: 2rem; color: var(--vakproef-muted); font-variant-numeric: tabular-nums; }
    .vp .index-title { font-weight: 600; }
    .vp .index-row .now { font-size: .8rem; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: var(--vakproef-primary); }
    /* A lesson that is not open is a lock, and a finished one is a tick: two glyphs from
       the one sprite, in the control's own colour. The words beside them say the same
       thing, so the glyph is decoration and never the message. */
    .vp .lock, .vp .check { display: inline-flex; align-items: center; color: var(--vakproef-muted); }
    .vp .lock [data-icon], .vp .check [data-icon] { inline-size: .95rem; block-size: .95rem; }
    /* Vorige and volgende at the foot of a lesson: the ends of the room, one on each side. */
    .vp nav.lesson-nav { display: flex; flex-wrap: wrap; gap: .75rem; justify-content: space-between; margin-top: var(--vakproef-density-section); }
    .vp .lesson-nav .button { text-decoration: none; }

    .vp button.primary, .vp input[type='submit'] {
        border: 1px solid var(--vakproef-primary);
        background: var(--vakproef-primary);
        color: var(--vakproef-on-primary);
        border-radius: calc(var(--vakproef-radius) / 2);
        padding: .5rem 1rem;
        font: inherit;
        font-weight: 600;
        cursor: pointer;
    }

    .vp label {
        display: block;
        margin-bottom: .35rem;
        font-size: .8rem;
        font-weight: 600;
        letter-spacing: .05em;
        text-transform: uppercase;
        color: var(--vakproef-muted);
    }

    .vp input[type='email'], .vp input[type='password'], .vp input[type='text'] {
        width: 100%;
        padding: .6rem .75rem;
        border: 1px solid var(--vakproef-border);
        border-radius: calc(var(--vakproef-radius) / 2);
        background: var(--vakproef-bg);
        color: var(--vakproef-text);
        font: inherit;
    }

    .vp .field { margin-bottom: 1.1rem; }

    /* The password reveal: an icon in the field's corner, 44x44 so a thumb hits it, and
       free of layout: the input reserves the space, so flipping the eye never moves it. */
    .vp .field-control { position: relative; }
    .vp .field-control input { padding-right: 3rem; }
    .vp .field-control .reveal {
        position: absolute;
        top: 50%;
        inset-inline-end: .25rem;
        transform: translateY(-50%);
        display: grid;
        place-items: center;
        width: 2.75rem;
        height: 2.75rem;
        padding: 0;
        border: 0;
        border-radius: calc(var(--vakproef-radius) / 2);
        background: none;
        color: var(--vakproef-muted);
        cursor: pointer;
    }
    .vp .field-control .reveal:hover { color: var(--vakproef-text); }
    .vp .field-control .reveal:focus-visible { outline: 2px solid var(--vakproef-primary); outline-offset: 2px; }
    .vp .field-control .reveal .reveal-icon { width: 20px; height: 20px; display: block; }
    .vp .field-control .reveal .reveal-eye-off { display: none; }
    .vp .field-control .reveal.is-shown .reveal-eye { display: none; }
    .vp .field-control .reveal.is-shown .reveal-eye-off { display: block; }
    .vp .note { margin: 1.5rem 0 0; font-size: .9rem; color: var(--vakproef-muted); }

    .vp .alert {
        margin: 0 0 1.5rem;
        padding: .85rem 1.1rem;
        border-left: 4px solid var(--vakproef-success);
        background: var(--vakproef-surface);
        border-radius: var(--vakproef-radius);
    }

    .vp .alert.error, .vp .danger { border-left-color: var(--vakproef-danger); }
    .vp .alert.error { color: var(--vakproef-danger); }

    /* The third tone: a warning is neither a success nor an error, and painting it red
       teaches an admin to ignore red. */
    .vp .alert.warning { border-left-color: var(--vakproef-warning); }
    .vp .alert.warning strong { color: var(--vakproef-warning); }

    .vp .label { margin: 1.5rem 0 .25rem; font-size: .8rem; letter-spacing: .1em; text-transform: uppercase; color: var(--vakproef-muted); }
    .vp .number { margin: 1.5rem 0 0; font-family: ui-monospace, "SFMono-Regular", monospace; font-size: 1.1rem; letter-spacing: .08em; }

    .vp .notice {
        margin: 2rem 0 0;
        padding: 1rem 1.25rem;
        border-left: 4px solid var(--vakproef-danger);
        background: var(--vakproef-surface);
        border-radius: var(--vakproef-radius);
    }

    .vp .notice strong { display: block; margin-bottom: .35rem; color: var(--vakproef-danger); letter-spacing: .1em; text-transform: uppercase; font-size: .8rem; }

    .vp .shell-footer { margin-top: 2.5rem; font-size: .9rem; color: var(--vakproef-muted); }
    .vp .shell-footer a { color: inherit; text-decoration-color: var(--vakproef-primary); }

    .vp .actions { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; margin-top: 1.5rem; }

    /* The landing blocks: one heading per question, and no box that says nothing. */
    .vp .impersonation {
    display: flex;
    flex-wrap: wrap;
    gap: .75rem;
    align-items: center;
    justify-content: space-between;
    margin: 0;
    padding: .75rem clamp(1rem, 4vw, 2.5rem);
    background: color-mix(in srgb, var(--vp-brand) 12%, var(--vp-surface));
    border-bottom: 1px solid var(--vp-line);
    font-size: .95rem;
}

.vp .impersonation p {
    margin: 0;
}

.vp .landing-block { margin-top: var(--vakproef-density-section); }
.vp .steps li::marker { color: var(--vakproef-secondary); font-weight: 600; }
    .vp .landing-block h2 { margin: 0 0 .5rem; font-size: .95rem; letter-spacing: .03em; text-transform: uppercase; color: var(--vakproef-muted); }
    .vp .course-list { list-style: none; margin: 0; padding: 0; display: grid; gap: .5rem; }
    .vp .course-list li { display: flex; flex-wrap: wrap; gap: .15rem 1rem; align-items: baseline; justify-content: space-between; padding: .75rem 1rem; border: 1px solid var(--vakproef-border); border-radius: calc(var(--vakproef-radius) / 2); background: var(--vakproef-surface); }
    /* How a visitor gets into a course, said on the card: the sentence that replaces the
       link that used to end at a sign-in wall. */
    .vp .course-title { font-weight: 600; }
    .vp .course-access { font-size: .85rem; color: var(--vakproef-muted); }
    .vp .steps { margin: 0; padding-left: 1.4rem; display: grid; gap: .5rem; }
    .vp .steps li { padding-left: .4rem; }

    /* The front door. One hero with the only large type on the page, one primary action,
       and the proof below it in the shell's own card rather than a new component. */
    .vp .landing-hero { padding-top: var(--vakproef-density-row); }
    .vp .landing-hero .tagline { margin: 0 0 1.25rem; color: var(--vakproef-muted); font-size: .95rem; }
    .vp .landing-hero h1 { max-width: 26ch; font-size: clamp(1.9rem, 4vw, 2.6rem); line-height: 1.15; letter-spacing: -.01em; }
    .vp .landing-hero .lede { max-width: 44ch; margin-bottom: 0; }
    .vp .landing-hero .actions { margin-top: 1.75rem; }
    .vp .landing-hero .note { margin: .85rem 0 0; max-width: 40ch; }
    .vp .landing-hero .meta { margin: .85rem 0 0; }
    .vp .landing-hero .meta a { color: var(--vakproef-primary); }

    /* The demo band, directly under the hero: the one thing on this page for a visitor
       who is not looking for a course but for a place of their own.

       The surface is `--vakproef-surface` mixed with 8% of `--vakproef-primary`, so the
       band is brand-tinted in whatever colour an admin set and dark in dark mode - both
       halves are tokens, and no colour is written here. Text on that band is
       `--vakproef-text`: the pair that the palette already guarantees at WCAG AA for body
       text (4.5:1), and an 8% tint cannot pull it under, measured at 13.32:1 in the
       shipped dark palette and 16.04:1 in the light one. The worst a brand colour can do
       is 11.25:1 (white primary on the dark surface) - still AA, so an instance that sets
       any colour keeps a readable band. The small label is `--vakproef-muted`, whose own
       pair is guaranteed at 3:1 and measures 6.49:1 there at worst, so it clears body text
       too. Full width of the content column, one padding, one radius: the same box the
       block above uses, not a second design. */
    .vp .landing-demo {
        margin-top: var(--vakproef-density-section);
        padding: calc(var(--vakproef-density-row) * 1.6) clamp(1.25rem, 4vw, 2rem);
        border: 1px solid var(--vakproef-border);
        border-radius: var(--vakproef-radius);
        background: color-mix(in srgb, var(--vakproef-primary) 8%, var(--vakproef-surface));
        color: var(--vakproef-text);
    }
    .vp .landing-demo-label { margin: 0 0 .35rem; font-size: .8rem; letter-spacing: .1em; text-transform: uppercase; color: var(--vakproef-muted); }
    /* One step above the block headings and nothing more: the hero stays the loudest type
       on the page, and this is a band, not a second front door. */
    .vp .landing-demo h2 { margin: 0 0 .5rem; font-size: 1.15rem; letter-spacing: -.005em; }
    .vp .landing-demo-body { max-width: 52ch; margin: 0 0 1.25rem; }
    .vp .landing-demo .button { min-height: 2.75rem; }
    @media (max-width: 40rem) {
        .vp .landing-demo .button { width: 100%; }
    }

    .vp .card .status { margin: 0 0 .5rem; }
    .vp .landing .card ul { margin: .5rem 0 0; padding-left: 1.1rem; display: grid; gap: .4rem; font-size: .95rem; }

    /* The sample certificate. Not the certificate page and not a picture of one: the same
       labels and the same tokens, so a brand colour or a logo moves here too. */
    .vp .sample-certificate {
        padding: calc(var(--vakproef-density-row) * 1.4) 1.5rem;
        border: 1px solid var(--vakproef-border);
        border-top: 4px solid var(--vakproef-primary);
        border-radius: var(--vakproef-radius);
        background: var(--vakproef-surface);
    }
    .vp .sample-head { display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: flex-start; justify-content: space-between; }
    .vp .sample-head .certificate-mark { margin: 0; padding-left: .6rem; border-left: 3px solid var(--vakproef-primary); font-size: .8rem; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; }
    .vp .sample-fields { margin: 1.25rem 0 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr)); gap: 1rem; }
    .vp .sample-fields > div { display: grid; gap: .15rem; }
    .vp .sample-fields dt { margin: 0; }
    .vp .sample-fields dd { margin: 0; }
    .vp .sample-number { margin: 1.25rem 0 0; display: flex; flex-wrap: wrap; gap: .15rem .75rem; align-items: baseline; }
    .vp .sample-number .number { font-size: 1.05rem; font-weight: 600; letter-spacing: .06em; }
    .vp .landing-block .note { margin: 1rem 0 0; max-width: 52ch; }

    .vp dl { margin: 2rem 0 0; display: grid; grid-template-columns: auto 1fr; gap: .35rem 1rem; font-size: .95rem; color: var(--vakproef-muted); }
    .vp dt { color: var(--vakproef-muted); }


    .vp h3 { margin: 1.5rem 0 .5rem; font-size: .95rem; letter-spacing: .03em; text-transform: uppercase; color: var(--vakproef-muted); }
    .vp ul { margin: .5rem 0; padding-left: 1.25rem; }
    .vp ul.checks { list-style: none; padding-left: 0; }
    .vp ul.checks li { padding-left: 1.4rem; position: relative; }
    /* The marker is the character itself. A doubled backslash is not a CSS escape: the
       browser printed the backslash and the four digits in front of every condition.
       Unchecked on purpose - this list is what has to become true, not a record of what
       somebody already did. */
    .vp ul.checks li::before { content: '☐'; position: absolute; left: 0; color: var(--vakproef-muted); }

    /* The lesson's own checklist. Every item is its own form, because a tick is one
       submit and one fact; the label is the hit area, so the text is clickable and not only
       the box. Without javascript the submit button is what sends it. */
    .vp fieldset.checklist { margin: 0 0 1.5rem; }
    .vp fieldset.checklist > ul { list-style: none; margin: .5rem 0 0; padding: 0; display: grid; gap: .25rem; }
    .vp fieldset.checklist form { display: flex; gap: .75rem; align-items: center; justify-content: space-between; flex-wrap: wrap; }
    .vp fieldset.checklist label { display: flex; gap: .6rem; align-items: baseline; padding: .35rem 0; cursor: pointer; font-size: .95rem; }
    .vp fieldset.checklist input[type="checkbox"] { flex: none; width: 1.1rem; height: 1.1rem; margin: 0; accent-color: var(--vakproef-primary); }
    .vp fieldset.checklist .button { padding: .25rem .75rem; font-size: .85rem; }

    /* A task list left in a lesson body is a read-out: the box shows the state the author
       wrote, and nothing on the page can tick it. Top-level items are lifted into the
       checklist above, so this only ever matches an item the author nested inside another. */
    .vp .lesson-body input[type="checkbox"] { margin: 0 .5rem 0 0; accent-color: var(--vakproef-primary); pointer-events: none; }
    .vp .lesson-body ul:has(> li > input[type="checkbox"]) { list-style: none; padding-left: 0; }
    .vp .lesson-body > :first-child { margin-top: 0; }
    .vp .lesson h2 small { margin-left: .5rem; font-weight: 400; text-transform: none; letter-spacing: 0; }
    .vp fieldset { border: 0; margin: 0 0 1rem; padding: 0; }
    .vp fieldset.question legend { padding: 0 0 .5rem; font-weight: 600; }
    .vp label.option {
        display: flex;
        gap: .6rem;
        align-items: center;
        margin: 0 0 .35rem;
        padding: .5rem .75rem;
        border: 1px solid var(--vakproef-border);
        border-radius: calc(var(--vakproef-radius) / 2);
        font-size: .95rem;
        font-weight: 400;
        letter-spacing: 0;
        text-transform: none;
        color: var(--vakproef-text);
        cursor: pointer;
    }
    .vp ol.feedback { margin: 0 0 1rem; padding-left: 1.25rem; }
    .vp ol.feedback li { margin-bottom: .75rem; }
    .vp .feedback-good strong { color: var(--vakproef-success); }
    .vp .feedback-bad strong { color: var(--vakproef-danger); }
    .vp a.primary { display: inline-block; text-decoration: none; }
    .vp a.primary:visited { color: var(--vakproef-on-primary); }

    /* The design the learner lives in. Everything below reads the tokens and nothing
       else: a card, a bar, a button and a question are the four shapes the pages are
       made of, and the panel's preview renders the same rules. */

    .vp img { max-width: 100%; height: auto; }
    .vp pre, .vp table { max-width: 100%; overflow-x: auto; }

    /* Code is a kind of text an author writes on purpose: a fenced block is a block, and
       inline code is a chip. Until now `pre` scrolled and looked like a paragraph, which
       is how a lesson taught a snippet of SQL as prose. The family is the machine's own
       mono stack - a code sample is not the brand's typeface - and every surface, border
       and radius still comes from the tokens, so dark mode needs no second rule. */
    .vp pre {
        margin: 1.25rem 0;
        padding: 1rem 1.1rem;
        border: 1px solid var(--vakproef-border);
        border-radius: var(--vakproef-radius);
        background: color-mix(in srgb, var(--vakproef-border) 16%, var(--vakproef-surface));
        color: var(--vakproef-text);
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, 'Liberation Mono', monospace;
        font-size: .9rem;
        line-height: 1.55;
        tab-size: 2;
    }
    .vp pre code { padding: 0; border: 0; background: none; font: inherit; color: inherit; }

    /* The fence's language, when the author named one: a label is cheaper than asking a
       trainee to guess whether `SELECT` is something they may type. */
    .vp pre > code[class*='language-'] { position: relative; display: block; }
    .vp pre > code[class*='language-php']::before { content: 'php'; }
    .vp pre > code[class*='language-js']::before,
    .vp pre > code[class*='language-javascript']::before { content: 'javascript'; }
    .vp pre > code[class*='language-json']::before { content: 'json'; }
    .vp pre > code[class*='language-html']::before { content: 'html'; }
    .vp pre > code[class*='language-css']::before { content: 'css'; }
    .vp pre > code[class*='language-sql']::before { content: 'sql'; }
    .vp pre > code[class*='language-bash']::before,
    .vp pre > code[class*='language-sh']::before { content: 'shell'; }
    .vp pre > code[class*='language-yaml']::before { content: 'yaml'; }
    .vp pre > code[class*='language-diff']::before { content: 'diff'; }
    .vp pre > code[class*='language-markdown']::before,
    .vp pre > code[class*='language-md']::before { content: 'markdown'; }
    .vp pre > code[class*='language-']::before {
        display: inline-block;
        margin-bottom: .6rem;
        padding: .1rem .45rem;
        border: 1px solid var(--vakproef-border);
        border-radius: calc(var(--vakproef-radius) / 2);
        background: var(--vakproef-surface);
        color: var(--vakproef-muted);
        font-family: inherit;
        font-size: .75rem;
        letter-spacing: .04em;
        text-transform: uppercase;
    }
    /* A fence with no language, or one this sheet does not label, says nothing: an empty
       chip is a smudge, and "language-rust" is the browser talking. */
    .vp pre > code:not([class*='language-php']):not([class*='language-js']):not([class*='language-javascript']):not([class*='language-json']):not([class*='language-html']):not([class*='language-css']):not([class*='language-sql']):not([class*='language-bash']):not([class*='language-sh']):not([class*='language-yaml']):not([class*='language-diff']):not([class*='language-markdown']):not([class*='language-md'])::before { display: none; }

    .vp :not(pre) > code {
        padding: .1em .38em;
        border: 1px solid var(--vakproef-border);
        border-radius: calc(var(--vakproef-radius) / 2);
        background: color-mix(in srgb, var(--vakproef-border) 20%, var(--vakproef-surface));
        color: var(--vakproef-text);
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, 'Liberation Mono', monospace;
        font-size: .9em;
        overflow-wrap: anywhere;
    }

    .vp p, .vp li, .vp h1, .vp h2, .vp h3, .vp legend, .vp .lesson-body {
        overflow-wrap: anywhere;
    }

    /* Keyboard users get the same page as everybody else: the ring is never removed,
       it is the accent colour so it stays visible on both palettes. */
    .vp :focus-visible {
        outline: 3px solid var(--vakproef-accent);
        outline-offset: 2px;
    }

    .vp .skip {
        position: absolute;
        left: -100vw;
        top: 0;
        padding: .5rem .75rem;
        background: var(--vakproef-surface);
        color: var(--vakproef-text);
        border: 1px solid var(--vakproef-border);
        border-radius: calc(var(--vakproef-radius) / 2);
        z-index: 10;
    }

    .vp .skip:focus { left: 1rem; top: .75rem; }

    .vp .page-head { margin-bottom: 1.75rem; }
    /* The head is the page's title, whatever level the document needs it at: the panel's
       preview is a page inside a page, so its head is a section heading and still has to
       look like the head of a page. */
    .vp .page-head :is(h1, h2) { margin: 0 0 .35rem; font-size: 2.25rem; letter-spacing: -.02em; }
    .vp .page-head .lede { margin-bottom: 0; }
    .vp .back { margin: 0 0 1rem; }

    .vp .button {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .5rem;
        min-height: 2.75rem;
        padding: .55rem 1.1rem;
        border: 1px solid var(--vakproef-primary);
        border-radius: calc(var(--vakproef-radius) / 2);
        background: var(--vakproef-primary);
        color: var(--vakproef-on-primary);
        font: inherit;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
    }

    .vp .button--secondary {
        border-color: var(--vakproef-border);
        background: transparent;
        color: var(--vakproef-text);
    }

    .vp .button--secondary:hover { border-color: var(--vakproef-primary); color: var(--vakproef-primary); }
    .vp .button[hidden] { display: none; }
    .vp .button:disabled { opacity: .5; cursor: not-allowed; }

    .vp .grid {
        display: grid;
        gap: 1rem;
        grid-template-columns: repeat(auto-fill, minmax(17rem, 1fr));
    }

    /* Tokens that had no shape of their own until the specimen needed one to point at:
       a badge (a state, not a button) and a small table (rows a person reads down). */
    .vp .badge {
        display: inline-block;
        padding: .15rem .55rem;
        border: 1px solid currentColor;
        border-radius: 999px;
        font-size: .78rem;
        font-weight: 600;
        letter-spacing: .04em;
        text-transform: uppercase;
    }

    .vp .badge--success { color: var(--vakproef-success); background: var(--vakproef-surface); }
    .vp .badge--warning { color: var(--vakproef-warning); background: var(--vakproef-surface); }
    .vp .badge--danger { color: var(--vakproef-danger); background: var(--vakproef-surface); }
    .vp .badge--secondary { color: var(--vakproef-secondary); background: var(--vakproef-surface); }

    .vp table.specimen-table {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid var(--vakproef-border);
        border-radius: var(--vakproef-radius);
        font-size: .95rem;
    }

    .vp table.specimen-table caption { margin-bottom: .35rem; text-align: left; }
    .vp table.specimen-table th, .vp table.specimen-table td { padding: var(--vakproef-density-row) .85rem; text-align: left; border-bottom: 1px solid var(--vakproef-border); }
    .vp table.specimen-table th { font-size: .8rem; letter-spacing: .05em; text-transform: uppercase; color: var(--vakproef-muted); }
    .vp table.specimen-table tbody tr:nth-child(even) { background: var(--vakproef-bg); }
    .vp table.specimen-table tbody tr:nth-child(odd) { background: var(--vakproef-surface); }
    .vp table.specimen-table tbody tr:last-child td { border-bottom: 0; }

    /* The specimen sheet: the page an admin reads to learn which token is which. It uses
       the shell's own classes and the shell's own tokens; nothing here is a colour. */
    .vp .specimen { padding-top: 2rem; }
    .vp .specimen-section { margin-top: var(--vakproef-density-section); }
    .vp .specimen-section:first-of-type { margin-top: 0; }
    .vp .specimen-heading { margin: 0 0 .15rem; font-size: .95rem; letter-spacing: .03em; text-transform: uppercase; color: var(--vakproef-muted); }
    .vp .specimen-shows { margin: 0 0 .75rem; font-size: .85rem; color: var(--vakproef-muted); }
    .vp .specimen-swatches { list-style: none; margin: 0; padding: 0; display: grid; gap: .35rem; }
    /* Named areas, not four children in three columns: the "where" sentence belongs
       under the name and the value, not in the chip's column on the next row. */
    .vp .specimen-swatch {
        display: grid;
        grid-template-columns: 2.25rem minmax(6rem, 9rem) 1fr;
        grid-template-areas: 'chip name value' 'chip where where';
        gap: .2rem .75rem;
        align-items: center;
        padding: .45rem 0;
        border-bottom: 1px solid var(--vakproef-border);
    }
    .vp .specimen-chip { grid-area: chip; width: 2.25rem; height: 1.5rem; border-radius: calc(var(--vakproef-radius) / 2); border: 1px solid var(--vakproef-border); display: block; }
    .vp .specimen-chip--primary { background: var(--vakproef-primary); }
    .vp .specimen-chip--secondary { background: var(--vakproef-secondary); }
    .vp .specimen-chip--accent { background: var(--vakproef-accent); }
    .vp .specimen-chip--success { background: var(--vakproef-success); }
    .vp .specimen-chip--warning { background: var(--vakproef-warning); }
    .vp .specimen-chip--danger { background: var(--vakproef-danger); }
    .vp .specimen-chip--on-primary { background: var(--vakproef-primary); color: var(--vakproef-on-primary); font-size: .7rem; font-weight: 700; line-height: 1.5rem; text-align: center; }
    .vp .specimen-chip--on-primary::after { content: 'Aa'; }
    .vp .specimen-chip--bg { background: var(--vakproef-bg); }
    .vp .specimen-chip--surface { background: var(--vakproef-surface); }
    .vp .specimen-chip--text { background: var(--vakproef-text); }
    .vp .specimen-chip--muted { background: var(--vakproef-muted); }
    .vp .specimen-chip--border { background: var(--vakproef-border); }
    .vp .specimen-name { grid-area: name; font-weight: 600; }
    .vp .specimen-value { grid-area: value; justify-self: end; font-family: ui-monospace, "SFMono-Regular", monospace; font-size: .85rem; color: var(--vakproef-muted); }
    .vp .specimen-where { grid-area: where; font-size: .88rem; color: var(--vakproef-muted); }
    .vp .specimen-badges { display: flex; flex-wrap: wrap; gap: .5rem; margin: 0 0 1rem; }
    .vp .specimen-type-display { margin: 0 0 .5rem; font-size: 1.6rem; letter-spacing: -.01em; }
    /* The focus ring, shown without asking the admin to tab into it. */
    .vp .specimen-focus input { outline: 3px solid var(--vakproef-accent); outline-offset: 2px; }

    .vp .card.current { border-color: var(--vakproef-primary); }
    .vp .card-actions { display: flex; flex-wrap: wrap; gap: .5rem; margin-top: 1rem; }
    .vp .card-head { display: flex; flex-wrap: wrap; gap: .5rem 1rem; align-items: baseline; justify-content: space-between; }
    .vp .card-head h2 { margin: 0; }

    .vp .progress-row { margin: .9rem 0; }
    .vp .progress-row .meta { margin-bottom: .35rem; }
    .vp .progress-row .progress { margin: 0; }

    .vp .lesson { scroll-margin-top: 1rem; }
    /* Checking answers lands on `#quiz`: the verdict and the questions it is about are the
       same block, and the anchor parks that block below the header instead of under it. */
    .vp .quiz-block { scroll-margin-top: 5rem; }
    .vp .quiz-block .feedback { margin-bottom: 1.5rem; }
    .vp .lesson h2 { font-size: 1.2rem; }
    .vp .lesson .meta { margin: 0; }

    /* The count stays in view while the learner scrolls twenty questions: it is the
       only thing that says how much is left. It sits above the questions on the page's
       own surface, not on a colour of its own. */
    .vp .quiz-progress {
        position: sticky;
        top: 0;
        z-index: 2;
        margin: 0 0 1.25rem;
        padding: .6rem 0;
        background: var(--vakproef-bg);
        border-bottom: 1px solid var(--vakproef-border);
    }
    .vp .quiz-progress .meta { margin-bottom: .35rem; }
    .vp .quiz-submit { margin-top: 1.5rem; }
    .vp .quiz-submit .meta { margin-bottom: .5rem; }
    .vp .quiz-submit .button { min-width: 12rem; }
    .vp .question { scroll-margin-top: 5rem; }

    /* A lesson that is not open yet: readable, but the button is not the way in. */
    .vp .card.locked { border-style: dashed; }
    .vp .card.locked .meta { margin: 0; }
    .vp .option input { accent-color: var(--vakproef-primary); margin: 0; }
    .vp .option:has(input:checked) { border-color: var(--vakproef-primary); }

    .vp .stack > * + * { margin-top: 1rem; }
    .vp .empty a { color: var(--vakproef-primary); }

    /* 375 px is the narrowest phone we support, and it is where the header, the cards
       and the actions have to fold instead of scrolling sideways. */
    @media (max-width: 40rem) {
        .vp .bar { padding: .75rem 1rem; gap: .6rem; }
        .vp main { padding: 1.5rem 1rem 3rem; }
        .vp h1, .vp .page-head :is(h1, h2) { font-size: 1.65rem; }
        .vp .lede { font-size: 1rem; }
        .vp .card { padding: var(--vakproef-density-row) 1rem; }
        .vp .specimen-swatch {
            grid-template-columns: 2.25rem 1fr;
            grid-template-areas: 'chip name' 'chip value' 'where where';
        }

        .vp .specimen-value { justify-self: start; }
        .vp .grid { grid-template-columns: 1fr; }
        .vp .actions, .vp .card-actions { gap: .5rem; }
        .vp .actions .button, .vp .quiz-submit .button { width: 100%; }
        .vp .card-actions .button { flex: 1 1 auto; }
        .vp .prefs, .vp .preferences { gap: .35rem; }
        .vp .card-head { gap: .25rem; }
        .vp .sample-fields { grid-template-columns: 1fr 1fr; gap: .75rem; }
        .vp .sample-certificate { padding: var(--vakproef-density-row) 1rem; }
    }

    /* A certificate is printed and paper is light: printing uses the light palette
       whatever the screen behind it was set to. */
    @if ($tokens !== null)
        @media print {
            .vp, .vp[data-theme='dark'], .vp [data-theme='dark'] {
@foreach ($tokens->variablesForMode('light') as $property => $value)
                {{ $property }}: {{ $value }};
@endforeach
            }
        }
    @endif
</style>
