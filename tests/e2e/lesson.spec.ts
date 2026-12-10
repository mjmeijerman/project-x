/**
 * Checking your answers leaves you where you were reading.
 *
 * Anna opens the first lesson of her course, answers the question at the bottom of the
 * page, and presses "Antwoorden controleren". The verdict belongs in front of her: the
 * page may not throw her back to the top, where the lesson begins again and the answer
 * she just checked is off screen. That is the whole measure of this spec, and it is
 * measured in pixels: the scroll position before the click, and the box the feedback
 * occupies afterwards.
 *
 * The lesson list is a fold here too - a summary with the position in it, and the lessons
 * under it - but a course of two lessons shows itself open, so this journey also proves
 * that the fold does not hide the way forward on a short course.
 *
 * The setup is `make e2e`: the same seeded instance `journey.spec.ts` uses, with Anna
 * invited to "EHBO voor de praktijk" and a key already enrolled.
 */

import { expect, test } from '@playwright/test';

import { findMail } from './support/mail';
import { demoKeyFor, passSecondFactor } from './support/second-factor';

const ANNA = 'anna@example.com';
const COURSE = '/mijn-cursussen/00000000-0000-4000-8000-00000000c001';
const FIRST_LESSON = 'De hulpverleningsketen';

const ANSWER = 'De plek veilig maken.';

const chosen = ['een-heel-lang', 'wachtwoord'].join('-');

/** The one link an invitation carries: the trainee's page for it, with its 64-hex token. */
const INVITATION = /https?:\/\/[^\s"'<>]*\/uitnodiging\/[0-9a-f]{64}/;

/** One browser journey through an invitation, a lesson and a check: minutes. */
test.setTimeout(300_000);

/** The invitation link, the password, the second factor: in, at the course. */
async function arriveAtCourse(page: import('@playwright/test').Page): Promise<void> {
  // The invitation `E2eSeeder` sent before this spec started, so the newest mail that is
  // there is the one meant; `mail.ts` holds the deadline and the link assertion.
  await page.goto(await findMail(ANNA).link(INVITATION));

  await expect(page.getByRole('heading', { name: 'Kies je wachtwoord' })).toBeVisible();
  await page.getByLabel('Wachtwoord', { exact: true }).fill(chosen);
  await page.getByLabel('Nog een keer').fill(chosen);
  await page.getByRole('button', { name: 'Account aanmaken' }).click();

  await passSecondFactor(page, demoKeyFor(ANNA));

  await expect(page).toHaveURL(new RegExp(`${COURSE}$`));
}

test('checking the answers of a lesson keeps the reader where they were', async ({ page }) => {
  // A laptop, and not a tall one: the quiz has to be far enough down the page that the
  // reader has scrolled to it, otherwise "did the page jump to the top" is a question
  // nobody can answer.
  await page.setViewportSize({ width: 1000, height: 600 });

  await arriveAtCourse(page);

  // The list of lessons is a fold with the position in its summary, and a course this
  // short opens it: the way forward is visible without a press.
  const fold = page.locator('details.lesson-fold');
  await expect(fold).toHaveCount(1);
  await expect(fold.locator('summary')).toContainText('Lessen (0 van 2 afgerond)');
  expect(await fold.evaluate((element) => (element as HTMLDetailsElement).open)).toBe(true);

  await page.getByRole('link', { name: FIRST_LESSON }).click();

  await expect(page.locator('details.lesson-fold summary')).toContainText('Les 1 van 2');
  await expect(page.locator('nav.lesson-index [aria-current="page"]')).toContainText(FIRST_LESSON);

  const quiz = page.locator('[data-quiz]');
  const questions = quiz.locator('fieldset.question');
  const total = await questions.count();
  expect(total).toBeGreaterThan(0);

  for (let index = 0; index < total; index++) {
    await questions.nth(index).getByLabel(ANSWER).check();
  }

  // Read the lesson the way a person does: the quiz in front of you, the top of the page
  // long gone.
  await page.locator('#quiz').scrollIntoViewIfNeeded();
  const before = await page.evaluate(() => window.scrollY);
  expect(before).toBeGreaterThan(0);

  await quiz.locator('[data-quiz-submit] button').click();

  // The verdict, in the block it belongs to, in the viewport the reader is looking at.
  const feedback = page.locator('#quiz .feedback');
  await expect(feedback).toBeVisible();
  await expect(feedback).toContainText(`Jouw antwoord: ${ANSWER}`);

  const height = page.viewportSize()?.height ?? 0;
  const box = await feedback.boundingBox();
  expect(box).not.toBeNull();
  expect(box?.y ?? -1).toBeGreaterThanOrEqual(0);
  expect(box?.y ?? height).toBeLessThan(height);

  // The lesson is answered once. The review stays on the page and the form is gone, so a
  // second attempt cannot overwrite the verdict on the first.
  await expect(page.locator('[data-quiz]')).toHaveCount(0);

  // And the position is not the top: the page did not start again.
  const after = await page.evaluate(() => window.scrollY);
  expect(after).toBeGreaterThan(0);
  expect(Math.abs(after - before)).toBeLessThan(height);
});
