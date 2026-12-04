/**
 * Reading the mailbox, and waiting for the part of it that is not immediate.
 *
 * An invitation does not appear in Mailpit when the button is pressed: the write lands in
 * the outbox, Horizon picks it up, the mail is rendered and handed to the catcher. On a
 * cold CI stack that is seconds; on a warm one it is milliseconds. A fixed number of
 * attempts ("thirty times, half a second apart") therefore encodes a guess about the
 * machine, and a slower machine turns a correct invitation into "no mail arrived" - which
 * is what happened to `removal.spec.ts` on PR #36 while the other eight specs passed.
 *
 * So the wait is a deadline, not a count: keep looking until `MAIL_WAIT_MS` (60 s by
 * default) has passed, and then fail saying how long it waited and what it looked for.
 * Four things make that honest:
 *
 * - **A per-request timeout.** A hung Mailpit fails one attempt instead of eating the
 *   whole budget, and the failure names the last request error.
 * - **Freshness.** `expectMail` is opened before the action that sends the mail and
 *   accepts only messages that were not in the mailbox when it was opened. A fixed
 *   address (`daan@example.com`, a code from a previous run in the same catcher) then
 *   cannot satisfy a later wait with an older mail. `findMail` is the other shape: the
 *   seeder invited before the spec started, so the newest mail that is there is the one
 *   the spec means.
 * - **The whole mailbox.** Mailpit lists newest first and pages with `start`/`limit`;
 *   paging stops at the first message we already know (everything after it is older).
 *   Client-side filtering by recipient on purpose: Mailpit 1.34.1 answers 200 with the
 *   whole mailbox for a nonsense query, so a `to:` search would look like a filter and
 *   silently not be one.
 * - **The link, not the first link.** `link` returns the one URL matching the pattern the
 *   spec names and refuses a mail that carries two of them, so a mail with a stray link
 *   breaks the test instead of quietly choosing one.
 */

const MAILPIT = process.env.MAILPIT_URL ?? 'http://mailpit:8025';

/** How long one wait may take. A hand-run can shorten it: `run -e MAIL_WAIT_MS=5000 e2e`. */
const DEADLINE_MS = Number(process.env.MAIL_WAIT_MS ?? 60_000);

/** How often the mailbox is asked again. */
const POLL_MS = 500;

/** One request may take this long; past it, that attempt failed and the next one starts. */
const REQUEST_MS = 5_000;

/** One page of the mailbox, and the page after which a wait gives up paging. */
const PAGE_SIZE = 200;
const PAGES_MAX = 25;

type Listed = {
  ID: string;
  Subject: string;
  To: { Address: string }[] | null;
  Created: string;
};

type Detail = {
  Subject?: string;
  To?: { Address: string }[] | null;
  Created?: string;
  Text?: string;
  HTML?: string;
};

/** One mail, as a spec needs it: what it says, and nothing about how it got here. */
export type Mail = {
  id: string;
  subject: string;
  /** The text part, or the HTML part when the mail has no text. */
  body: string;
};

export type Mailbox = {
  /** Waits for a mail carrying exactly one URL matching `pattern`, and returns that URL. */
  link(pattern: RegExp): Promise<string>;
  /** Waits for a mail carrying six digits, and returns them. */
  code(): Promise<string>;
  /** Waits for any mail, and returns it. */
  next(): Promise<Mail>;
};

const sleep = (milliseconds: number): Promise<void> =>
  new Promise((resolve) => setTimeout(resolve, milliseconds));

async function getJson<T>(path: string): Promise<T> {
  const abort = new AbortController();
  const timer = setTimeout(() => abort.abort(), REQUEST_MS);

  try {
    const response = await fetch(`${MAILPIT}${path}`, { signal: abort.signal });

    if (!response.ok) {
      throw new Error(`Mailpit answered ${response.status} for ${path}`);
    }

    return (await response.json()) as T;
  } finally {
    clearTimeout(timer);
  }
}

/**
 * Every mail to `address` that this mailbox has not seen yet, newest first.
 *
 * Paging stops at the first message whose id is already known: Mailpit lists newest
 * first, so everything after it is older than what the caller started with. Without an
 * action in between - `findMail`, where the mailbox starts out unseen - it walks the
 * whole mailbox, up to `PAGES_MAX` pages.
 */
async function unseen(address: string, seen: Set<string>): Promise<Listed[]> {
  const found: Listed[] = [];
  let start = 0;

  for (let page = 0; page < PAGES_MAX; page++) {
    const body = await getJson<{ total: number; messages: Listed[] | null }>(
      `/api/v1/messages?start=${start}&limit=${PAGE_SIZE}`,
    );

    const batch = body.messages ?? [];

    for (const message of batch) {
      if (!(message.To ?? []).some((to) => to.Address === address)) {
        continue;
      }

      if (seen.has(message.ID)) {
        return found;
      }

      found.push(message);
    }

    start += batch.length;

    if (batch.length === 0 || start >= body.total) {
      break;
    }
  }

  return found;
}

