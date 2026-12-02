# 5. Translation overrides in the shared schema

- **Status:** Accepted
- **Date:** 2026-12-02
- **Deciders:** Mark Meijerman

## Context

ADR-0004 settles that one customer gets one deployment, and that per-customer
differences come from configuration, theme data and translation files — never from
branching code. The lang files then hold the shipped Dutch and English copy, and an
instance may want to say "Cursisten" where the files say "Deelnemers". That is a
value change, not a code change, so it has to be editable by the customer's own
admin, after deployment, without a release.

The forces:

- The set of keys is a property of the code and of every test that asserts copy. A
  customer who invents a key gets a page that shows `enrollment.customers` and a bug
  nobody can reproduce, because the key is not in any file.
- A value typed into a web form is untrusted input. It ends up in page titles, table
  headers and mail subjects; it must never become markup or a template.
- The admin runs on the same server as the public site. A schema that is slow or
  unreachable must not turn the landing page into a 500.
- Whichever layer resolves a key, every call site has to benefit: Blade `__()`,
  Filament's own labels, validation messages. A second, parallel lookup used by a
  few pages would drift from the first.

## Decision

The lang files decide **which keys exist**; the database decides **what a shipped
key says** on this instance.

- `lang/{nl,en}/*.php` are the source of truth for the key set, and a test keeps the
  two locales in sync. An admin may override the value of an existing key, never
  create a key.
- Overrides live in the `translations` table on the **shared** connection (the
  schema that also holds admin users), one row per locale and key, `value` null
  meaning "no override". They are read-only to the code that renders pages; the
  panel writes them through one class.
- Resolution order, in one place (`TranslationResolver`): override row, then the
  shipped value, then the raw key. There is no English fallback beyond what the
  framework already does — a missing key is a bug and should look like one.
- The `translator` binding is decorated, not replaced at the call sites: every
  `__()` call in the application, in the panel and in the Blade shell resolves
  through the same order.
- Overrides are cached per locale under a version key; a write bumps the version,
  so one `forever()` increment invalidates every locale at once and the next
  request reads the new values.
- An empty or whitespace-only value is not an override: clearing the field in the
  panel restores the shipped copy.
- If the shared schema cannot be read, the override layer returns "no overrides"
  and the page renders the shipped copy. An override is a nicety; the shipped value
  is the contract. Nothing is cached on that path, so overrides come back as soon
  as the schema answers.

## Consequences

Easier: a customer changes wording themselves, within an hour of asking, and the
change is auditable — one row, one key, one value. Tests keep asserting the shipped
copy, because the override layer is exercised once, at its own boundary. The panel
and the public site cannot disagree about a label.

Harder: the rendering path now has a second source, so "where does this text come
from" has a three-step answer. The override table has to exist before the first
page renders well — a fresh schema syncs it from the files
(`php artisan credentia:translations:sync`), and the seeder does it for a new
instance.

## What was rejected

- **A style/HTML editor for copy.** Free-form HTML from an admin is an XSS hole; a
  key with a bounded string value is auditable. Formatting belongs in the template.
- **Keys created in the database.** The next deploy would fight the schema, and
  tests that assert copy would be asserting something the repository does not
  contain.
- **A per-page lookup helper** instead of decorating the translator. It works until
  someone uses `__()` out of habit, and then the same label reads differently on two
  pages of one instance.
- **A `translations` table per context schema.** The override is a property of the
  instance, not of a bounded context; a context schema would need the same table
  copy-pasted and a cross-schema join to read it.

We would notice this decision is wrong if customers start asking for keys we do not
ship faster than we add them, or if they ask for per-locale page structure — at that
point the copy is really content, and content wants a model of its own.
