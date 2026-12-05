/**
 * The browser pass: every screen a learner or an admin meets, at both widths.
 *
 * The audit walked the pages and wrote down what it saw; this walks them again and fails
 * on the three things a person notices before anything else, on a desktop and on the
 * narrowest phone the design answers for:
 *
 * 1. a console error - a page that throws while it paints behaves oddly a second later,
 *    and nobody read the console in the audit;
 * 2. a horizontal scrollbar - 375 pixels is the narrowest width the design supports, so
 *    anything wider than the screen is a broken page;
 * 3. a preference control outside the top bar - the operator's first question about this
 *    area, and the one thing the sweep explicitly never checked: the language and palette
 *    switches belong in the header of every screen, in the same place, at every width.
 *
 * A page also gets one `h1`: a screen has one title, and a screen reader builds its
 * outline out of the headings.
 *
 * This is not a screenshot comparison. The question is whether a page works, not whether
 * it looks like yesterday; the shapes are pinned in `tests/Functional/Design`, and the
 * journey in `journey.spec.ts` covers the mails, the quizzes and the certificate.
 */

import { expect, test } from '@playwright/test';

import { findMail } from './support/mail';
import { demoKeyFor, passSecondFactor, signInAsAdmin } from './support/second-factor';

/** The two widths the design answers for: a desktop and the narrowest phone. */
const WIDTHS = [
  { name: '1280', width: 1280, height: 900 },
  { name: '375', width: 375, height: 800 },
] as const;

const ANNA = 'anna@example.com';
const CHOSEN = ['een-heel-lang', 'wachtwoord'].join('-');

const INVITATION = /https?:\/\/[^\s"'<>]*\/uitnodiging\/[0-9a-f]{64}/;

/** The course the seeder reserved for Anna, by the id it fixes. */
const ANNAS_COURSE = '/mijn-cursussen/00000000-0000-4000-8000-00000000c001';
/** Bram's course: Anna may not open it, and the answer is 404 rather than an empty page. */
const BRAMS_COURSE = '/mijn-cursussen/00000000-0000-4000-8000-00000000c002';

/**
 * The browser logs the page's own status as a console error: a 404 that answers 404 is
 * the address doing its job, not a broken page. A missing asset is a different line, and
 * that one is caught by the response listener below.
 */
const DOCUMENT_STATUS = /^Failed to load resource: the server responded with a status of (403|404|410)/;

interface Problem {
  route: string;
  width: number;
  problem: string;
}

/**
 * Visits one address and says everything that is wrong with it.
 *
 * The listeners are attached for the length of one visit, so an error on one page is not
 * blamed on the next. `networkidle` rather than `load`: the panel paints after its own
 * scripts have run, and an error thrown a moment later is still an error.
 */
async function inspect(page: import('@playwright/test').Page, route: string): Promise<Problem[]> {
  const problems: Problem[] = [];
  const width = page.viewportSize()?.width ?? 0;
  const at = (problem: string): void => {
    problems.push({ route, width, problem });
  };

  const consoleErrors: string[] = [];
  const pageErrors: string[] = [];
  const missing: string[] = [];

  const onConsole = (message: import('@playwright/test').ConsoleMessage): void => {
    if (message.type() === 'error' && !DOCUMENT_STATUS.test(message.text())) {
      consoleErrors.push(message.text());
    }
  };
  const onPageError = (error: Error): void => pageErrors.push(error.message);
  const onResponse = (response: import('@playwright/test').Response): void => {
    // A script, a stylesheet, an image or a Livewire call that came back refused or
    // missing: the page looks finished and is not.
    if (response.status() >= 400 && response.request().resourceType() !== 'document') {
      missing.push(`${response.status()} ${response.url()}`);
    }
  };

  page.on('console', onConsole);
  page.on('pageerror', onPageError);
  page.on('response', onResponse);

  await page.goto(route);
  await page.waitForLoadState('networkidle');

  page.off('console', onConsole);
  page.off('pageerror', onPageError);
  page.off('response', onResponse);

  for (const resource of missing) {
    at(`missing: ${resource}`);
  }

  for (const error of [...consoleErrors, ...pageErrors]) {
    at(`console: ${error}`);
  }

  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
  );

  if (overflow > 0) {
    at(`scrolls sideways by ${overflow} pixels`);
  }

  const headings = await page.locator('h1').count();

  if (headings !== 1) {
    at(`${headings} h1 elements: a screen has one title`);
  }

  return problems;
}

/** The learner shell's two switches, and whether they sit in the page's header. */
async function learnerBar(page: import('@playwright/test').Page): Promise<Problem[]> {
  const route = new URL(page.url()).pathname;
  const width = page.viewportSize()?.width ?? 0;
  const problems: Problem[] = [];

  for (const [what, path] of [
    ['language switch', '/preferences/locale'],
    ['palette switch', '/preferences/theme'],
  ] as const) {
    const switches = page.locator(`header form[action$="${path}"]`);

    if ((await switches.count()) !== 1) {
      problems.push({ route, width, problem: `no ${what} in the header` });
    }
  }

  // Both switches are named, and the one in force says so: a control nobody can tell the
  // state of is a control a visitor presses twice.
  if ((await page.locator('header form[action$="/preferences/locale"] button[aria-pressed]').count()) !== 2) {
    problems.push({ route, width, problem: 'the language boxes do not say which one is in force' });
  }

  return problems;
}

