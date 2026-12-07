/**
 * The appearance form's Save, and how a test gets to one it can trust.
 *
 * Six spec files pressed the same button and five of them carried their own copy of the same
 * fifteen lines, each waiting for a request the test had never established it had asked for.
 * This is the one place that asks, and the three ways a press of that button used to come to
 * nothing:
 *
 * The field already held the value it was given. Livewire sends nothing for a value it
 * already has, so the form has nothing new and the wait for a save sits there until the
 * test's own deadline - the seeded appearance, or an earlier spec in the same run, is enough
 * for the field to be holding it. `setToken` reads the field and writes a value that differs;
 * `other` returns the value it wrote, so a spec asserts against its own choice and not
 * against whatever the instance happened to hold.
 *
 * The field was blurred before Save was pressed. A blur is a Livewire request of its own:
 * measured on this suite's own flow, 4 of 8 presses that followed a blur lost the save, while
 * 12 of 12 that kept the value uncommitted until the press sent field and call together -
 * which is the operator's gesture anyway, typing and pressing Save. So `write` fills and does
 * not blur.
 *
 * The press arrived while the panel was still answering a call of its own. Livewire buffers a
 * call made during a request into the next one, and applies the response of a finished call -
 * a morph that replaces the very button that was clicked - in the tick after it settles. A
 * press landing in either window is a click on a node that has no handler yet, or one whose
 * call is carried by somebody else's request: nothing on the page reports it, and a wait for
 * a request of its own shape sits there until the test's deadline. `save` therefore waits for
 * the panel to be idle before it presses.
 *
 * What `save` stands on is the panel's own account of the call, not the bytes on the wire:
 * `Livewire.hook('commit')` reports every call the page makes, with the panel's answer when
 * it arrives. That account cannot be absent for a press that lands (every press becomes a
 * call, whatever encoding it is sent in, and a buffered call is reported too) and it cannot be
 * confused with the toast poll beside it. `persisted` is the second receipt, for the specs
 * whose flow can afford it: a hard reload, and the field as the server renders it.
 */
import type { Locator, Page } from '@playwright/test';

/** The panel's Save, in either language the panel is served in. */
const SAVE = /Opslaan|Save/;

/** The call behind that button. Uploads arrive as `_startUpload` and `_finishUpload`. */
const SAVE_CALL = 'save';

/**
 * How long the panel gets for one of its own round trips.
 *
 * Not a raised deadline: it is a bound on a single request, so a save that never leaves
 * fails in half a minute and says so, instead of the test sitting out its whole timeout
 * and reporting the line it died on.
 */
const ANSWER_MS = 30_000;

/** Where the page keeps its account of the calls it made, in the browser. */
const LEDGER = '__vakproefPanelCalls';

/** One call the page made to the panel, and what came back. */
export interface Call {
  calls: string[];
  settled: boolean;
  status: number | null;
  ok: boolean;
}

/**
 * Puts the account in place on the page in front of us.
 *
 * Idempotent per document, and therefore once per navigation: a spec that reloads and then
 * saves again gets a fresh account on the fresh document.
 */
async function observe(page: Page): Promise<void> {
  await page.evaluate((key) => {
    const scope = window as unknown as {
      Livewire?: { hook: (name: string, callback: (payload: unknown) => void) => void };
      [ledger: string]: unknown;
    };

    if (scope[key] !== undefined) {
      return;
    }

    const calls: Call[] = [];
    scope[key] = calls;

    scope.Livewire?.hook('commit', (payload) => {
      const commit = payload as {
        commit?: { calls?: { method?: string }[] };
        succeed?: (callback: (response?: { status?: number } | null) => void) => void;
        fail?: (callback: (response?: { status?: number } | null) => void) => void;
      };

      const record: Call = {
        calls: (commit.commit?.calls ?? []).map((call) => call.method ?? '?'),
        settled: false,
        status: null,
        ok: false,
      };

      calls.push(record);

      commit.succeed?.((response) => {
        record.settled = true;
        record.status = response?.status ?? 200;
        record.ok = true;
      });

      commit.fail?.((response) => {
        record.settled = true;
        record.status = response?.status ?? null;
        record.ok = false;
      });
    });
  }, LEDGER);
}

