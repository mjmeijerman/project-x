# Design audit

What was walked, what was found, what changed, and what is left for a person to decide.
This document is the record of one sweep of the whole application: every screen a learner
or an admin meets, both languages, both palettes, and the five mails nobody can reload.

The sweep is not a redesign. It is the answer to four questions per screen: does it say
what it is for, can a person read it in their language, is the word or the glyph the right
one, and is every word coming from `lang/` rather than from a template.

## How the convention was decided

Three rules run through every finding below.

**A glyph is for a universal meaning; a word is for a meaning that needs saying.** The
section that follows applies that per control, and the test in
`tests/Functional/Design/RowActionConventionTest.php` fails if a table row grows a word
where an icon belongs, or an icon without a name.

**Every control is named twice**: `title` for the pointer, `aria-label` (or the words on
the control) for a screen reader, and the two are the same string, so nobody is told two
different things about one button.

**Every visible word comes from `lang/nl` or `lang/en`.** A literal is a sentence an
instance can neither translate nor override. `tests/Functional/Design/NoLiteralCopyTest.php`
reads the views, `app/Filament` and `app/Http` and fails on one.

## The control table

Applied per control, per screen; the same table decides a row action in Certificaten as
in Cursussen.

| Control | Shape | Why |
|---|---|---|
| View / open a record (`` `eye` ``) | icon only, `title` = `aria-label` | universal: one record, one detail page |
| Open a certificate in a new tab | icon only | universal: it leaves the panel, and the mark says so |
| Revoke a certificate, revoke access, withdraw a seat, delete an account, clear the second factor, resend an invitation, sign in as a participant, publish, archive, add a lesson to a course, invite a participant to a course | icon only, in the row | a row action is one cell wide; the confirmation dialogue that follows still carries the full sentence and the full verb |
| Language switch (`NL` / `EN`) | word, fixed-size box | a globe says "language", never *which* language |
| Palette switch | sun / moon / screen, icon only | the shape the whole industry uses for exactly these three |
| The primary action of a screen ("Cursus +", "Deelnemer uitnodigen", "Opslaan", "Inloggen", "Les afronden", "Volgende les") | icon + words, or words | it is the one thing the screen is for |
| Destructive confirmation submit ("Ja, cursus verlaten", "Definitief verwijderen") | words | a person must read the verb before pressing it |
| Empty-state call to action ("Bekijk je cursussen") | words | there is nothing else on the page to explain it |
| Lesson prev/next, the certificate card's "Openen", "Terug naar beheer" | words | each is a sentence about where a person goes next, not a symbol |
| Pagination, expand, close, retry | icon only | universal, and Filament's own marks |

What a screenshot now shows, side by side: Certificaten, Inschrijvingen, Deelnemers and
Cursussen all render their row actions as square icon buttons with no words in the row,
and their primary action with words in the toolbar. Before, Certificaten was icon plus
word while the other two were text links - the operator's "twee talen in dezelfde tabel".

## Screens walked

| Screen | Verdict |
|---|---|
| Landing (`/`) | Copy rewritten: it said the platform was "three bounded contexts with a green quality gate"; it now says what a visitor gets. The three steps, the two doors and the tone were already right. |
| Login, password reset request, set password | Fields, help and errors come from `lang/`; the reset page names no address (no enumeration). Copy unchanged. |
| Second factor: challenge, e-mail code, app, recovery codes, manage, choose | Copy untouched apart from `two_factor.clear_help`'s "Deze account" → "Dit account" sentence. Codes are shown as codes, with the "one time" line where it belongs. |
| Learner shell header | Three words became three named glyphs (courses, certificates, sign out); `aria-current` kept, so the page a person is on is still announced. |
| Cursussen, Cursus, Les | Progress, lock states and the lesson index read in one pass; the withdraw disclosure now says "Deze cursus verlaten" instead of "Verwijderen" - a certificate is not deleted with a seat. |
| Toets (exam) | Best score, attempts, lock and retry all say what happened and what is next. The quiz no longer scrolls the page on load; it scrolls to the unanswered question only after a submit. |
| Certificaten | The card says what it certifies, until when, and the external mark is a drawn icon instead of a typed `↗`. |
| Certificate page (public, `/certificaten/{number}`) | Print-first, no login, no index; the revoked state and the reason read as sentences. Unchanged. |
| Preferences (language, palette) | Fixed-size boxes: switching the language or the mode no longer reflows the top row. |
| Checklist of a lesson | One form per item, the label is the hit area, the legend is the lesson. Unchanged. |
| Panel: Inschrijvingen | Deelnemer by name and e-mail, cursus by title, status in words; the uuid lives in a collapsed "Voor support" block, labelled as an id and copyable. Answers *who is on which course and how far they got*. |
| Panel: Deelnemers | Name, e-mail, status, second factor, course title, invitation dates; the seat action is "Inschrijving intrekken". Answers *who has access and whether the invitation is still open*. |
| Panel: Cursussen, Vragen, Vertalingen, Medewerkers | Labels moved from literals to `panel.*` and `catalog.*`; question and answer fields are labelled by language. |
| Panel: Uitgaande berichten (outbox) | Technical by design: event names are shown as the events they are. |
| Panel: Weergave (appearance) | Reads brand, brand colours, per mode, shape; the specimen shows a real code block now that code is styled. |
| Mails (five, two parts each, two languages) | One footer sentence for the invitations, one line for the seat notice's signature (it printed as two in the text part and one in the HTML part), and no "inloggen op het beheer" jargon. |