/** Every address in the list, at both widths, with the bar checked when there is one. */
async function walk(
  page: import('@playwright/test').Page,
  routes: readonly string[],
  bar: ((page: import('@playwright/test').Page) => Promise<Problem[]>) | null = learnerBar,
): Promise<void> {
  const problems: Problem[] = [];

  for (const route of routes) {
    for (const size of WIDTHS) {
      await page.setViewportSize({ width: size.width, height: size.height });

      const found = await inspect(page, route);
      problems.push(...found);

      // A page that failed to answer says nothing about its controls: a 500 has no bar.
      if (bar !== null && found.length === 0) {
        problems.push(...(await bar(page)));
      }
    }
  }

  expect(problems).toEqual([]);
}

test('the doors from outside answer at both widths', async ({ page }) => {
  await walk(page, [
    '/',
    '/login',
    '/aanmelden',
    '/wachtwoord-vergeten',
    `/wachtwoord-herstellen/${'a'.repeat(64)}`,
    `/uitnodiging/${'a'.repeat(64)}`,
    `/uitnodiging-beheerder/${'a'.repeat(64)}`,
    '/bestaat-niet',
  ]);
});

test("a trainee's screens answer at both widths", async ({ page }) => {
  const invitation = await findMail(ANNA).link(INVITATION);

  await page.goto(invitation);
  await page.getByLabel('Wachtwoord', { exact: true }).fill(CHOSEN);
  await page.getByLabel('Nog een keer').fill(CHOSEN);
  await page.getByRole('button', { name: 'Account aanmaken' }).click();
  await passSecondFactor(page, demoKeyFor(ANNA));

  await walk(page, [
    '/mijn-cursussen',
    ANNAS_COURSE,
    `${ANNAS_COURSE}/les/1`,
    `${ANNAS_COURSE}/les/2`,
    `${ANNAS_COURSE}/examen`,
    '/mijn-certificaten',
    // Not her course: the shell answers 404, with the same bar as everywhere else.
    BRAMS_COURSE,
  ]);
});

test('the panel answers at both widths', async ({ page }) => {
  await signInAsAdmin(page);

  const lists = [
    '/admin',
    '/admin/appearance',
    '/admin/features',
    '/admin/outbox',
    '/admin/beheerders',
    '/admin/certificates',
    '/admin/courses',
    '/admin/enrollments',
    '/admin/trainees',
    '/admin/translations',
  ];

  await walk(page, lists, async (current) => {
    const route = new URL(current.url()).pathname;
    const width = current.viewportSize()?.width ?? 0;
    const problems: Problem[] = [];

    // The panel's own bar: the language switch is a form per shipped locale, and the
    // palette is Filament's own control, which lives in the user menu of the same bar.
    if ((await current.locator('.fi-topbar form[action$="/admin/locale"]').count()) !== 2) {
      problems.push({ route, width, problem: 'the language switch is not in the panel top bar' });
    }

    if ((await current.locator('.fi-topbar').count()) !== 1) {
      problems.push({ route, width, problem: 'the panel has no top bar' });
    }

    return problems;
  });

  // The detail pages a row opens: one of each kind, at both widths. Found by following
  // the list, so a broken link is a failure here rather than a page nobody visited.
  const detail: string[] = [];

  for (const [list, kind] of [
    ['/admin/trainees', '/admin/trainees/'],
    ['/admin/enrollments', '/admin/enrollments/'],
    ['/admin/courses', '/admin/courses/'],
  ] as const) {
    await page.goto(list);

    const href = await page.locator(`a[href*="${kind}"]`).first().getAttribute('href');

    expect(href, `no row on ${list} leads to its own page`).not.toBeNull();

    detail.push((href ?? '').startsWith('http') ? new URL(href ?? '').pathname : (href ?? ''));
  }

  await walk(page, detail, null);

  // The panel's language switch reaches everything in it, including the names the code
  // gives a page: the navigation said "Vertalingen" for weeks inside an English panel,
  // and a translated page with one Dutch word in the sidebar reads as unfinished.
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/admin');
  await page.locator('.fi-topbar form[action$="/admin/locale"] button', { hasText: 'EN' }).click();
  await page.waitForLoadState('networkidle');

  const sidebar = (await page.locator('.fi-sidebar').innerText()).toLowerCase();

  expect(sidebar).toContain('translations');
  expect(sidebar).not.toContain('vertalingen');

  await page.locator('.fi-topbar form[action$="/admin/locale"] button', { hasText: 'NL' }).click();
  await page.waitForLoadState('networkidle');
});
