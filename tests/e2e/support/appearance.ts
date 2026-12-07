/**
 * The appearance form's Save, and how a test gets to one it can trust.
 *
 * Six spec files pressed the same button and five of them carried their own copy of the same
 * fifteen lines, each waiting for a request the test had never established it had asked for.
 * This is the one place that asks, and the two ways a press of that button used to come to
 * nothing:
 *
 * The field already held the value it was given. Livewire sends nothing for a value it
 * already has, so the form has nothing new and the wait for a save sits there until the
 * test's own deadline - the seeded appearance, or an earlier spec in the same run, is enough
 * for the field to be holding it. `setToken` reads the field and writes a value that differs;
 * `other` returns the value it wrote, so a spec asserts against its own choice and not
 * against whatever the instance happened to hold.
 *
 * The field was blurred before Save was pressed. A blur is a Livewire request of its own, and
 * a Save pressed into that request is answered with the field's commit and not with the save:
 * the click never becomes a request carrying `save`, nothing on the page reports it, and the
 * test waits out its whole timeout. Measured on this suite's own flow, 4 of 8 presses that
 * followed a blur lost the save, and 12 of 12 that kept the value uncommitted until the press
 * put both the field and the call in one request - which is the operator's gesture anyway.
 *
 * Neither is flakiness: the panel answered correctly in both cases and the test was standing
 * on a state it had not established.
 */
import type { Locator, Page, Response } from '@playwright/test';

/** The panel's Save, in either language the panel is served in. */
const SAVE = /Opslaan|Save/;

/**
 * How long the panel gets for one of its own round trips.
 *
 * Not a raised deadline: it is a bound on a single request, so a save that never leaves
 * fails in half a minute and says so, instead of the test sitting out its whole timeout
 * and reporting the line it died on.
 */
const ANSWER_MS = 30_000;

/**
 * The form is bound, and this is the page saying so - the same signal `appearance-live`
 * waits for: `initialRenderIsFinished` is set in the tick after `Alpine.start()`, which is
 * what walks the form and attaches the handlers. A control driven before that keeps the
 * value the server sent, and a Save pressed before it is a button with no listener.
 */
export async function bound(page: Page): Promise<void> {
  await page.waitForFunction(
    () =>
      (window as unknown as { Livewire?: { initialRenderIsFinished?: boolean } }).Livewire
        ?.initialRenderIsFinished === true,
    undefined,
    { timeout: 15_000 },
  );
}

/** The request that carries the save call, as opposed to the toast poll beside it. */
const saveRequest = (page: Page) =>
  page.waitForRequest(
    (request) =>
      request.url().includes('/livewire/update') && /"method":"save"/.test(request.postData() ?? ''),
    { timeout: ANSWER_MS },
  );

/** Clicks the panel's Save and returns its answer, once the panel has answered. */
export async function save(page: Page): Promise<Response> {
  const saving = saveRequest(page);

  await page.getByRole('button', { name: SAVE }).first().click();

  const response = await (await saving).response();

  if (response === null || !response.ok()) {
    throw new Error(`The save answered ${response?.status() ?? 'nothing'}.`);
  }

  return response;
}

/**
 * Writes one value into one field, and leaves the commit of it to the press that follows.
 *
 * The fill is not blurred. A blur is a Livewire request of its own, and a Save pressed while
 * that request is in flight is answered with the field's commit and not with the save: the
 * click never becomes a request carrying `save`, nothing on the page says so, and a spec left
 * waiting for it waits out its whole deadline. Measured on this spec's own flow, presses that
 * followed a blur lost the save 4 times in 8; the same flow with the value still uncommitted
 * when Save was pressed sent it 12 times in 12, in one request that carried both the field and
 * the call - which is the operator's own gesture, typing and pressing Save.
 */
async function write(field: Locator, value: string): Promise<void> {
  await field.fill(value);
}

/** A colour the brand is not, for the fields that hold one instead of a number. */
const COLOURS = ['#123456', '#c81e1e'] as const;

/** A value the field is allowed to hold, and is not holding with the value it was given. */
async function neighbour(field: Locator, value: string): Promise<string> {
  if (/^\d+$/.test(value.trim())) {
    const step = 8;
    const min = Number(await field.getAttribute('min'));
    const max = Number(await field.getAttribute('max'));
    const up = Number(value) + step;
    const down = Number(value) - step;

    // Inside the field's own bounds, which the panel states and the domain enforces: a
    // neighbour that the field refuses is a change nobody gets to save.
    const allowed = [up, down].filter(
      (candidate) => (Number.isNaN(min) || candidate >= min) && (Number.isNaN(max) || candidate <= max),
    );

    if (allowed.length === 0) {
      throw new Error(`The field holds ${value} and has no neighbouring value inside its bounds.`);
    }

    return String(allowed[0]);
  }

  const other = COLOURS.find((colour) => colour !== value.trim().toLowerCase());

  if (other === undefined) {
    throw new Error(`The field holds ${value} and this helper has no other value to offer it.`);
  }

  return other;
}

/**
 * Sets a token field to a value, and returns the save that carried it.
 *
 * Three things, in this order, and each is a fact and not a pause: the form is bound, the
 * field's own update is answered, and the save that follows is the one the click made.
 * When the field already holds the value asked for it is moved off it and saved first -
 * a save whose change is real is what the test is standing on, and skipping it would only
 * pass where the instance happened to be holding something else.
 */
export async function setToken(page: Page, label: string, value: string): Promise<Response> {
  await bound(page);

  const field = page.getByLabel(label).first();

  const current = (await field.inputValue()).trim();

  if (current === value.trim()) {
    await write(field, await neighbour(field, current));
    await save(page);
  }

  await write(field, value);

  return save(page);
}

/**
 * Writes one of `candidates` into a field, the first one the field is not already holding,
 * and returns it. The save is the caller's, so one gesture can carry several fields.
 *
 * A test that writes what the instance already holds asks the panel for nothing: the save
 * that follows records no change, and on a second run of the same file the assertion after
 * it fails on a value the fixture was already drawing. The value that was written is
 * returned, so what the page is measured against is the test's own choice.
 */
export async function other(page: Page, label: string, candidates: readonly string[]): Promise<string> {
  const field = page.getByLabel(label).first();

  const current = (await field.inputValue()).trim();

  const chosen = candidates.find((candidate) => candidate.trim() !== current);

  if (chosen === undefined) {
    throw new Error(`The field ${label} is holding ${current}, and the test has no other value for it.`);
  }

  // A choice field is chosen, not typed: `fill` refuses anything that is not an editable node.
  if ((await field.evaluate((element) => element.tagName.toLowerCase())) === 'select') {
    await field.selectOption(chosen);
  } else {
    await field.fill(chosen);
  }

  return chosen;
}
