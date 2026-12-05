/**
 * The panel session, opened once per spec file instead of once per test.
 *
 * Every sign-in on this stack lands on the second factor, and a TOTP step is spent when
 * it is used: the second sign-in inside the same thirty seconds is refused on purpose.
 * A spec file with four tests therefore paid four sign-ins, three of which sat out the
 * rest of a thirty-second window before the server would accept a code again - a minute
 * and a half of a four-minute suite, spent on nothing the tests assert.
 *
 * So the sign-in is a worker fixture: the first time a test in the file asks for a
 * context, an admin signs in, the state is written to disk, and every test in that file
 * gets that state. What the tests assert is unchanged - `second-factor.spec.ts` still
 * walks the challenge itself, and a spec that needs a second identity still opens one.
 *
 * The state cannot outlive the spec file, and does not need to: `make e2e` reseeds the
 * database between spec files, which empties the sessions table and the administrator
 * the cookie belongs to.
 */
import { test as base } from '@playwright/test';

import { signInAsAdmin } from './second-factor';

type AdminSession = { adminState: string };

export const test = base.extend<{ storageState: string }, AdminSession>({
  adminState: [
    async ({ browser }, use, workerInfo) => {
      // The project's own `use` options, `baseURL` included: a context created here
      // navigates the same way a test's context does.
      const context = await browser.newContext(workerInfo.project.use);
      const page = await context.newPage();

      await signInAsAdmin(page);

      // `workerInfo.project.outputDir`, not `workerInfo.outputDir`: the worker's own
      // output directory is only filled in once a test is assigned, so reading it from a
      // worker fixture produces the literal string "undefined" - a directory of that name
      // inside the mounted spec folder, written to by every run, ignored by nobody.
      const path = `${workerInfo.project.outputDir}/admin-state.json`;

      await context.storageState({ path });
      await context.close();

      await use(path);
    },
    { scope: 'worker', timeout: 180_000 },
  ],

  // The documented way to hand one context's state to the tests of a file: the option
  // may be a fixture, and this one is backed by the worker-scoped sign-in above.
  storageState: async ({ adminState }, use) => {
    await use(adminState);
  },
});

export { expect } from '@playwright/test';
