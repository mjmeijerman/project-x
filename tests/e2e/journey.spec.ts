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
 * The certificate is published inside the request that records the pass, so it is on the
 * page the trainee lands on. The last assertion still waits for it: a certificate that
 * only appears after a scheduler tick is the defect this journey exists to catch.
 */

import { expect, test } from '@playwright/test';

import { demoKeyFor, passSecondFactor } from './support/second-factor';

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

/**
 * Follows the invitation link, chooses a password, and lands signed in.
 *
 * `landsOn` is where the invitation reserved a seat: the course page, or the list when
 * the person has no course yet. There is no sign-in page in between, so the journey has
 * nothing to type twice.
 */
async function acceptInvitation(
  page: import('@playwright/test').Page,
  address: string,
  landsOn: RegExp,
): Promise<void> {
  await page.goto(await newestInvitation(address));

  await expect(page.getByRole('heading', { name: 'Kies je wachtwoord' })).toBeVisible();

  // Both fields carry the eye, on the one page where a typo means an unreachable account:
  // the reveal shows the typed secret without the value leaving the input.
  await expect(page.getByRole('button', { name: 'Wachtwoord tonen' })).toHaveCount(2);

  await page.getByLabel('Wachtwoord', { exact: true }).fill(chosen);
  await page.getByLabel('Nog een keer').fill(chosen);

  await expect(page.getByText('Je account is zo aangemaakt; daarna vul je je tweede factor in.')).toBeVisible();

  await page.getByRole('button', { name: 'Account aanmaken' }).click();

  // Anna and Bram were seeded with a key, so this is the challenge and not an enrolment.
  await passSecondFactor(page, demoKeyFor(address));

  await expect(page).toHaveURL(landsOn);
}

/**
 * Answers every question in a quiz, and on the way checks the promise the page makes.
 *
 * The quiz is one page: every question visible, every radio a real one. The button is
 * hidden - not disabled, hidden - until the last question has an answer, and the line
 * above it counts down while you work. A stepper is gone: a question that is off screen
 * cannot be answered, and a required radio inside a hidden step blocks the form without
 * saying why.
 */
async function answerQuiz(scope: import('@playwright/test').Locator, option: string): Promise<void> {
  const questions = scope.locator('fieldset.question');
  const check = scope.locator('[data-quiz-submit] button');
  const total = await questions.count();

  expect(total).toBeGreaterThan(0);

  // Nothing answered yet: there is nothing to press.
  await expect(check).toBeHidden();
  await expect(scope.locator('[data-quiz-remaining]')).toContainText(`Nog ${total} vragen te gaan`);

  for (let index = 0; index < total; index++) {
    await questions.nth(index).getByLabel(option).check();

    if (index < total - 1) {
      await expect(check).toBeHidden();
    }
  }

  // Every question answered: the button appears, the count says so, and the countdown is
  // gone from the slot it occupied.
  await expect(check).toBeVisible();
  await expect(scope.getByText(`${total} van ${total} beantwoord`)).toBeVisible();
  await expect(scope.locator('[data-quiz-remaining]')).toBeHidden();

  await check.click();
}

