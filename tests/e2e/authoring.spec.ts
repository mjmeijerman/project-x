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

import { expect, test } from '@playwright/test';

const MAILPIT = process.env.MAILPIT_URL ?? 'http://mailpit:8025';

const ADMIN = 'admin@markmeijerman.eu';
const ADMIN_PASSWORD = 'admin';

const ANNAS_COURSE = '/admin/courses/00000000-0000-4000-8000-00000000c001';

const MARKDOWN_FIELD = '[id="mountedActionSchema0.body_nl"]';
const MARKDOWN_BUTTON = '[id="mountedActionSchema0.body_nl_mode-markdown"]';
const VISUAL_BUTTON = '[id="mountedActionSchema0.body_nl_mode-visueel"]';

const CHOICE = 'een-heel-lang-wachtwoord';

type MailpitMessage = { ID: string; To: { Address: string }[] };
type MailpitBody = { Text: string; HTML: string };

async function signIn(page: import('@playwright/test').Page): Promise<void> {
  await page.goto('/admin/login');

  await page.locator('input[type=email]').fill(ADMIN);
  await page.locator('input[type=password]').fill(ADMIN_PASSWORD);
  await page.locator('button[type=submit]').click();

  await page.waitForURL(/\/admin$/);
}

async function newestAdminInvitation(address: string): Promise<string> {
  for (let attempt = 0; attempt < 30; attempt++) {
    const response = await fetch(`${MAILPIT}/api/v1/messages?limit=50`);
    const body = (await response.json()) as { messages?: MailpitMessage[] };
    const message = (body.messages ?? []).find((candidate) =>
      candidate.To.some((to) => to.Address === address),
    );

    if (message !== undefined) {
      const detail = await fetch(`${MAILPIT}/api/v1/message/${message.ID}`);
      const mail = (await detail.json()) as MailpitBody;
      const match = (mail.Text || mail.HTML).match(
        /https?:\/\/[^\s"'<>]*\/uitnodiging-beheerder\/[0-9a-f]{64}/,
      );

      if (match !== null) {
        return match[0];
      }
    }

    await new Promise((resolve) => setTimeout(resolve, 500));
  }

  throw new Error(`No admin invitation for ${address} arrived in Mailpit.`);
}

test('the editor carries the text between modes and keeps inline code a code span', async ({
  page,
}) => {
  await signIn(page);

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
  await signIn(page);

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
  await signIn(page);

  await page.goto('/admin/beheerders');

  await page.getByRole('button', { name: 'Nieuwe beheerder' }).click();

  const modal = page.locator('.fi-modal');
  const address = `nieuwe.beheerder.${Date.now()}@example.com`;

  await modal.locator('[id$=".name"]').fill('Nieuwe Beheerder');
  await modal.locator('[id$=".email"]').fill(address);
  await modal.getByRole('button', { name: 'Verzenden' }).click();

  await page.goto(await newestAdminInvitation(address));

  await expect(page.getByRole('heading', { name: 'Wachtwoord kiezen' })).toBeVisible();

  // The eye is on both fields, on the page where a typo locks you out of the panel.
  await expect(page.getByRole('button', { name: 'Wachtwoord tonen' })).toHaveCount(2);

  await page.getByLabel('Wachtwoord', { exact: true }).fill(CHOICE);
  await page.getByLabel('Nog een keer').fill(CHOICE);

  await expect(page.getByText('Je bent direct ingelogd op het beheer.')).toBeVisible();

  await page.getByRole('button', { name: 'Wachtwoord opslaan' }).click();

  // No sign-in page in between: the password saves, the session regenerates, and the
  // panel is right there.
  await expect(page).toHaveURL(/\/admin$/);
  await expect(page.getByRole('button', { name: 'Gebruikersmenu' })).toBeVisible();
});
