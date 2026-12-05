# 7. Per-mode tokens, a preview that is the real shell, and branding through the app

- **Status:** Accepted
- **Date:** 2026-12-03
- **Deciders:** Mark Meijerman

## Context

ADR-0006 stored one token set per instance: `bg`, `surface`, `text`, `muted` and
`border` existed once, and mode was a visitor cookie. Three things that decision
could not carry, all found by using it:

- **One set cannot be good in two modes.** `text` that reads on a white surface is
  unreadable on a near-black one. An admin who wanted a genuinely dark skin had to
  pick colours that were mediocre in both modes, and the panel offered one row of
  fields for a decision that has two halves.
- **An admin saved blind.** Choosing `bg` changed a page they were not looking at,
  and the result was a reload away — or, in the case that started this, an upload
  that appeared to save while the site kept serving the old logo, because
  `Storage::url()` pointed at a `/storage` symlink this deployment never made.
- **The panel had no language of its own.** The public shell let a learner pick
  `nl|en`; the panel was Dutch-first with Filament's vendor strings beside it, so an
  English-speaking admin read a half-translated interface with no way out.

## Decision

1. **Tokens split into shared and per-mode.** Brand colours (primary, secondary,
   accent, success, warning, danger), radius, density and the font stack are shared;
   `bg`, `surface`, `text`, `muted` and `border` exist per mode, stored as
   `per_mode` JSON beside the shared set. A brand colour *may* be overridden per mode
   in the same column; an override is stored only when the admin actually changed it
   in that mode, so editing the shared primary still reaches dark mode. The value
   object stays closed and validated (`ThemeTokens`), so nothing new can be saved
   that could not be configured.
2. **Mode is both an instance default and a visitor preference.** The instance picks
   `light`, `dark` or `system`; a visitor's explicit choice still wins, and `system`
   is followed live through `prefers-color-scheme` rather than sampled once.
3. **The preview is the real shell.** The panel renders the same Blade components
   the public site uses (`x-shell.*`, `x-theme-tokens` scoped to the preview
   element) against the *draft* tokens. There is no second renderer to drift, and
   nothing is persisted — no appearance row, no outbox message — until Save
   dispatches one `AppearanceChangeRequested`. A second preview implementation is
   the thing this rule forbids.
4. **Contrast is measured and warned about, never enforced.** Per mode, `text`,
   `muted` and borders are measured against `bg` (4.5:1 and 3:1, WCAG 2.2 AA) and a
   failing pair is named with both the ratio and the minimum. An admin may still
   save: an instance's palette sometimes has to be ugly, and a blocked save teaches
   nothing.
5. **Brand images are served by the application.** `/brand/{instance}/{file}` serves
   the renditions from the public disk with a short `max-age` (a re-upload keeps its
   filename, so `immutable` would serve the old logo for a year), a content type
   from the extension and `nosniff`. Uploads are centre-cropped to a 4:1 bar on the
   server; the browser cropper is an offer, not a requirement.
6. **Renditions are 32, 64, 96, 128 and 180 pixels.** The bar uses 128, the tab 32,
   and the apple-touch icon 180. A source smaller than a size is never upscaled —
   that rendition is simply absent, and the shell falls back to the shipped icon.
7. **The panel's language is the admin's own**, stored on `admin_users.locale` and
   applied by middleware *inside the panel's middleware list*: the panel resolves
   its navigation while it boots, so a locale set in `authMiddleware` arrives one
   render too late and the sidebar lags the page by one language.

## Consequences

- The settings page has 28 colour inputs across two tabs. The per-mode tabs are the
  only honest shape: the tokens genuinely have two values.
- `per_mode` means a repository row can hold more than one palette, so the mapper
  and the round-trip test carry the mode as a first-class dimension.
- Serving images through the app costs one PHP request per image instead of a
  static file. At these sizes (a logo, at most 524 KB) that is cheaper than a broken
  symlink, and it is where the cache headers live.
- Operators get a real language switch but no new keys: translation *overrides*
  (ADR-0005) still only change values, never create keys.
