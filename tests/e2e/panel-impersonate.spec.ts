import { expect, test } from './support/admin-session'

/*
 * The row's own words, in the row's own language.
 *
 * The operator hovered the impersonate icon on a trainee and read `panel.trainees.impersonate`:
 * the action asked for three keys that neither locale had, and nothing caught it - the
 * locale-parity test compares `nl` with `en`, which passes happily when a key is in neither.
 *
 * What is asserted here is the symptom the operator saw, in the browser: the icon's own name,
 * the row it sits in, and the page the click lands on are Dutch sentences, and no raw key
 * reaches the screen. That is one instance of the class, not the fence around it - a key that
 * is never rendered is not caught by a click - and the static guard belongs in PHP; the
 * report names the file and the assertion it needs.
 */

test('the impersonate action speaks Dutch, and no raw key reaches the row', async ({ page }) => {
  await page.goto('/admin/trainees')

  const row = page.locator('.fi-ta-row').first()
  await expect(row).toBeVisible()

  // The name the icon carries is the label, and it is what a pointer and a screen reader read:
  // `panel.trainees.impersonate` when the key is missing from both locales.
  const trigger = row.getByRole('button', { name: 'Inloggen als' })
  await expect(trigger).toHaveCount(1)

  // A key on screen is a sentence nobody wrote: a dotted, lower-case path that is not a file.
  const actions = (await row.locator('td').last().innerText()).replace(/[\w-]+\.(png|svg|js|css)/g, '')

  expect(actions).not.toMatch(/\b(?:panel|app|catalog|trainee|outbox|certification|enrollment)\.[a-z0-9_]+(?:\.[a-z0-9_]+)*/)

  // The window the icon opens: its heading, its explanation and its confirmation button are
  // three keys of their own, and all three were missing with the label.
  await trigger.click()

  const heading = page.getByRole('heading', { name: 'Inloggen als deze deelnemer' })

  await expect(heading).toBeVisible()
  await expect(page.locator('.fi-modal').filter({ has: heading })).toContainText('beheerderssessie')

  const dialog = page.locator('.fi-modal').filter({ has: heading })

  await expect(dialog.getByRole('button', { name: 'Inloggen als' })).toBeVisible()

  // A key on screen is a sentence nobody wrote: a dotted, lower-case path that is not a file.
  expect((await dialog.innerText()).replace(/[\w-]+\.(png|svg|js|css)/g, '')).not.toMatch(
    /\b(?:panel|app|catalog|trainee|outbox|certification|enrollment)\.[a-z0-9_]+(?:\.[a-z0-9_]+)*/,
  )

  // Confirming is not asserted here: it navigates to `admin.impersonate.start`, a POST-only
  // route, and the browser leaves with a GET. That lands on a 405 - a defect of its own, with
  // the evidence in the report, and not one this file may pin as if it were the behaviour.
})
