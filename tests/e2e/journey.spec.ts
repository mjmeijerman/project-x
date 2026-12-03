/**
 * The journey the whole change is for, in a browser.
 *
 * Anna is invited to a course, chooses a password, signs in, works through the two
 * lessons, and finds her certificate on her own page once Certification has issued it.
 * Bram is invited to a different course, and the test that matters for access is that
 * Anna's course url answers 404 to him - not 403, not an empty page. Carlijn has no
 * course at all, so the shell has to say something a person can read.
 *
 * Nothing here reaches into the database or calls an endpoint directly: if the shell
 * cannot be used by clicking, the test says so. The setup (two published courses and
 * three invitations) is seeded before this runs, by `make e2e`, through the same intent
 * events the panel dispatches, and with the fixed ids `E2eSeeder` names.
 *
 * The certificate appears only after an outbox relay round, which the test stack runs
 * every second - so the last assertion waits for it instead of assuming it.
 */

import { expect, test } from '@playwright/test';

const MAILPIT = process.env.MAILPIT_URL ?? 'http://mailpit:8025';
const chosen = ['een-heel-lang', 'wachtwoord'].join('-');

const ANNA = 'anna@example.com';
const BRAM = 'bram@example.com';
const CARLIJN = 'carlijn@example.com';

const ANNAS_COURSE = '/mijn-cursussen/00000000-0000-4000-8000-00000000c001';
const BRAMS_COURSE = '/mijn-cursussen/00000000-0000-4000-8000-00000000c002';

type MailpitMessage = { ID: string; To: { Address: string }[] };
type MailpitBody = { Text: string; HTML: string };

