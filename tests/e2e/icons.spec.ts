import { expect, test, type Locator, type Page } from '@playwright/test'

/*
 * The switches, measured instead of described.
 *
 * The defect was a width: three words ("licht", "donker", "systeem") in a row of buttons,
 * so a visitor who switched the palette pushed every control beside it sideways. A person
 * reads that as a jump, and on a narrow screen it decides how many lines the row takes.
 * Nothing in the markup tells you whether it is fixed - the answer is a bounding box, so
 * this file takes one before the click and one after the navigation and compares them.
 *
 * It also asks the two questions a person without a mouse asks: does every control have a
 * name, and does the title a pointer reads say the same words. And whether "on" is drawn
 * as a colour (it must not be): the pressed control carries a second border and a bar under
 * its glyph, both of which survive a high-contrast scheme.
 */

/** The rectangle of a locator, or a failure - a switch that is not laid out is a bug. */
async function box(locator: Locator): Promise<{ x: number; y: number; width: number; height: number }> {
  const measured = await locator.boundingBox()

  expect(measured, 'the control is not on the page').not.toBeNull()

  return measured as { x: number; y: number; width: number; height: number }
}

function expectSameBox(
  before: { x: number; y: number; width: number; height: number },
  after: { x: number; y: number; width: number; height: number },
  what: string,
): void {
  // Half a pixel, because a subpixel layout rounds differently once a font is swapped:
  // anything a person can see is far bigger than that.
  expect(Math.abs(after.width - before.width), `${what}: the width changed`).toBeLessThanOrEqual(0.5)
  expect(Math.abs(after.height - before.height), `${what}: the height changed`).toBeLessThanOrEqual(0.5)
  expect(Math.abs(after.x - before.x), `${what}: the row moved sideways`).toBeLessThanOrEqual(0.5)
  expect(Math.abs(after.y - before.y), `${what}: the row moved down`).toBeLessThanOrEqual(0.5)
}

/** Press a switch control and wait for the page the form posts back to. */
async function press(page: Page, action: string, value: string): Promise<void> {
  await Promise.all([
    page.waitForResponse((response) => response.url().includes(action) && response.status() < 400),
    page.locator(`form[action$="${action}"] button[value="${value}"]`).click(),
  ])

  await page.waitForLoadState('load')
}

/** The row of switches, its controls in order, and the name each one answers to. */
async function row(page: Page): Promise<{ box: { x: number; y: number; width: number; height: number }; controlBoxes: { width: number; height: number }[] }> {
  const prefs = page.locator('.prefs').first()
  const controls = prefs.locator('button')

  await expect(controls.first()).toBeVisible()

  const controlBoxes: { width: number; height: number }[] = []

  for (let index = 0; index < await controls.count(); index += 1) {
    const measured = await box(controls.nth(index))
    controlBoxes.push({ width: measured.width, height: measured.height })
  }

  return { box: await box(prefs), controlBoxes }
}