## The textual table

Each row is one language, one string, one reason. `nl` and `en` are fixed together, so a
row usually names both.

| Where | Was | Is | Why |
|---|---|---|---|
| Landing intro (`app.intro`) | "Drie bounded contexts, één groene quality gate" | what a learner does: follow lessons, take the exam, earn a certificate | developer vocabulary on a public page |
| Landing footer (`app.health`) | "Health check" | "Status van de omgeving" / "Instance status" | same |
| Errors, 8 messages | "learner", "trainee" | "deelnemer", "participant" | one word per thing; the Dutch was already right |
| Everywhere in `lang/en` | "e-mail" | "email" | one spelling; Dutch keeps "e-mailadres" |
| Withdraw a seat | "Verwijderen" / "Remove" | "Deze cursus verlaten" / "Leave this course" | nothing is deleted; the certificate stays |
| `two_factor.clear_help` | "Deze account" | "Dit account" | wrong gender, on a security screen |
| `errors.event_chain_too_deep` | "de keten is te diep" | "probeer het opnieuw; blijft het misgaan, bel de beheerder" | an admin cannot act on a metaphor |
| `errors.relay_fact_refused` | wire vocabulary | points at the outbox page | same |
| `admin.invitation.intro` | "inloggen op het beheer" | "meteen inloggen" | "het beheer" as a place is jargon |
| `admin.set.explain` | "Daarna kun je inloggen op het beheer" | "Daarna kun je inloggen" | same sentence twice on one page |
| Three invitation footers | ":brand — verstuurd vanaf :host" | "Deze mail is verstuurd door :brand (:host)." | a dash stood in for a verb, and the mails disagreed |
| `trainee.mail.notice.signature` | "Tot ziens,\n:brand" | "Tot ziens, :brand" | the line break printed two lines in the text part, one in HTML |
| `*.expires` | "Daarna vraag je gewoon een nieuwe aan" | "Daarna kun je een nieuwe aanvragen" | filler |
| `*.ignore` | "kun je deze mail weggooien" | "je kunt deze mail negeren" | the second-factor mail already said it this way |
| `errors.email_already_in_use` | straight quotes | typographic quotes | typography, everywhere else |
| Panel literals (Learner, Course, Status, Code, Id, Enrollment, In het bestand, Override, Vraag (Nederlands)…) | literals | `panel.*`, `catalog.*` keys | an instance has to be able to translate its own panel |
| Trainee table column labels | sentence keys ("Hallo :name", "Kies je wachtwoord") | `panel.table.*` words | a sentence is not a column label - a real operator-visible defect |

Not changed, and why:

- **"Je account is zo aangemaakt; daarna vul je je tweede factor in."** It reads wrong
  ("zo", and the tense of a page that is already past). It is asserted verbatim by
  `tests/e2e/journey.spec.ts:69` and `tests/e2e/authoring.spec.ts:164`, which this sweep
  may not edit. Proposed: "Je account is aangemaakt. Daarna stel je je tweede factor in."
- **`outbox` event names in English while the surrounding page is Dutch.** They are the
  wire vocabulary an operator greps for in a log; a translated event name would break the
  trail. Recorded, not changed.
- **The seat-notice mail names no course.** "Er is een cursus voor je klaargezet" is the
  sentence, and `SeatNoticeMail` has no course title to put in it. Fixing it means a
  property on the mailable and a caller in `src/`, which is outside this sweep's files.
- **The public certificate page's date format** is `j F Y` in the visitor's language: a
  Dutch page prints "2 januari 2026", an English one "2 January 2026". Deliberate.