- Schema creation is still not a migration. `make schemas` verifies every schema on
  an existing volume; production gets a documented one-liner in the runbook,
  because MySQL will not create the database an app is configured to connect to.

## The learner's screens (amended 2026-12-03)

The operator's complaint was about looks, and the honest reading of it is that the
trainee area had no design at all: default Blade paragraphs, a link where a button
belongs, and a quiz that showed every question at once. Five decisions followed.

8. **One shell, one stylesheet, one set of components.** `x-shell.*` (`head`,
   `progress`, `button`, `alert`, `quiz`, `course-card`, `header`, `field`) is the
   whole design vocabulary; every learner screen is composed from it and the panel's
   appearance preview renders the same components. There is no second design system
   and no CSS framework: the components read the CSS custom properties the tokens
   emit, and the arch test refuses colour literals outside the token files.
9. **One h1 and one primary button per screen.** Every page opens with
   `x-shell.head` — the way back, the single `h1`, and the sentence under it — and
   exactly one `button--primary` is rendered per response. On a list, the course
   that is under way (or the newest certificate) carries it and the others are
   secondary, so a screen has a next step instead of three equal guesses. A
   functional test counts both per page.
10. **The quiz asks one question at a time, by enhancement.** The form is complete
    and submittable without javascript; a script hides all but the current question,
    shows "question 2 of 5" with a bar, and moves one step at a time. It never
    fetches and never writes: the answers are the same `answers[...]` fields the
    controller already accepted, so the write path is unchanged (ADR-0003).
11. **Progress is a number before it is a picture.** `x-shell.progress` renders the
    sentence ("7 of 20 lessons, a quiz after each lesson") next to a
    `role="progressbar"` with `aria-valuenow`/`aria-valuemax`. A bar alone tells a
    sighted reader "about half" and a screen-reader user nothing.
12. **The design is checked in a browser, not only in markup.** The Playwright
    journey reads a computed `--vakproef-primary` off `:root`, checks that the header
    logo actually loaded (`naturalWidth > 0`), narrows the viewport to 375 pixels and
    asserts there is no horizontal scroll, and attaches a full-page screenshot as
    test output. The fixture ships a logo, drawn in the instance's own primary
    colour, so the screenshot shows a brand rather than an empty header.

Consequences: a new learner screen starts with `x-shell.head` and has to earn any
second primary button (the test will fail); `x-shell.quiz` owns the stepper, so every
quiz and the exam behave the same; and the shell stylesheet is a place where a change
is visible to every screen at once, which is why it is one file with a narrow media
query at 40rem rather than per-page style blocks.

## The preview is a document (amended 2026-12-05)

Decision 3 said the preview is the real shell. It was, in the sense that the same Blade
components rendered it — and not in the sense that mattered: the specimen was markup
inside the settings page, so Filament's preflight, its font stack and its `:root`
variables painted a shell they do not own, the shell's own `.vp` rules painted the panel
around the block, and the "phone" the admin judged was the width of their own window. An
admin approved a palette on a page no learner ever opens.

13. **The preview has a document of its own.** `GET /beheerder/weergave-voorbeeld`
    renders the shell page and nothing else — the same `x-shell.*` components, the
    same single stylesheet, no panel around it — and the settings page embeds it in an
    `<iframe>` at 375 and at 1280 pixels. `frame-ancestors 'self'` already allowed the
    panel to frame it, so the CSP did not move. The draft reaches the frame over
    `postMessage` on every live update: no save, no extra request, no reload, and the
    panel's own page is never repainted by a draft. The sheet the frame swaps in is
    carried in the panel as text, not as markup, so the shell's rules exist in the
    admin's document only inside a frame — which is the same promise `x-theme-tokens`'
    `scope` makes for the token block, kept one level up.

Consequences: a second renderer is still forbidden, and now harder to write by accident
— the frame renders what the route returns, so a component that exists for the shell
exists for the preview; the preview's breakpoint is the browser's answer to the frame's
width rather than the admin's monitor; and a keystroke costs the same Livewire update it
already cost, because the sheet travels in the response the panel was making anyway.
