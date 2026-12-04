/**
 * The tick that is a learner's own, in the browser.
 *
 * Daan is invited to a course of three lessons; the last one is a task list. He finishes
 * the first two with the button that marks a lesson done, ticks two of the three tasks on
 * the third - each tick its own form, its own submit, no javascript - and reloads: the two
 * ticks are still there, on the two sentences he ticked. Then the author adds a fourth task
 * in the panel, and it lands under the others without moving them.
 *
 * This is the spec's own measure of success and nothing else is: what a trainee sees after
 * a reload, and what happens to a tick when the text around it changes. The database and the
 * endpoints are covered elsewhere; if this page cannot be used by clicking, this test fails.
 *
 * The setup is `make e2e`: three published courses and four invitations, seeded through the
 * intent events the panel dispatches, with the ids `E2eSeeder` names.
 */

import { expect, test } from '@playwright/test';

import { demoKeyFor, satisfySecondFactor } from './support/second-factor';

const MAILPIT = process.env.MAILPIT_URL ?? 'http://mailpit:8025';

const DAAN = 'daan@example.com';
const CHECKLIST_COURSE = '/mijn-cursussen/00000000-0000-4000-8000-00000000c003';
const CHECKLIST_COURSE_TITLE = 'Veiligheid op de werkvloer';
const CHECKLIST_COURSE_ID = '00000000-0000-4000-8000-00000000c003';

const LESSON = 'Opdrachten voor de dienst';
const CHOICE = ['een-heel-lang', 'wachtwoord'].join('-');

const TASKS = ['Handschoenen aantrekken', 'De plek veilig stellen', '112 bellen'];
const ADDED = 'Situatie overdragen aan de volgende dienst';

type MailpitMessage = { ID: string; To: { Address: string }[] };
type MailpitBody = { Text: string; HTML: string };

/** One browser journey through three lessons and a panel edit: minutes, not seconds. */
test.setTimeout(300_000);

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

async function acceptInvitation(page: import('@playwright/test').Page, address: string): Promise<void> {
  await page.goto(await newestInvitation(address));

  await expect(page.getByRole('heading', { name: 'Kies je wachtwoord' })).toBeVisible();
  await page.getByLabel('Wachtwoord', { exact: true }).fill(CHOICE);
  await page.getByLabel('Nog een keer').fill(CHOICE);
  await page.getByRole('button', { name: 'Account aanmaken' }).click();

  // A fresh account has no second factor yet, so the invitation lands on the choice page
  // before the course: this spec enrols it with an app, like a person would.
  await satisfySecondFactor(page);

  // A trainee who has just enrolled lands on their course overview, not on the course the
  // invitation was for: the factor came between the invitation and the course. Open it the
  // way a person does, by its title.
  await expect(page).toHaveURL(/\/mijn-cursussen$/);

  await page.getByRole('link', { name: CHECKLIST_COURSE_TITLE }).click();

  await expect(page).toHaveURL(new RegExp(`${CHECKLIST_COURSE}$`));
}

async function signInToPanel(page: import('@playwright/test').Page): Promise<void> {
  await page.goto('/admin/login');
  await page.locator('input[type=email]').fill('admin@markmeijerman.eu');
  await page.locator('input[type=password]').fill('admin');
  await page.locator('button[type=submit]').click();

  await satisfySecondFactor(page, demoKeyFor('admin@markmeijerman.eu'));

  await page.waitForURL(/\/admin/);
}

/** The form of one task: one item, one submit, and the box the label belongs to. */
function taskForm(page: import('@playwright/test').Page, text: string): import('@playwright/test').Locator {
  return page.locator('form').filter({ has: page.getByLabel(text, { exact: true }) });
}

async function tickAndSave(page: import('@playwright/test').Page, text: string): Promise<void> {
  const form = taskForm(page, text);

  await form.getByRole('checkbox').check();
  await form.getByRole('button', { name: 'Bewaren' }).click();

  // The submit is the write: the page it lands on already shows the tick, without a
  // script and without a second request from the test.
  await expect(taskForm(page, text).getByRole('checkbox')).toBeChecked();
}

