/**
 * Removing an admin, proved in two browsers at once.
 *
 * The whole point of revoking rather than deleting is that it takes effect *now*, not at
 * the next sign-in: the person whose access ended has a tab open, and that tab is a
 * sign-in page on its next request. One browser cannot show that, so this test signs in
 * twice - the instance's admin in one context, a colleague who accepted an invitation in
 * the other - and revokes the colleague from the first.
 *
 * The setup is `make e2e`: one live admin (admin@markmeijerman.eu) and Mailpit, which is
 * where the colleague's invitation comes from.
 */

import { expect, test } from '@playwright/test';
import type { BrowserContext, Page } from '@playwright/test';

const MAILPIT = process.env.MAILPIT_URL ?? 'http://mailpit:8025';

const ADMIN = 'admin@markmeijerman.eu';
const ADMIN_PASSWORD = 'admin';
const CHOICE = 'een-heel-lang-wachtwoord';

type MailpitMessage = { ID: string; To: { Address: string }[] };
type MailpitBody = { Text: string; HTML: string };

async function signIn(page: Page): Promise<void> {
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

/**
 * Presses a row action by its label, whether the panel renders it inline or in the row's
 * action menu.
 */
async function pressRowAction(page: Page, address: string, label: string): Promise<void> {
  const row = page.locator('table tbody tr', { hasText: address });

  await expect(row).toHaveCount(1);

  const inline = row.getByRole('button', { name: label });

  if ((await inline.count()) > 0) {
    await inline.first().click();

    return;
  }

  await row.getByRole('button', { name: /acties|actions/i }).first().click();
  await page.locator('.fi-dropdown-panel, [role=menu]').getByRole('button', { name: label }).first().click();
}

test('a revoked admin is signed out of the tab that was already open', async ({ browser, page }) => {
  const address = `collega.${Date.now()}@example.com`;

  // The colleague's browser, kept open for the rest of the test: this is the tab whose
  // session has to end without the colleague doing anything.
  const colleagueContext: BrowserContext = await browser.newContext();
  const colleague: Page = await colleagueContext.newPage();

  await signIn(page);

  // 1. An invitation, from the panel.
  await page.goto('/admin/beheerders');
  await page.getByRole('button', { name: 'Nieuwe beheerder' }).click();

  const modal = page.locator('.fi-modal');
  await modal.locator('[id$=".name"]').fill('Collega Beheerder');
  await modal.locator('[id$=".email"]').fill(address);
  await modal.getByRole('button', { name: 'Verzenden' }).click();

  // 2. The colleague accepts it and is signed in - in their own browser.
  await colleague.goto(await newestAdminInvitation(address));
  await colleague.getByLabel('Wachtwoord', { exact: true }).fill(CHOICE);
  await colleague.getByLabel('Nog een keer').fill(CHOICE);
  await colleague.getByRole('button', { name: 'Wachtwoord opslaan' }).click();

  await expect(colleague).toHaveURL(/\/admin$/);

  // The tab works before the revocation, so what follows is the revocation and not a
  // session that never existed.
  await colleague.goto('/admin');
  await expect(colleague.getByRole('button', { name: 'Gebruikersmenu' })).toBeVisible();

  // 3. The admin revokes the colleague's access.
  await page.goto('/admin/beheerders');
  await pressRowAction(page, address, 'Toegang intrekken');

  const confirmation = page.locator('.fi-modal');
  await confirmation.getByRole('button', { name: 'Toegang intrekken' }).click();

  // The revocation has to have landed before the other tab asks again: the row leaving the
  // list is the same write, read back from the database.
  await expect(async () => {
    await page.reload();
    expect(await page.locator('table tbody tr', { hasText: address }).count()).toBe(0);
  }).toPass({ timeout: 10_000 });

  // 4. The open tab is a sign-in page on its next request, and the failed sign-in gets
  // the same sentence a wrong password gets: nothing says the account was revoked.
  await colleague.goto('/admin');
  await expect(colleague).toHaveURL(/\/admin\/login$/);

  await colleague.locator('input[type=email]').fill(address);
  await colleague.locator('input[type=password]').fill(CHOICE);
  await colleague.locator('button[type=submit]').click();

  await expect(colleague).toHaveURL(/\/admin\/login$/);

  await colleagueContext.close();
});