async function detail(id: string): Promise<Mail> {
  const mail = await getJson<Detail>(`/api/v1/message/${id}`);
  const text = (mail.Text ?? '').trim();

  return {
    id,
    subject: mail.Subject ?? '',
    body: text === '' ? (mail.HTML ?? '') : (mail.Text ?? ''),
  };
}

/** Every distinct URL in `body` that `pattern` matches. */
function urls(body: string, pattern: RegExp): string[] {
  const global = new RegExp(pattern.source, pattern.flags.replace('g', '') + 'g');

  return [...new Set(body.match(global) ?? [])];
}

function seconds(milliseconds: number): number {
  return Math.round(milliseconds / 1000);
}

function box(address: string, fresh: boolean): { mailbox: Mailbox; ready: Promise<void> } {
  const seen = new Set<string>();
  const opened = Date.now();

  /**
   * Fills `seen` with what is in the mailbox now, so that only later mail can match.
   * Awaited by the first wait, and only for `expectMail`: a mailbox that is not fresh has
   * nothing to exclude.
   */
  const ready = (async (): Promise<void> => {
    if (! fresh) {
      return;
    }

    for (const message of await unseen(address, seen)) {
      seen.add(message.ID);
    }
  })();

  /**
   * The deadline, and the one message it produces. `extract` returns undefined to keep
   * looking, and throws when the mail it found is wrong in a way waiting cannot fix.
   */
  const find = async <T>(want: string, extract: (mail: Mail) => T | undefined): Promise<T> => {
    await ready;

    const deadline = Date.now() + DEADLINE_MS;
    let lastError: unknown;

    for (;;) {
      let listed: Listed[] = [];

      try {
        listed = await unseen(address, seen);
      } catch (error) {
        lastError = error;
      }

      for (const message of listed) {
        seen.add(message.ID);

        const value = extract(await detail(message.ID));

        if (value !== undefined) {
          return value;
        }
      }

      if (Date.now() >= deadline) {
        throw await failure(address, want, fresh, opened, lastError);
      }

      await sleep(POLL_MS);
    }
  };

  const mailbox: Mailbox = {
    link: (pattern: RegExp): Promise<string> =>
      find(`carrying a link matching ${pattern}`, (mail) => {
        const found = urls(mail.body, pattern);

        if (found.length > 1) {
          throw new Error(
            `The mail "${mail.subject}" to ${address} carries ${found.length} links matching ${pattern}: ` +
              `${found.join(', ')}. A mail that changes something carries one link.`,
          );
        }

        return found[0];
      }),

    code: (): Promise<string> =>
      find('carrying a six-digit code', (mail) => mail.body.match(/\b(\d{6})\b/)?.[1]),

    next: (): Promise<Mail> => find('arriving at all', (mail) => mail),
  };

  return { mailbox, ready };
}

/**
 * A mailbox for mail an action is about to send: only messages that arrive after this
 * call count. Open it *before* pressing the button, not after.
 */
export async function expectMail(address: string): Promise<Mailbox> {
  const { mailbox, ready } = box(address, true);

  // Taken now, before the caller's action: a mail that was already in the catcher when
  // the spec started is not this spec's mail.
  await ready;

  return mailbox;
}

/**
 * A mailbox as it is: for mail that was sent before the spec started (`E2eSeeder` invites
 * anna, bram, carlijn and daan), where the newest matching mail is the one meant.
 */
export function findMail(address: string): Mailbox {
  return box(address, false).mailbox;
}

async function failure(
  address: string,
  want: string,
  fresh: boolean,
  opened: number,
  lastError: unknown,
): Promise<Error> {
  const lines = [
    `Waited ${seconds(DEADLINE_MS)} s for mail to ${address} ${want}.`,
    fresh
      ? `Only mail that arrived after ${new Date(opened).toISOString()} counts, and none did.`
      : 'Nothing in the mailbox matched.',
  ];

  try {
    const there = await unseen(address, new Set<string>());

    if (there.length === 0) {
      lines.push(`Mailpit holds no message for ${address} at all.`);
    } else {
      lines.push(
        `Mailpit holds ${there.length} message(s) for ${address}, newest "${there[0].Subject}" from ${there[0].Created}.`,
      );
    }
  } catch (error) {
    lines.push(`Asking Mailpit for a summary failed too: ${String(error)}.`);
  }

  if (lastError !== undefined && lastError !== null) {
    lines.push(`The last request failed: ${String(lastError)}.`);
  }

  lines.push(
    `One request is allowed ${seconds(REQUEST_MS)} s; the deadline is MAIL_WAIT_MS (now ${DEADLINE_MS}).`,
  );

  return new Error(lines.join(' '));
}
