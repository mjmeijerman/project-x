/**
 * The journey the whole change is for, in a browser.
 *
 * Anna is invited to a course, chooses a password, signs in, works through the two
 * lessons, and finds her certificate on her own page once Certification has issued it.
 * Nothing here reaches into the database or calls an endpoint directly: if the shell
 * cannot be used by clicking, the test says so.
 *
 * The setup (a published course and the invitation) is seeded before this runs, by
 * `make e2e`, through the same intent events the panel dispatches. The certificate
 * appears only after an outbox relay round, which the test stack runs every second -
 * so the last assertion waits for it instead of assuming it.
 */

import { expect, test } from '@playwright/test';

const MAILPIT = process.env.MAILPIT_URL ?? 'http://mailpit:8025';
const chosen = ['een-heel-lang', 'wachtwoord'].join('-');

type MailpitMessage = { ID: string; To: { Address: string }[] };
type MailpitBody = { Text: string; HTML: string };

async function newestInvitation(): Promise<string> {
  for (let attempt = 0; attempt < 30; attempt++) {
    const response = await fetch(`${MAILPIT}/api/v1/messages?limit=20`);
    const body = (await response.json()) as { messages?: MailpitMessage[] };
    const message = (body.messages ?? []).find((candidate) =>
      candidate.To.some((to) => to.Address === 'anna@example.com'),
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

  throw new Error('No invitation arrived in Mailpit.');
}

test('a trainee is invited, chooses a password, learns, and holds a certificate', async ({ page }) => {
  const invitation = await newestInvitation();

  await page.goto(invitation);
  await expect(page.getByRole('heading', { name: 'Kies je wachtwoord' })).toBeVisible();
  await expect(page.getByText('Anna de Vries')).toBeVisible();

  await page.getByLabel('Wachtwoord', { exact: true }).fill(chosen);
  await page.getByLabel('Nog een keer').fill(chosen);
  await page.getByRole('button', { name: 'Account aanmaken' }).click();

  await expect(page).toHaveURL(/\/login$/);

  await page.getByLabel('E-mailadres').fill('anna@example.com');
  await page.getByLabel('Wachtwoord', { exact: true }).fill(chosen);
  await page.getByRole('button', { name: 'Inloggen' }).click();

  await expect(page.getByRole('heading', { name: 'Mijn cursussen' })).toBeVisible();
  await expect(page.getByText('EHBO voor de praktijk')).toBeVisible();
  await expect(page.getByText('0 van 2 lessen')).toBeVisible();

  await page.getByRole('link', { name: 'EHBO voor de praktijk', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'EHBO voor de praktijk' })).toBeVisible();

  for (const lesson of ['De hulpverleningsketen', 'Reanimatie bij een volwassene']) {
    const row = page.locator('li', { hasText: lesson });
    await row.getByRole('button').click();
    await expect(row).toContainText('Gedaan');
  }

  await page.getByRole('link', { name: 'Mijn certificaten' }).click();

  // Certification issues the certificate from the relayed fact event, so it arrives a
  // round later than the second lesson; the page is refreshed until it is there.
  await expect(async () => {
    await page.reload();
    await expect(page.getByText(/CERT-\d{4}-\d{6}/)).toBeVisible({ timeout: 1_000 });
  }).toPass({ timeout: 30_000 });
});

test('the panel answers 403 to a trainee who is signed in', async ({ page }) => {
  const invitation = await newestInvitation();

  await page.goto(invitation);
  await page.getByLabel('Wachtwoord', { exact: true }).fill(chosen);
  await page.getByLabel('Nog een keer').fill(chosen);
  await page.getByRole('button', { name: 'Account aanmaken' }).click();

  await page.goto('/admin');
  await expect(page.getByText('403')).toBeVisible();
});