for (const width of [1280, 375]) {
  test(`the switches keep their rectangle when the language changes, at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 800 })
    await page.goto('/')

    // A square is the point: the old row was as wide as its words.
    const dutch = await row(page)

    for (const control of dutch.controlBoxes) {
      expect(Math.abs(control.width - 36), `a switch control is ${control.width}px wide`).toBeLessThanOrEqual(0.5)
      expect(Math.abs(control.height - 36), `a switch control is ${control.height}px high`).toBeLessThanOrEqual(0.5)
    }

    await press(page, '/preferences/locale', 'en')

    const english = await row(page)

    // The words beside the switches changed ("Taal" became "Language"), the boxes did not.
    await expect(page.locator('html')).toHaveAttribute('lang', 'en')
    expectSameBox(dutch.box, english.box, 'the row after switching language')

    expect(english.controlBoxes).toEqual(dutch.controlBoxes)

    // ... and the pressed option followed the page, in the new language.
    await expect(page.locator('form[action$="/preferences/locale"] button[aria-pressed="true"]')).toHaveText('EN')
  })
}

test('the palette switch is glyphs in a fixed box, and "on" is not a colour', async ({ page }) => {
  await page.goto('/')

  const before = await row(page)

  await press(page, '/preferences/theme', 'dark')

  // The choice actually landed: the palette the server paints with is the one pressed.
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark')

  const after = await row(page)

  expectSameBox(before.box, after.box, 'the row after switching the palette')
  expect(after.controlBoxes).toEqual(before.controlBoxes)

  // Each option is the same size as its neighbours, whatever its word used to be.
  for (const control of after.controlBoxes.slice(2)) {
    expect(Math.abs(control.width - 36)).toBeLessThanOrEqual(0.5)
    expect(Math.abs(control.height - 36)).toBeLessThanOrEqual(0.5)
  }

  const pressed = page.locator('form[action$="/preferences/theme"] button[aria-pressed="true"]')
  await expect(pressed).toHaveCount(1)

  // Two cues that are not colour: a second border, and a bar under the glyph. Both are
  // drawn by the stylesheet, so both are read from the computed style and not the markup.
  const cues = await pressed.evaluate((element) => {
    const style = getComputedStyle(element)
    const bar = getComputedStyle(element, '::after')

    return {
      borderWidth: style.borderTopWidth,
      bar: bar.height,
      barContent: bar.content,
      glyph: element.querySelector('svg[data-icon]') !== null,
    }
  })

  expect(cues.borderWidth).toBe('2px')
  expect(cues.bar).toBe('2px')
  expect(cues.barContent).not.toBe('none')
  expect(cues.glyph).toBe(true)

  const resting = await page
    .locator('form[action$="/preferences/theme"] button[aria-pressed="false"]')
    .first()
    .evaluate((element) => getComputedStyle(element).borderTopWidth)

  expect(resting).toBe('1px')
})

test('every control that shows an icon carries a name, and the same words in its title', async ({ page }) => {
  for (const url of ['/', '/login']) {
    await page.goto(url)

    // One sprite: a page draws as many glyphs as it likes and carries the drawings once.
    await expect(page.locator('svg[data-icon-sprite]')).toHaveCount(1)

    // Each switch is a named group, so a person hears which switch a button belongs to
    // before hearing the button. The buttons themselves stay short.
    const groups = page.locator('.prefs [role="group"]')
    await expect(groups).toHaveCount(2)

    for (let index = 0; index < 2; index += 1) {
      await expect(groups.nth(index)).toHaveAttribute('aria-label', /\S/)
    }

    // A language answers to its own two letters, in its own language: "EN" is the name a
    // screen reader gets, and the words in its title are for the pointer.
    await expect(page.locator('form[action$="/preferences/locale"] button[value="nl"]')).toHaveAccessibleName('NL')

    const controls = await page
      .locator('.prefs button, button[data-reveal]')
      .evaluateAll((nodes) =>
        nodes.map((node) => ({
          label: node.getAttribute('aria-label')?.trim() ?? '',
          text: (node.textContent ?? '').trim(),
          title: node.getAttribute('title')?.trim() ?? '',
          glyph: node.querySelector('svg[data-icon]') !== null,
        })),
      )

    expect(controls.length).toBeGreaterThan(0)

    for (const control of controls) {
      // The word on the button, or the name it was given: one of the two must be there.
      expect(control.label || control.text, `${url}: a control with nothing to say`).not.toBe('')
      expect(control.title, `${url}: a control a pointer cannot read`).not.toBe('')

      // An icon-only control is named and titled with the same string, so the tooltip and
      // the name cannot drift apart.
      if (control.label !== '') {
        expect(control.title).toBe(control.label)
      }
    }
  }

  // The eye in the password field: its name is a word, its drawing is the sprite's.
  const eye = page.locator('button[data-reveal="password"]')
  await expect(eye).toHaveAttribute('aria-label', /\S/)
  await expect(eye).toHaveAttribute('title', /\S/)
  await expect(eye.locator('svg[data-icon="eye"]')).toHaveCount(1)
})
