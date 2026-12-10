/**
 * What the panel itself did, before anybody waits for a mail.
 *
 * A panel action is a Livewire POST. Three things can come back, and only one of them is
 * "the mail is on its way": a success (the new row is in the table, the toast says
 * "De uitnodiging is verstuurd."), a refusal (the domain's sentence in a danger toast), or
 * a 500 nobody in the browser reads. The invitation journey only looked at Mailpit, so all
 * three arrived as the same symptom sixty seconds later - "Mailpit holds no message for
 * ... at all" - while the panel had already said, in Dutch, exactly what had happened.
 *
 * So: press, then read the panel's answer and fail on it. The mail wait starts from a
 * confirmed action instead of from a hope, and a failed run names the reason instead of
 * the deadline it hit.
 *
 * What this does not do is wait for the panel to redraw: a table that reloads itself after
 * an action is Filament's client-side business, and it is the part that has failed in this
 * panel - an action that wrote its row still left the table as it was, and the journey sat
 * out its whole deadline looking at a page that had not changed. So the caller reloads and
 * reads the page: "the new admin is in the list" is the product's answer, and it is the
 * same sentence whether the browser redrew at once or not.
 */

import type { Page, Response } from '@playwright/test';

/**
 * How long a panel action may take. The same order as the mail wait (MAIL_WAIT_MS, 60 s):
 * a panel that has not answered in the time a mail is allowed is a fact about the panel.
 */
const ANSWER_MS = 60_000;

const POLL_MS = 200;

/**
 * How long a toast gets to appear after the action answered. It is decoration, so its
 * absence is not a failure - but a refusal is only ever readable there, and reading it
 * late is better than not reading it.
 */
const TOAST_MS = 2_000;

/**
 * The POST that runs a panel action, as opposed to the one Filament sends to pull toasts:
 * the notification component polls the same endpoint, so "a POST that was answered with a
 * 200 and did nothing at all" is what the action's own answer went unread as.
 *
 * The endpoint's path is not `/livewire/update` any more: Livewire prefixes every one of
 * its routes with a hash of `APP_KEY` (`/livewire-<hash>/update`, see
 * `EndpointResolver::prefix()`), so an invitation that the panel carried out perfectly - a
 * `mountAction` and a `callMountedAction` answered with a success toast - matched nothing
 * here and was reported as a button that never became the button. Match the shape, not the
 * hash: the hash is per installation and this test does not own it.
 */
const LIVEWIRE_UPDATE = /\/livewire-[^/]+\/update$/;

const ACTION_CALL = /call(?:Mounted|Table)?Action/;

function isActionCall(response: Response): boolean {
  if (response.request().method() !== 'POST' || !LIVEWIRE_UPDATE.test(response.url())) {
    return false;
  }

  return ACTION_CALL.test(response.request().postData() ?? '');
}

async function readToast(page: Page): Promise<{ status: string; text: string } | null> {
  const toast = page.locator('.fi-no-notification').last();

  if ((await toast.count()) === 0) {
    return null;
  }

  const classes = (await toast.getAttribute('class')) ?? '';
  const text = ((await toast.innerText().catch(() => '')) ?? '').replace(/\s+/g, ' ').trim();
  const status = ['danger', 'warning', 'success', 'info'].find((name) =>
    classes.includes(`fi-status-${name}`),
  ) ?? 'info';

  return { status, text };
}

/**
 * Presses a panel button, then reads the panel's answer: a refusal, a 500, or nothing to
 * complain about - the caller checks the page for the end of the chain.
 *
 * Throws with the panel's own words on a refusal (`danger`/`warning`) and with the status
 * line on a 5xx: a 500 is a fact about the run, not a mail that is late.
 */
export async function pressAndRead(
  page: Page,
  press: () => Promise<void>,
  action: string,
): Promise<void> {
  const answered = page.waitForResponse(isActionCall, { timeout: ANSWER_MS }).catch(() => null);

  await press();

  const response = await answered;

  if (response === null) {
    throw new Error(
      `${action}: pressing it never called a panel action within ${ANSWER_MS / 1000}s - ` +
        'the button was not the one the test thought, or it never became enabled.',
    );
  }

  if (response.status() >= 500) {
    const body = await response.text().catch(() => '');

    throw new Error(
      `${action}: the panel answered HTTP ${response.status()} instead of doing it. ` +
        `The server said: ${body.slice(0, 400) || '(an empty body)'}`,
    );
  }

  // The response settles before the toast does: Filament renders the notification from a
  // second request, so the toast gets a moment to be there at all.
  const deadline = Date.now() + TOAST_MS;

  while (Date.now() < deadline) {
    const toast = await readToast(page);

    if (toast !== null && (toast.status === 'danger' || toast.status === 'warning')) {
      throw new Error(`${action}: the action showed: ${toast.text || '(a notification with no text)'}`);
    }

    if (toast !== null) {
      return;
    }

    await page.waitForTimeout(POLL_MS);
  }
}
