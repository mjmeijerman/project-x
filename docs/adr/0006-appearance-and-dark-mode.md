# 6. Appearance is data, the palette is code

- **Status:** Accepted
- **Date:** 2026-12-02
- **Deciders:** Mark Meijerman
- **Amended by:** [ADR-0007](0007-per-mode-tokens-and-live-preview.md) — tokens became shared *and* per mode, mode became an instance default with a visitor override, and the logo is served by the application instead of a disk URL.

## Context

ADR-0004 says per-customer differences come from configuration, theme data and
translation files — never from branching code. Until now the "theme data" was
`THEME_*` environment variables: changing a customer's brand colour was a deploy,
and neither the panel nor the public site had a dark mode or a language switch. A
customer who asked for their own logo waited on us.

The forces:

- A colour typed into a web form is untrusted input that reaches CSS. Free-form CSS
  or HTML from an admin is an XSS hole; a hex value validated against `^#[0-9a-f]{6}$`
  is not.
- Every screen has to work in light *and* dark, in the panel and on the public site,
  including the printable certificate. A hardcoded `#fff` anywhere is a dark-mode bug
  that only appears on someone else's screen.
- Contrast is a requirement, not a taste: WCAG 2.2 asks 4.5:1 for body text and 3:1
  for large text and UI borders. It cannot be eyeballed in review, so it is asserted.
- An uploaded SVG is a document that can carry script and load external resources,
  served from the instance's own origin.
- Existing deployments must not change their look on deploy, and the appearance has
  to survive a schema that is slow or missing (the same rule as ADR-0005).

## Decision

**Two layers, one render.** Code owns the palette (`light` and `dark` token sets),
the customer owns the brand tokens (`primary`, `secondary`, `accent`, `success`,
`warning`, `danger`, `radius`, `density`, font stack, default mode, brand name and
logo). The shell renders both as CSS custom properties into `:root`, from one Blade
component used by the public pages and by the panel's head.

- The palette lives in `Palette` (Domain, `src/Shared/Domain/Theme`), and it is the
  only place a background, surface, text, muted or border colour is written. A grep
  test fails the build on a hex or `rgba()`/`hsl()` literal outside the token files.
- Brand tokens live in the `appearance` table on the **shared** connection, one row
  per instance, keyed on the instance slug — no tenancy column (ADR-0004).
  `THEME_*` stays the fallback: no row means the shipped environment values, so a
  deployment that never opens the page looks exactly as it did.
- The write path is the project's write path (ADR-0003): the panel dispatches
  `appearance.change_requested`, a listener turns it into `ApplyAppearance`, the
  `Appearance` aggregate records `appearance.changed`, and the fact lands in the
  shared outbox in the same transaction. Re-saving unchanged tokens records nothing.
- An invalid stored row never reaches CSS: the repository returns "no row" and the
  shipped tokens render. A broken skin must not 500 a page.
- The mode is a **visitor** preference, not an instance setting: a cookie
  (`vakproef_theme`) read by middleware, so the server renders the right palette
  before the first paint. With no cookie the page follows `prefers-color-scheme`.
  The panel additionally registers Filament's own dark mode, in the same two
  palettes, so the switch in the top bar and our tokens cannot disagree.
- The language switch is the same shape (`vakproef_locale` cookie plus session), and
  it applies to the public shell only: the panel keeps its own locale, because an
  admin's language is not a learner's preference. It lives in the web middleware
  group and skips `filament.*` routes for that reason.
- The logo is stored as fixed-height renditions (32, 64, 128) on the public disk
  under `brand/{instance}/`, produced by GD, never upscaled, ratio preserved,
  re-encoded so no EXIF survives, and the upload itself is deleted. PNG, JPEG and
  WebP only: **no SVG**, because it is a script carrier on our own origin.

## Consequences

Easier: a customer changes colour, logo, radius or mode from one page, in an hour,
and the change is auditable — one row, one fact event. Dark mode and contrast are
one palette change rather than a page-by-page audit, because every screen consumes
the same custom properties. Printed certificates are forced back to the light
palette with `@media print`, so paper stays readable whatever the visitor chose.

Harder: rendering now has two sources of truth for "what colour is this" — the
palette in code and the brand tokens in the database — and the tokens reach CSS, so
validation is security-relevant. GD is now an image dependency of the image. And
`appearance` must be migrated before the first page renders with saved tokens; a
fresh schema leaves it empty and the shipped values apply.

## What was rejected

- **A theme editor with free-form CSS.** Unauditable, and an XSS hole. A bounded
  token set is a data change a test can check.
- **SVG logos.** Script and external references, served from our origin.
- **localStorage only for the visitor's mode.** It picks the right palette after
  hydration, so the first paint is the wrong one; a cookie lets the server render it.
- **A separate settings table per context.** The appearance is one instance-wide
  property; three copies would disagree.
- **Storing the uploaded original next to the renditions.** It would publish an image
  with its EXIF intact and a size nobody asked for.