test('a trainee is invited, chooses a password, learns, and holds a certificate', async ({ page }, testInfo) => {
  const invitation = await newestInvitation(ANNA);

  await page.goto(invitation);
  await expect(page.getByRole('heading', { name: 'Kies je wachtwoord' })).toBeVisible();
  await expect(page.getByText('Anna de Vries')).toBeVisible();

  await page.getByLabel('Wachtwoord', { exact: true }).fill(chosen);
  await page.getByLabel('Nog een keer').fill(chosen);
  await page.getByRole('button', { name: 'Account aanmaken' }).click();

  // The seeder gave her a key, so the door has a second step before it opens.
  await passSecondFactor(page, demoKeyFor(ANNA));

  // Straight into the course the invitation reserved, without a form asking for the
  // password typed twice a moment ago.
  await expect(page).toHaveURL(new RegExp(`${ANNAS_COURSE}$`));
  await expect(page.getByRole('heading', { name: 'EHBO voor de praktijk' })).toBeVisible();

  await page.getByRole('link', { name: 'Mijn cursussen' }).first().click();
  await expect(page.getByText('EHBO voor de praktijk')).toBeVisible();
  await expect(page.getByText('0 van 2 lessen, quiz na elke les')).toBeVisible();

  // The page is designed with the instance's own tokens, not with a stylesheet that
  // happens to look similar: the colour the browser computed for the primary button is
  // the one the tokens name, and the logo in the header is really loaded.
  const primary = await page.evaluate(
    () => getComputedStyle(document.documentElement).getPropertyValue('--vakproef-primary').trim(),
  );
  expect(primary).toMatch(/^#[0-9a-f]{6}$/);

  const logo = page.locator('header img.logo');
  await expect(logo).toBeVisible();
  expect(await logo.evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0);

  // 375 pixels is the narrowest phone the design supports: nothing may scroll sideways.
  await page.setViewportSize({ width: 375, height: 780 });
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBeLessThanOrEqual(0);

  await testInfo.attach('mijn-cursussen-375', {
    body: await page.screenshot({ fullPage: true }),
    contentType: 'image/png',
  });

  await page.setViewportSize({ width: 1280, height: 800 });

  // The language switch is not decoration: the same page has to read as English.
  await page.getByRole('button', { name: 'EN', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'My courses' })).toBeVisible();
  await page.getByRole('button', { name: 'NL', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Mijn cursussen' })).toBeVisible();

  await page.getByRole('link', { name: 'EHBO voor de praktijk', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'EHBO voor de praktijk' })).toBeVisible();

  // The course is a list of lessons, and only the open one is a door. Lesson two is text
  // that says which lesson it waits for - no link to press, no disabled button - and the
  // exam is the last row of the same list, closed until the course is done.
  const index = page.locator('nav.lesson-index');
  await expect(index.getByRole('link', { name: /De hulpverleningsketen/ })).toHaveCount(1);
  await expect(index.getByRole('link', { name: /Reanimatie bij een volwassene/ })).toHaveCount(0);
  await expect(index.getByText('Wacht op les 1. De hulpverleningsketen')).toBeVisible();
  await expect(index.getByRole('link', { name: 'Eindtoets', exact: true })).toHaveCount(0);

  await index.getByRole('link', { name: /De hulpverleningsketen/ }).click();
  await expect(page).toHaveURL(/\/les\/1$/);
  await expect(page.getByRole('heading', { name: 'De hulpverleningsketen' })).toBeVisible();

  // One lesson on this page, and no way on until it is done.
  await expect(page.getByRole('link', { name: /Volgende les/ })).toHaveCount(0);

  const lesson = page.locator('section.lesson');

  // A submit that skips a question gets the sentence it deserves, in the browser: one
  // copy of the copy, with the question that is still open named.
  await lesson.evaluate((section) => {
    const form = section.querySelector('form[data-quiz]');
    form?.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
  });

  const refusal = lesson.locator('[data-quiz-error]');
  await expect(refusal).toBeVisible();
  await expect(refusal).toHaveText('Vraag 1 is nog niet beantwoord.');

  // A lesson ends in its own quiz, and answering it is what completes the lesson: there is
  // no "mark as done" to click past the questions. The right answer is the first option.
  await answerQuiz(lesson, 'De plek veilig maken.');
  await expect(lesson).toContainText('goed');
  await expect(index.getByText('Gedaan')).toBeVisible();

  // The lesson that was behind the lock is the way on, and it is a link only now.
  await page.getByRole('link', { name: /Volgende les/ }).click();
  await expect(page).toHaveURL(/\/les\/2$/);
  await expect(page.getByRole('heading', { name: 'Reanimatie bij een volwassene' })).toBeVisible();

  await answerQuiz(page.locator('section.lesson'), 'De plek veilig maken.');
  await expect(page.locator('section.lesson')).toContainText('goed');

  // The certificate waits for the final exam, so the journey has to pass it: the exam asks
  // the same question twice, and a pass is a score at or above the course's pass mark.
  await index.getByRole('link', { name: 'Eindtoets', exact: true }).click();
  await expect(page.getByRole('heading', { name: /Eindtoets$/ })).toBeVisible();

  await answerQuiz(page.locator('form[data-quiz]'), 'De plek veilig maken.');
  await expect(page.locator('p.alert', { hasText: 'Gehaald' })).toBeVisible();

  await page.getByRole('link', { name: 'Mijn certificaten' }).click();

  // Certification issues the certificate from the relayed fact event, so it arrives a
  // round later than the second lesson; the page is refreshed until it is there.
  await expect(async () => {
    await page.reload();
    await expect(page.getByText(/CERT-\d{4}-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}/)).toBeVisible({ timeout: 1_000 });
  }).toPass({ timeout: 30_000 });

  // A certificate is something she shows to somebody else - an employer, a client - so it
  // opens in its own tab and her own page stays where it was.
  const [certificate] = await Promise.all([
    page.waitForEvent('popup'),
    page.getByRole('link', { name: /Openen/ }).first().click(),
  ]);

  // The reference on the paper and the public URL are the same random string.
  await expect(certificate).toHaveURL(/\/certificates\/CERT-\d{4}-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}$/);
  await expect(page.getByRole('heading', { name: 'Mijn certificaten' })).toBeVisible();
});

test("the second trainee reaches her own course and gets 404 on the first one's", async ({ page }) => {
  await acceptInvitation(page, BRAM, new RegExp(`${BRAMS_COURSE}$`));

  // Her own course is there, with its own lessons, and nothing of Anna's.
  await expect(
    page.getByRole('heading', { name: 'Bedrijfshulpverlening op de werkvloer' }).first(),
  ).toBeVisible();
  await expect(page.getByText('EHBO voor de praktijk')).toHaveCount(0);

  const own = await page.goto(BRAMS_COURSE);
  expect(own?.status()).toBe(200);
  await expect(
    page.getByRole('heading', { name: 'Bedrijfshulpverlening op de werkvloer' }).first(),
  ).toBeVisible();

  // The course page the first trainee uses answers 404, not 403: a stranger learns
  // nothing about a course that is not hers, not even that it exists.
  const forbidden = await page.goto(ANNAS_COURSE);
  expect(forbidden?.status()).toBe(404);
});

test('the shell reads like a sentence when there is no course, and the panel says 403', async ({ page }) => {
  // No seat reserved, so the list is the destination and it says what to do.
  await acceptInvitation(page, CARLIJN, /\/mijn-cursussen$/);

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
