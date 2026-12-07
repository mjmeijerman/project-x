import { expect, test } from './support/admin-session'
import { setToken } from './support/appearance'

/*
 * The panel answers when a person touches it.
 *
 * Four reports from one operator on the merged build, and the same two bugs wearing
 * different clothes: a token that reached one place and not another, and a save that
 * changed state the page kept showing the old version of. So this file asks the browser,
 * not the markup: is the name on screen, is the effect gone before a reload could have
 * happened, is the computed custom property the one that was just saved.
 */

test('the brand name is visible under the logo', async ({ page }) => {
  await page.goto('/admin')

  const name = page.locator('.fi-topbar [data-panel-brand]')
  await expect(name).toBeVisible()
  await expect(name).toHaveText(/\S/)

  // Filament puts the class on the image itself, not on a wrapper.
  const logo = page.locator('.fi-topbar img.fi-logo').first()
  await expect(logo).toBeVisible()

  const nameBox = await name.boundingBox()
  const logoBox = await logo.boundingBox()

  expect(nameBox).not.toBeNull()
  expect(logoBox).not.toBeNull()
  // Under it, not beside it: the report was about a name that had gone missing entirely,
  // and "somewhere in the bar" would let the fix be a second row of brand text.
  expect(nameBox!.y).toBeGreaterThanOrEqual(logoBox!.y + logoBox!.height - 2)

  // The same brand, not two: the name is the logo's own alt text minus its suffix. Read from
  // the DOM, not from `innerText`: the brand rule draws the name in capitals, so the painted
  // glyphs are upper case while the words are the instance's own.
  const text = ((await name.textContent()) ?? '').trim()
  await expect(logo).toHaveAttribute('alt', new RegExp(text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')))
})

test('a toggle that goes off takes its navigation entry with it, without a reload', async ({ page }) => {
  await page.goto('/admin/features')

  const entry = page.locator('.fi-sidebar-nav a', { hasText: 'Vertalingen' })
  const row = page.locator('.fi-ta-row', { hasText: 'Vertalingen' }).first()

  await expect(entry).toHaveCount(1)
  await expect(row.getByRole('switch')).toBeVisible()

  await row.getByRole('switch').click()

  // Gone before a reload could have happened: nothing navigated, and the page that is
  // still open is the one that lost the entry.
  await expect(entry).toHaveCount(0)
  await expect(page).toHaveURL(/\/admin\/features/)
  await expect(row.getByRole('switch')).toHaveAttribute('aria-checked', 'false')

  // Back on, and back in the sidebar: the same rule in the other direction.
  await row.getByRole('switch').click()
  await expect(entry).toHaveCount(1)
})

test('a saved appearance changes the page it was saved on', async ({ page }) => {
  await page.goto('/admin/appearance')

  const token = (property: string) =>
    page.evaluate((name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim(), property)

  const barRadius = () =>
    page.evaluate(() => getComputedStyle(document.querySelector('.fi-topbar')!).borderTopLeftRadius)

  // 0 is the hard case for a derived scale: every corner in the panel has to go square,
  // including the one Filament draws square by design.
  //
  // Every write below goes through `setToken`: it reads the field and moves it off the value
  // it is asked for before writing that value, so the save is the test's and not the fixture's.
  await setToken(page, 'Afronding (px)', '0')

  await expect.poll(() => token('--vakproef-radius')).toBe('0px')
  await expect.poll(barRadius).toBe('0px')

  // The other end of the same bound, so a rule that only ever zeroes passes nothing.
  await setToken(page, 'Afronding (px)', '32')

  await expect.poll(() => token('--vakproef-radius')).toBe('32px')
  await expect.poll(barRadius).toBe('32px')

  // And a colour, which is not a length: the property is what the page re-reads, whatever
  // kind of token it came from.
  await setToken(page, 'Primair', '#123456')

  await expect.poll(() => token('--vakproef-primary')).toBe('#123456')
})

test('the rounding field states 0 to 32 before it refuses 33', async ({ page }) => {
  await page.goto('/admin/appearance')

  const sentence = 'Tussen 0 en 32 pixels.'
  const radius = page.getByLabel('Afronding (px)').first()

  // Before save: the sentence is on the page, and the field's own bounds carry it.
  await expect(page.getByText(sentence, { exact: false }).first()).toBeVisible()
  await expect(radius).toHaveAttribute('min', '0')
  await expect(radius).toHaveAttribute('max', '32')

  const before = await page.evaluate(() =>
    getComputedStyle(document.documentElement).getPropertyValue('--vakproef-radius').trim())

  await radius.fill('33')
  await page.getByRole('button', { name: 'Opslaan' }).first().click()

  // The refusal is the sentence that was already there, not a second way to say it.
  await expect(page.locator('.fi-fo-field-wrp-error-message').first()).toHaveText(sentence)

  const after = await page.evaluate(() =>
    getComputedStyle(document.documentElement).getPropertyValue('--vakproef-radius').trim())

  expect(after).toBe(before)
})