/** The page's account, as it stands. */
const ledger = (page: Page): Promise<Call[]> =>
  page.evaluate((key) => ((window as unknown as Record<string, Call[]>)[key] ?? []) as Call[], LEDGER);

/** The account in one line, for the error a test reports instead of a bare timeout. */
async function timeline(page: Page): Promise<string> {
  const calls = await ledger(page).catch(() => [] as Call[]);

  if (calls.length === 0) {
    return 'the page had made no call at all';
  }

  return calls
    .map((call) => {
      const named = call.calls.join('+') || '(no call)';
      const answer = call.settled
        ? call.ok
          ? `answered ${call.status}`
          : `failed ${call.status ?? 'without a status'}`
        : 'still in flight';

      return `${named} ${answer}`;
    })
    .join('; ');
}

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

  await observe(page);
}

/**
 * Waits until the panel has answered every call it was given.
 *
 * A press made into a call that is still in flight is a press Livewire buffers into that
 * call's request: the save then has no request of its own, and the response of the call it
 * rode on is applied afterwards, replacing the button that was pressed. Both are the panel
 * behaving, and both are the test pressing at a moment it had not established.
 */
async function idle(page: Page): Promise<void> {
  await page
    .waitForFunction(
      (key) => {
        const calls = (window as unknown as Record<string, { settled: boolean }[]>)[key];

        return calls === undefined || calls.every((call) => call.settled);
      },
      LEDGER,
      { timeout: ANSWER_MS },
    )
    .catch(async () => {
      throw new Error(`The panel was still answering a call of its own: ${await timeline(page)}`);
    });
}

/**
 * Clicks the panel's Save and returns the call it became, once the panel has answered it.
 *
 * Three facts, in this order, and none of them a pause: the form is bound, the panel has
 * answered everything it was already carrying, and the press becomes a `save` call the panel
 * answers with a status. What the request looks like on the wire is not part of the receipt -
 * Livewire decides that (JSON, or multipart with a pending upload, or a call buffered into
 * the request already in flight), and a test that reads the body is reading Livewire's
 * encoding rather than the panel's answer.
 */
export async function save(page: Page): Promise<Call> {
  await bound(page);
  await idle(page);

  const before = (await ledger(page)).length;

  await page.getByRole('button', { name: SAVE }).first().click();

  const answered = await page
    .waitForFunction(
      ({ key, after }) => {
        const calls = (window as unknown as Record<string, Call[]>)[key] ?? [];

        return calls.slice(after).find((call) => call.settled && call.calls.includes('save')) ?? false;
      },
      { key: LEDGER, after: before },
      { timeout: ANSWER_MS },
    )
    .then((handle) => handle.jsonValue() as Promise<Call>)
    .catch(async (error: Error) => {
      throw new Error(
        `The press of ${SAVE} became no call the panel answered: ${await timeline(page)} (${error.message.split('\n')[0]})`,
      );
    });

  if (!answered.ok) {
    throw new Error(`The save answered ${answered.status ?? 'nothing'}.`);
  }

  return answered;
}

/**
 * The value the panel renders for a field after a hard reload: what the instance kept.
 *
 * A wait on a call proves the browser asked and the panel answered; this proves the answer
 * reached the database. A reload, not a soft visit, so nothing on the page can carry the
 * value across.
 */
export async function persisted(page: Page, label: string): Promise<string> {
  await page.reload({ waitUntil: 'load' });
  await bound(page);

  return (await page.getByLabel(label).first().inputValue()).trim();
}

/**
 * Writes one value into one field, and leaves the commit of it to the press that follows.
 *
 * The fill is not blurred. A blur is a Livewire request of its own, and a Save pressed while
 * that request is in flight is answered with the field's commit and not with the save. That
 * press is buffered by Livewire rather than lost, so the wait in `save` survives it - but the
 * value then travels in somebody else's request, and keeping it uncommitted until the press
 * is what an operator does anyway: type, then press Save.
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
export async function setToken(page: Page, label: string, value: string): Promise<Call> {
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