test('a learner ticks two tasks, keeps them across a reload, and a task the author adds lands under them', async ({
  page,
  browser,
}) => {
  await acceptInvitation(page, DAAN);

  // Two plain lessons, finished with the button: no quiz in between, so the checklist is
  // three clicks away from the invitation and not an exam away.
  await page.getByRole('link', { name: 'De eerste stappen' }).click();

  for (const title of ['De eerste stappen', 'De tweede stap']) {
    await expect(page.getByRole('heading', { name: title })).toBeVisible();

    await page.getByRole('button', { name: 'Markeer als gedaan' }).click();
    await expect(page.getByText('Je hebt deze les afgerond.')).toBeVisible();

    await page.getByRole('link', { name: /Volgende les/ }).click();
  }

  await expect(page.getByRole('heading', { name: LESSON })).toBeVisible();

  // The group says what it is, in the lesson's own title: a trainee who lands on the
  // middle of the page hears which lesson these boxes belong to.
  await expect(page.locator('fieldset.checklist legend')).toHaveText(LESSON);

  await expect(page.locator('fieldset.checklist input[type="checkbox"]')).toHaveCount(3);

  await tickAndSave(page, TASKS[0]);
  await tickAndSave(page, TASKS[2]);

  await page.reload();

  await expect(taskForm(page, TASKS[0]).getByRole('checkbox')).toBeChecked();
  await expect(taskForm(page, TASKS[1]).getByRole('checkbox')).not.toBeChecked();
  await expect(taskForm(page, TASKS[2]).getByRole('checkbox')).toBeChecked();

  // The author adds a fourth task in the panel, in the same lesson, under the others.
  const author = await browser.newPage();

  try {
    await signInToPanel(author);
    await author.goto(`/admin/courses/${CHECKLIST_COURSE_ID}`);
    await author.getByRole('button', { name: 'Lestekst' }).click();

    const modal = author.locator('.fi-modal');
    const select = modal.locator('select').first();

    // The options read "3. Opdrachten voor de dienst": the position, then the title as the
    // curriculum shipped it. The title is what this test knows, so the position is read -
    // once the panel has filled the list in, which is a round trip of its own.
    await expect.poll(async () => select.locator('option').count(), { timeout: 30_000 }).toBeGreaterThan(1);

    const lessons = await select.locator('option').allTextContents();
    const position = lessons.findIndex((option) => option.trim().endsWith(LESSON));

    expect(position, `no lesson "${LESSON}" in the panel: ${lessons.join(' | ')}`).toBeGreaterThan(-1);

    await select.selectOption({ index: position });

    const markdown = author.locator('[id$=".body_nl"]');
    await expect(markdown).toHaveValue(/Handschoenen aantrekken/);

    await markdown.fill(`${await markdown.inputValue()}\n- [ ] ${ADDED}`);

    await modal.getByRole('button', { name: 'Verzenden' }).click();
    await expect(modal).toBeHidden();
  } finally {
    await author.close();
  }

  await page.reload();

  // Four tasks now, in the author's order, and the two ticks are still on the two
  // sentences they were put on: an item added above or below moves nothing.
  //
  // The author's save reaches the learner's page through the catalog outbox, and the
  // instance's scheduler is what relays it - once a minute, which is the latency a
  // customer has. So this reloads until the sentence arrives, and fails if it never does.
  const boxes = page.locator('fieldset.checklist input[type="checkbox"]');

  await expect(async () => {
    await page.reload();
    await expect(boxes).toHaveCount(4);
  }).toPass({ timeout: 150_000, intervals: [2_000] });

  await expect(page.getByLabel(ADDED, { exact: true })).toBeVisible();
  await expect(taskForm(page, ADDED).getByRole('checkbox')).not.toBeChecked();
  await expect(taskForm(page, TASKS[0]).getByRole('checkbox')).toBeChecked();
  await expect(taskForm(page, TASKS[1]).getByRole('checkbox')).not.toBeChecked();
  await expect(taskForm(page, TASKS[2]).getByRole('checkbox')).toBeChecked();
});