## The favicon's own square (defect 8)

`#40` was right to take the favicon rendition out of the logo cropper - a 4:1 frame cannot
choose a 1:1 square - and wrong to leave the favicon field with no frame at all: a mark
with a wordmark bolted on the side then arrived in the tab as a band, contained on the
brand colour. The spec asked for "its own square 1:1 crop - its own frame, its own copy,
its own previews at 16/32/96/180 px", and this is that control.

- `resources/views/filament/favicon-cropper.blade.php` is the square: its own root, its
  own copy, a 1:1 frame, and four previews drawn at 16, 32, 96 and 180 CSS pixels - at
  their own size, because "fine in a big square" says nothing about the tab.
- It hooks in the way the logo cropper does, and only there: a capture-phase `change`
  listener on the field's file input, keyed on `aria-labelledby$="icon-label"`, keeps the
  uncropped file from reaching FilePond and hands over the crop as a 512 × 512 PNG. The
  logo cropper skips the same field by the same test, so each field has exactly one owner.
- A vector is not intercepted: an SVG is drawn at every size, and cropping it would bake
  one size in. It goes to the field as it is, as `FaviconRenditions` expects.
- The stored icon can be re-shaped without finding the original: the preview block's
  "Huidige favicon bijsnijden" fetches it through the same route the pages use.
- Without JavaScript the field still uploads and the server still contains a non-square
  file on the brand colour; the help text now says so instead of describing a crop that
  was not there.

## Tests added (all in `tests/Functional/Design/`)

| Test | What it holds |
|---|---|
| `NoBareIdsTest` | both panel lists name the person and the course, carry no bare uuid in the visible text, keep the uuid on the detail page where it is labelled as one, and say on each list which question it answers |
| `RowActionConventionTest` | no text button inside a table, every icon button has an `aria-label` equal to its `title` and holds a drawn mark, and the screen's primary action keeps its words |
| `ShellNavIconsTest` | the learner shell's three ways round are drawn, named, and exactly one is `aria-current` |
| `PanelAvatarTest` | the panel draws the avatar itself: the markup holds no `ui-avatars.com` and the picture holds no fetchable URL, and the initials sit on the instance's own brand colour |
| `ShellPreferencesTest` | the language and palette switches sit inside the header on every shell - the learner's, the account shell a stranger meets from a mail, and the error page - with the active language announced |
| `CodeStylingTest` | a fenced block renders as `language-*` code, the stylesheet dresses it from tokens, and a fence nobody labelled stays plain |
| `MailPartsTest` | all five mails in both parts and both languages: no placeholder survives, both palettes are inline, every class in the body has a dark override, and the text part says the words the HTML part says |
| `FaviconCropperTest` | the favicon has its own 1:1 frame beside the logo's 4:1 one, each upload field has exactly one cropper keyed on its own label, a vector is left to the field, and the field still works without JavaScript |
| `NoLiteralCopyTest` | no user-facing literal in `resources/views`, `app/Filament`, `app/Http`; and a coverage assertion, so a scan that reads nothing cannot pass |