async function newestInvitation(address: string): Promise<string> {
  for (let attempt = 0; attempt < 30; attempt++) {
    const response = await fetch(`${MAILPIT}/api/v1/messages?limit=50`);
    const body = (await response.json()) as { messages?: MailpitMessage[] };
    const message = (body.messages ?? []).find((candidate) =>
      candidate.To.some((to) => to.Address === address),
    );

    if (message !== undefined) {
      const detail = await fetch(`${MAILPIT}/api/v1/message/${message.ID}`);
      const mail = (await detail.json()) as MailpitBody;
      const match = (mail.Text || mail.HTML).match(/https?:\/\/[^\s"'<>]*\/uitnodiging\/[0-9a-f]{64}/);

      if (match !== null) {
        return match[0];
      }
    }

    await new Promise((resolve) => setTimeout(resolve, 500));
  }

  throw new Error(`No invitation for ${address} arrived in Mailpit.`);
}

/** Follows the invitation link and chooses a password. Ends on the sign-in page. */
async function acceptInvitation(page: import('@playwright/test').Page, address: string): Promise<void> {
  await page.goto(await newestInvitation(address));

  await expect(page.getByRole('heading', { name: 'Kies je wachtwoord' })).toBeVisible();

  await page.getByLabel('Wachtwoord', { exact: true }).fill(chosen);
  await page.getByLabel('Nog een keer').fill(chosen);
  await page.getByRole('button', { name: 'Account aanmaken' }).click();

  await expect(page).toHaveURL(/\/login$/);
  await expect(page.getByText('Je wachtwoord is ingesteld. Log in om verder te gaan.')).toBeVisible();
}

async function signIn(page: import('@playwright/test').Page, address: string): Promise<void> {
  await page.getByLabel('E-mailadres').fill(address);
  await page.getByLabel('Wachtwoord', { exact: true }).fill(chosen);
  await page.getByRole('button', { name: 'Inloggen' }).click();

  await expect(page.getByRole('heading', { name: 'Mijn cursussen' })).toBeVisible();
}

test('a trainee is invited, chooses a password, learns, and holds a certificate', async ({ page }) => {
  const invitation = await newestInvitation(ANNA);

  await page.goto(invitation);
  await expect(page.getByRole('heading', { name: 'Kies je wachtwoord' })).toBeVisible();
  await expect(page.getByText('Anna de Vries')).toBeVisible();

  await page.getByLabel('Wachtwoord', { exact: true }).fill(chosen);
  await page.getByLabel('Nog een keer').fill(chosen);
  await page.getByRole('button', { name: 'Account aanmaken' }).click();

  await expect(page).toHaveURL(/\/login$/);

  await signIn(page, ANNA);
  await expect(page.getByText('EHBO voor de praktijk')).toBeVisible();
  await expect(page.getByText('0 van 2 lessen')).toBeVisible();

  // The language switch is not decoration: the same page has to read as English.
  await page.getByRole('button', { name: 'EN', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'My courses' })).toBeVisible();
  await page.getByRole('button', { name: 'NL', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Mijn cursussen' })).toBeVisible();

  await page.getByRole('link', { name: 'EHBO voor de praktijk', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'EHBO voor de praktijk' })).toBeVisible();

  // A lesson ends in its own quiz, and answering it is what completes the lesson: there is
  // no "mark as done" to click past the questions. The right answer is the first option.
  for (const lesson of ['De hulpverleningsketen', 'Reanimatie bij een volwassene']) {
    const row = page.locator('section.lesson', { hasText: lesson });

    await row.getByLabel('De plek veilig maken.').check();
    await row.getByRole('button', { name: 'Antwoorden controleren' }).click();

    const answered = page.locator('section.lesson', { hasText: lesson });

    await expect(answered).toContainText('goed');
    await expect(answered).toContainText('Gedaan');
  }

  // The certificate waits for the final exam, so the journey has to pass it: the exam asks
  // the same question twice, and a pass is a score at or above the course's pass mark.
  await page.getByRole('link', { name: 'Eindtoets maken' }).click();
  await expect(page.getByRole('heading', { name: /Eindtoets$/ })).toBeVisible();

  const questions = page.locator('fieldset.question');

  for (let index = 0; index < (await questions.count()); index++) {
    await questions.nth(index).getByLabel('De plek veilig maken.').check();
  }

  await page.getByRole('button', { name: 'Antwoorden controleren' }).click();
  await expect(page.locator('p.alert', { hasText: 'Gehaald' })).toBeVisible();

  await page.getByRole('link', { name: 'Mijn certificaten' }).click();

  // Certification issues the certificate from the relayed fact event, so it arrives a
  // round later than the second lesson; the page is refreshed until it is there.
  await expect(async () => {
    await page.reload();
    await expect(page.getByText(/CERT-\d{4}-\d{6}/)).toBeVisible({ timeout: 1_000 });
  }).toPass({ timeout: 30_000 });
});

test("the second trainee reaches her own course and gets 404 on the first one's", async ({ page }) => {
  await acceptInvitation(page, BRAM);
  await signIn(page, BRAM);

  // Her own course is there, with its own lessons, and nothing of Anna's.
  await expect(page.getByText('Bedrijfshulpverlening op de werkvloer')).toBeVisible();
  await expect(page.getByText('EHBO voor de praktijk')).toHaveCount(0);

  const own = await page.goto(BRAMS_COURSE);
  expect(own?.status()).toBe(200);
  await expect(page.getByRole('heading', { name: 'Bedrijfshulpverlening op de werkvloer' })).toBeVisible();

  // The course page the first trainee uses answers 404, not 403: a stranger learns
  // nothing about a course that is not hers, not even that it exists.
  const forbidden = await page.goto(ANNAS_COURSE);
  expect(forbidden?.status()).toBe(404);
});

test('the shell reads like a sentence when there is no course, and the panel says 403', async ({ page }) => {
  await acceptInvitation(page, CARLIJN);
  await signIn(page, CARLIJN);

  await expect(
    page.getByText('Je hebt nog geen cursus. Zodra je een uitnodiging accepteert, staat je cursus hier.'),
  ).toBeVisible();

  await page.getByRole('button', { name: 'EN', exact: true }).click();
  await expect(
    page.getByText('You have no course yet. As soon as you accept an invitation, your course appears here.'),
  ).toBeVisible();

  // A trainee is not an admin, in a browser as much as in a test: the panel refuses.
  await page.goto('/admin');
  await expect(page.getByText('403')).toBeVisible();
});
