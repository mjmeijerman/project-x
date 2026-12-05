/**
 * The authoring fixes an operator hit, proved in the browser they hit them in.
 *
 * Section 1 and 2 of the spec are one test: a body is typed once with inline code in it,
 * the author switches to Visueel and sees a code span rather than literal backticks, and
 * switching back leaves the markdown byte for byte as it was. The panel is the only place
 * that does this conversion, so a PHP test alone cannot prove it survives a browser.
 *
 * Section 3 is the second test: a course that is still a draft offers the invitation
 * button, disabled, with the sentence that says what to do instead. The button is the
 * gate; the handler behind it refuses too, which the functional tests cover.
 *
 * Section 4 and 5 are the third test, the admin half: the set-password page carries the
 * eye on both fields, and saving the password walks straight into the panel on the admin
 * guard - no sign-in form in between. The trainee half runs in `journey.spec.ts`, because
 * that is where an invitation is accepted anyway.
 *
 * The setup is `make e2e`: two published courses, one live admin (`admin@markmeijerman.eu`),
 * and a seeded trainee invitation per person.
 */

import { expect, test } from './support/admin-session';

import { expectMail } from './support/mail';
import { pressAndRead } from './support/panel';
import { satisfySecondFactor } from './support/second-factor';

const ANNAS_COURSE = '/admin/courses/00000000-0000-4000-8000-00000000c001';

const MARKDOWN_FIELD = '[id="mountedActionSchema0.body_nl"]';
const MARKDOWN_BUTTON = '[id="mountedActionSchema0.body_nl_mode-markdown"]';
const VISUAL_BUTTON = '[id="mountedActionSchema0.body_nl_mode-visueel"]';

const CHOICE = 'een-heel-lang-wachtwoord';

/** The one link an admin invitation carries: the set-password page, with its 64-hex token. */
const ADMIN_INVITATION = /https?:\/\/[^\s"'<>]*\/uitnodiging-beheerder\/[0-9a-f]{64}/;

test('the editor carries the text between modes and keeps inline code a code span', async ({
  page,
}) => {
  await page.goto(ANNAS_COURSE);
  await page.getByRole('button', { name: 'Lestekst' }).click();

  const markdown = page.locator(MARKDOWN_FIELD);
  await expect(markdown).toBeVisible();

  const body = [
    '## Wat je doet',
    '',
    'Typ `php artisan migrate` in de terminal.',
    '',
    '1. Lees de opdracht',
    '2. Voer hem uit',
  ].join('\n');

  await markdown.fill(body);

  // Section 1: the text is not thrown away when the author switches how to edit it.
  await page.locator(VISUAL_BUTTON).click();

  const editor = page.locator('.fi-modal [contenteditable="true"]');
  await expect(editor).toBeVisible();

  // Section 2: the backticks became a code mark, and the panel did not print them.
  const visual = await editor.innerHTML();
  expect(visual).toContain('<code>php artisan migrate</code>');
  expect(visual).toContain('<h2');
  await expect(editor).toContainText('Wat je doet');
  await expect(editor).not.toContainText('`php artisan migrate`');

  // ... and back again: the markdown an author typed is the markdown that is stored.
  await page.locator(MARKDOWN_BUTTON).click();
  await expect(markdown).toHaveValue(body);
});

test('a draft course offers no invitation, and says on the button what it needs', async ({
  page,
}) => {
  await page.goto('/admin/courses');

  await page.getByRole('button', { name: /^Cursussen/ }).click();

  const modal = page.locator('.fi-modal');
  await modal.locator('[id$=".code"]').fill('E2E-DRAFT');
  // The title is typed once per language now, and the button says why the invitation
  // is disabled until the course is published - the same draft, in a form that can
  // actually publish it.
  await modal.locator('[id$=".title_nl"]').fill('Proefcursus');
  await modal.locator('[id$=".title_en"]').fill('Trial course');
  await modal.getByRole('button', { name: 'Verzenden' }).click();

  const row = page.locator('table tbody tr', { hasText: 'E2E-DRAFT' });
  await expect(row).toHaveCount(1);

  const invite = row.getByRole('button', { name: 'Uitnodigen voor deze cursus' });

  await expect(invite).toBeDisabled();
  await expect(invite).toHaveAttribute(
    'x-tooltip',
    /Publiceer de cursus om deelnemers uit te nodigen/,
  );
});

test('a new admin chooses a password and lands in the panel, on the admin guard', async ({
  page,
}) => {
  await page.goto('/admin/beheerders');

  await page.getByRole('button', { name: 'Nieuwe beheerder' }).click();

  const modal = page.locator('.fi-modal');
  const address = `nieuwe.beheerder.${Date.now()}@example.com`;

  // Opened before the press: only a mail that arrives after this counts, and the wait
  // for it is `mail.ts`'s deadline rather than a count of attempts.
  const invitation = await expectMail(address);

  await modal.locator('[id$=".name"]').fill('Nieuwe Beheerder');
  await modal.locator('[id$=".email"]').fill(address);

  // The panel answers before the mailbox does: a refusal in Dutch, a 500, or a row. Those
  // are read here and named, instead of arriving sixty seconds later as "Mailpit holds no
  // message" - which is what a refusal and a 500 look like from the mailbox's side.
  await pressAndRead(
    page,
    () => modal.getByRole('button', { name: 'Verzenden' }).click(),
    'uitnodiging versturen',
  );

  // Read from the page rather than from the table the panel redraws by itself: the row is
  // the end of the chain, and a journey that waits for a client-side redraw fails for a
  // reason that is not the invitation.
  await page.reload();

  await expect(page.locator('table tbody tr', { hasText: address })).toHaveCount(1);

  await page.goto(await invitation.link(ADMIN_INVITATION));

  await expect(page.getByRole('heading', { name: 'Wachtwoord kiezen' })).toBeVisible();

  // The eye is on both fields, on the page where a typo locks you out of the panel.
  await expect(page.getByRole('button', { name: 'Wachtwoord tonen' })).toHaveCount(2);

  await page.getByLabel('Wachtwoord', { exact: true }).fill(CHOICE);
  await page.getByLabel('Nog een keer').fill(CHOICE);

  await expect(page.getByText('Je account is aangemaakt. Stel daarna je 2FA in.')).toBeVisible();

  await page.getByRole('button', { name: 'Wachtwoord opslaan' }).click();

  // A brand-new admin has no second factor yet, so the panel sends them to the
  // enrolment page before it shows anything else: that is the whole of the requirement.
  await satisfySecondFactor(page);

  await expect(page).toHaveURL(/\/admin$/);
  await expect(page.getByRole('button', { name: 'Gebruikersmenu' })).toBeVisible();
});