One browser journey is new and is the only proof a canvas can be dragged:
`tests/e2e/design.spec.ts` uploads a wide non-square PNG through the field's own input,
asserts the square cropper opens (and the logo's does not), drags it, uses the crop,
saves, and then measures the saved 32, 96 and 180 files as square and the panel's four
previews as 16, 32, 96 and 180 CSS pixels - plus the SVG path, which opens nothing.

Two existing tests changed, both upward and both recorded in their commit:

- `tests/Functional/Trainee/LearnerShellTest.php` asserted the character `↗`; it asserts
  the drawn external mark that replaced it.
- nothing else.

## Still a decision, not a silence

- **One page or two for Inschrijvingen and Deelnemers.** They now ask different questions
  and cross-reference each other. Merging them is a product decision, not a design fix -
  and it was answered below: they stay two.
- **The seat action lives on the participant row.** It belongs, by the write path, on the
  enrollment; two existing tests pin it on the participant table and this sweep may not
  edit them. Left where the tests expect it, relabelled.

## Verification pass (after #39-#56)

Twelve changes landed after the sweep merged: the panel follows its tokens without a
refresh, brand images are normalised server-side, the product says "2FA", signing out ends
at `/`, the seat mail names the course, the front door was rebuilt, and the security work
moved headers, throttles and one exit from GET to POST. So this pass is not a second
audit. It re-checks the sweep, row by row, against the code that is there now, and it asks
the two questions the sweep never asked.

### The two questions the sweep left open

| Question | Verdict | Where it is held |
|---|---|---|
| Do the language and palette controls sit in the header of every screen? | **They did not.** Every learner page, the front door, the error page and the panel's own bar carried them; the account shell did not. It had no bar at all, so `/wachtwoord-vergeten`, `/wachtwoord-herstellen/{token}` and `/uitnodiging-beheerder/{token}` offered no language and no palette. Fixed in `layouts/plain`. | `tests/Functional/Design/ShellPreferencesTest.php` asserts both switches inside `header` on the learner shell, the account shell and the error page; `tests/e2e/verify.spec.ts` asserts the same in a browser on every route, at 375 and 1280 pixels |
| Are Inschrijvingen and Deelnemers two pages? | **Two, and they stay two** - the operator's decision, recorded here so no later pass merges them. Each states which question it answers and links to the other. | `NoBareIdsTest`, third test |

### Row by row

Position is the column the sweep never checked: where a control or a word actually sits.

| Sweep's verdict | Still true? | Position |
|---|---|---|
| Row actions are square icon buttons with no words; the screen's primary action keeps its words | yes | in the row / in the toolbar above the table |
| The language switch is a word in a fixed-size box, the palette a glyph | yes | header, right-hand group, on every shell |
| The learner's three ways round are drawn glyphs with `aria-current` | yes | header, left of the preferences |
| The quiz no longer scrolls the page on load | yes - the only `scrollIntoView` left runs inside the submit handler, after a refusal | centred on the first unanswered question, on a submit nobody asked for |
| The certificate card's "Openen" is a drawn external mark | yes | in the card, under the certificate number |
| The preference boxes are fixed size, so a switch does not reflow the top bar | yes | header, both widths, no overflow measured |
| A uuid in the panel appears only in the labelled support block | yes on the lists, **no on the trainee's detail page** - fixed | the "Inschrijving" row printed the uuid as the link text; the id is in "Voor support" now |
| The panel says a state in a word | yes on participants and enrollments, **no on courses** - fixed | the Status column printed `published` |
| The five mails render in both parts, both languages, both palettes | yes | `MailPartsTest` |
| The seat-notice mail names the course | yes | subject and first sentence |
| "Dit account" in the clear-2FA copy | yes | panel, participants |
| The landing copy is the rewritten one | yes | front door, both languages |
| English and Dutch say the same thing | **no**: `errors.event_chain_too_deep` still read "Handling this event nests too deep" in English after the Dutch sentence was rewritten - fixed | the sentence an admin reads on a failed page |

### Defects found and fixed here

1. The account shell had no language or palette switch (above).
2. The trainee's detail page printed the enrollment's uuid as the text of a link called
   "Inschrijving". The link says "Inschrijving bekijken" / "View enrollment"; the id
   moved into the support block, labelled as one.
3. The English panel's navigation said "Vertalingen": `TranslationResource` returned two
   literals. Both come from `lang/` now, and `NoLiteralCopyTest` reads the `return` of a
   label method, which is the hole they fell through.
4. The course list printed the stored state (`published`) where every other table says a
   word. `panel.status.*` gained draft, published and archived.
5. Detail pages printed raw timestamps (`2026-12-05 12:38:54`) where the lists formatted
   them; both call `dateTime()` now.
6. The panel's user menu asked `ui-avatars.com` for the admin's initials on every page and
   the page's own CSP refused it: a broken image, plus a request to a third party naming
   who is signed in. `InitialsAvatarProvider` draws the initials locally in a data URI.
7. The appearance page had three `h1` - the panel's own and one per specimen. The
   preview's head is a section heading with the head's shape (`h2`), so the screen has one
   title again.

### Still open, and why

- **A 404 for an address that matches no route is rendered in the instance's default
  language.** `/bestaat-niet` answers in Dutch while `/uitnodiging/bogus` - the same view,
  reached through a route - answers in the visitor's language: for an unmatched address
  Laravel renders the error view before the `web` group runs, so `VisitorPreferences` never
  applies. The fix is a global middleware or an earlier locale in `bootstrap/app.php`,
  outside this pass's files.
- **"1 questions to go" on a one-question lesson.** Two forms of the sentence are needed
  (`trans_choice`), and `tests/e2e/journey.spec.ts:97` asserts the wrong one verbatim, so
  the fix arrives with a test edit this pass may not make.
- **Dates in the panel read "dec. 5, 2026 12:38:54" in Dutch**: month-first, with a Dutch
  month word, because that is the framework's default format. Dutch order ("5 dec. 2026")
  is one format string per column, if the operator wants it.
