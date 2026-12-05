/**
 * The second factor, the way a person meets it: after the password, before anything else.
 *
 * One journey, the e-mail method: a freshly invited trainee chooses the code by mail,
 * gets one refusal out of the way, reads the six digits out of the mailbox, sees the ten
 * recovery codes once, and lands in the shell; then, signed out, the same person signs in
 * again and the code arrives by mail instead of from an app. The app method runs in
 * `journey.spec.ts` (a trainee with a seeded key) and in `authoring.spec.ts` (a fresh
 * admin who enrols with the QR).
 *
 * The e-mail half cannot be proved anywhere but a browser: the code is generated on the
 * server, mailed, read from Mailpit, and typed back into a page that has no idea what the
 * code is. A functional test can only assert that a code was issued.
 */

import { expect, test } from '@playwright/test';

import { expectMail } from './support/mail';
import { signInAsAdmin } from './support/second-factor';

const ANNAS_COURSE = '/admin/courses/00000000-0000-4000-8000-00000000c001';

const CHOSEN = 'een-heel-lang-wachtwoord';

// A person who does not exist yet: the seeder invites anna, bram and carlijn, and this
// journey needs an account without a factor, which is exactly what an invitation leaves.
const ADDRESS = 'nieuwe.deelnemer@example.com';
const NAME = 'Nieuwe Deelnemer';

/** The one link an invitation carries: the trainee's page for it, with its 64-hex token. */
const INVITATION = /https?:\/\/[^\s"'<>]*\/uitnodiging\/[0-9a-f]{64}/;

test('a fresh trainee enrols with an e-mail code, and signs in with one', async ({ page }) => {
  await signInAsAdmin(page);

  // Invite somebody to a published course, from the row the panel offers.
  await page.goto('/admin/courses');

  const row = page.locator('table tbody tr', { hasText: 'EHBO-E2E' });

  // Every mailbox below is opened before the action that fills it, so that a mail from an
  // earlier run of this spec - the catcher outlives the database - cannot be mistaken for
  // the mail this run just sent.
  const invitation = await expectMail(ADDRESS);

  await row.getByRole('button', { name: 'Uitnodigen voor deze cursus' }).click();

  const modal = page.locator('.fi-modal');
  await modal.getByLabel('Naam van de deelnemer').fill(NAME);
  await modal.getByLabel('E-mailadres van de deelnemer').fill(ADDRESS);
  await modal.getByRole('button', { name: 'Uitnodiging versturen' }).click();

  await expect(modal).toBeHidden();

  // The invitation: choose a password, and the account exists. A fresh account has no
  // factor, so the gate sends it to the choice, not to the challenge.
  await page.goto(await invitation.link(INVITATION));

  await expect(page.getByRole('heading', { name: 'Kies je wachtwoord' })).toBeVisible();
  await page.getByLabel('Wachtwoord', { exact: true }).fill(CHOSEN);
  await page.getByLabel('Nog een keer').fill(CHOSEN);
  await page.getByRole('button', { name: 'Account aanmaken' }).click();

  await expect(page.getByRole('heading', { name: '2FA instellen' })).toBeVisible();

  // The e-mail method: the code is mailed the moment the choice is made, and the page
  // says where it went.
  const enrolmentCode = await expectMail(ADDRESS);

  await page.getByRole('button', { name: '2FA-code per e-mail gebruiken' }).click();

  await expect(page.getByText(`We hebben een 2FA-code per e-mail gestuurd naar ${ADDRESS}.`)).toBeVisible();

  // A code that is not the mailed one answers with the sentence every refusal shares,
  // and the page stays where it is: the response cannot be used to probe.
  await page.getByLabel('2FA-code', { exact: true }).fill('000000');
  await page.getByRole('button', { name: 'Bevestigen' }).click();

  await expect(page.getByText('Die 2FA-code klopt niet of is verlopen.')).toBeVisible();

  await page.getByLabel('2FA-code', { exact: true }).fill(await enrolmentCode.code());
  await page.getByRole('button', { name: 'Bevestigen' }).click();

  await expect(page.getByRole('heading', { name: 'Je herstelcodes' })).toBeVisible();
  await expect(page.locator('.recovery-codes li')).toHaveCount(10);
  await page.getByRole('button', { name: 'Ik heb ze opgeslagen' }).click();

  await expect(page).toHaveURL(/\/mijn-cursussen/);

  // Signed out, and in again: the same password, and now the step is a mailed code
  // rather than an enrolment. Nobody has to touch an app for this account.
  await page.context().clearCookies();
  await page.goto('/login');

  const signInCode = await expectMail(ADDRESS);

  await page.getByLabel('E-mailadres').fill(ADDRESS);
  await page.getByLabel('Wachtwoord', { exact: true }).fill(CHOSEN);
  await page.getByRole('button', { name: 'Inloggen' }).click();

  await expect(page.getByRole('heading', { name: '2FA', exact: true })).toBeVisible();
  await expect(page.getByText(`We hebben een 2FA-code per e-mail gestuurd naar ${ADDRESS}.`)).toBeVisible();

  await page.getByLabel('2FA-code', { exact: true }).fill(await signInCode.code());
  await page.getByRole('button', { name: 'Doorgaan' }).click();

  await expect(page).toHaveURL(/\/mijn-cursussen/);
});

test('the panel says which second factor an account has', async ({ page }) => {
  await signInAsAdmin(page);

  await page.goto('/admin/beheerders');

  const row = page.locator('table tbody tr', { hasText: 'admin@markmeijerman.eu' });

  // Set by `vakproef:dev-admin`, and readable by the operator who may have to clear it.
  // The clear action is offered on your own row too, and refuses with a sentence: the
  // last path in must not be one you can cut, and a hidden button teaches nobody why.
  await expect(row).toContainText('Authenticator-app');
  await expect(row.getByRole('button', { name: '2FA wissen' })).toBeVisible();
});
