import { expect, test, type Page } from '@playwright/test'

/*
 * The front door, measured in a browser at the two widths we support.
 *
 * The operator's complaint was not a wording problem: "een link naar de stoomcursus die dan
 * om login vraagt slaat nergens op", and the language and palette controls sat on the home
 * page instead of in the header where every other page keeps them. Both are layout facts,
 * so both are measured here: where the switches are, how big the one action is beside the
 * quiet second line, and whether any link a visitor can click answers with the sign-in form.
 *
 * The functional test makes the same promise against the router; this one makes it against
 * the page a browser actually renders, including the redirects.
 */

/** The rectangle of a locator, or a failure - an element that is not laid out is a bug. */
async function box(locator: ReturnType<Page['locator']>): Promise<{ x: number; y: number; width: number; height: number }> {
  const measured = await locator.boundingBox()

  expect(measured, 'the element is not on the page').not.toBeNull()

  return measured as { x: number; y: number; width: number; height: number }
}

for (const width of [1280, 375]) {
  test(`the front door fits, and keeps its switches in the header, at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 800 })
    await page.goto('/')

    // One promise: exactly one h1, and it is a sentence rather than the instance's name.
    const heading = page.locator('h1')
    await expect(heading).toHaveCount(1)
    expect((await heading.innerText()).trim().length).toBeGreaterThan(20)

    // The two switches are in the header, in one row, and the row is above the fold: a
    // person does not scroll to change the language.
    const prefs = page.locator('header .prefs')
    await expect(prefs).toHaveCount(1)
    await expect(page.locator('.prefs')).toHaveCount(1)

    for (const group of await prefs.locator('[role="group"]').all()) {
      await expect(group).toBeVisible()
    }

    expect((await box(prefs)).y + (await box(prefs)).height).toBeLessThanOrEqual(800)

    // Nothing scrolls sideways: the narrowest phone we support is 375 px and the page has
    // to fold, not push.
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)
    expect(overflow, 'the page scrolls sideways').toBeLessThanOrEqual(1)

    // The skip link points at the main landmark, so the first Tab is not a detour.
    await expect(page.locator('a.skip')).toHaveAttribute('href', '#main')
    await expect(page.locator('main#main')).toHaveCount(1)
  })

  test(`the one action dominates, and no link ends at the sign-in wall, at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 800 })
    await page.goto('/')

    // One primary action, and it opens the invitation page.
    const primary = page.locator('.button--primary')
    await expect(primary).toHaveCount(1)
    await expect(primary).toHaveAttribute('href', /\/aanmelden$/)

    // ... and it looks like the action: a filled box, larger than the quiet line beside it.
    const filled = await primary.evaluate((element) => getComputedStyle(element).backgroundColor)
    expect(filled, 'the primary action has no fill').not.toBe('rgba(0, 0, 0, 0)')

    const signIn = page.locator('main a[href$="/login"]')
    await expect(signIn).toHaveCount(1)

    const actionBox = await box(primary)
    const signInBox = await box(signIn)

    expect(actionBox.height).toBeGreaterThan(signInBox.height)
    expect(actionBox.width).toBeGreaterThanOrEqual(signInBox.width)

    // A course card says how to get in; it does not link anywhere a visitor cannot go.
    await expect(page.locator('a[href*="/mijn-cursussen"]')).toHaveCount(0)

    // Every link a visitor can click, followed with a browser's own client: the page may
    // send them to a sign-in form only when that form is the door they asked for. A 302 to
    // /login is the wall this page used to point at.
    const hrefs: string[] = await page.locator('a[href]').evaluateAll((anchors) =>
      Array.from(new Set(anchors.map((anchor) => (anchor as HTMLAnchorElement).href))),
    )

    expect(hrefs.length).toBeGreaterThan(0)

    const origin = new URL(page.url()).origin

    for (const href of hrefs) {
      // A `mailto:` is not a page this application answers and not a url the browser can
      // fetch: a visitor's own mail client opens it. The demo address on the front door is
      // the only one, and it is named rather than requested.
      if (href.startsWith('mailto:')) {
        expect(href, 'the front door mails one address').toBe('mailto:vakproef@markmeijerman.nl')

        continue
      }

      // Another site is not a page this application answers, and the front door carries
      // exactly one: the builder's credit in the footer. Following it would make the
      // journey depend on somebody else's server, so it is named instead - a second
      // external link fails as loudly as a wall does.
      if (new URL(href).origin !== origin) {
        expect(new URL(href).origin, 'the front door links off this site').toBe('https://markmeijerman.nl')

        continue
      }

      const answer = await page.request.get(href, { maxRedirects: 0 })

      expect(answer.status(), `${href} answers ${answer.status()} to a visitor`).toBeLessThan(400)

      if (answer.status() < 300 || answer.status() >= 400) {
        continue
      }

      const location = answer.headers()['location'] ?? ''
      const path = new URL(location, href).pathname

      expect(path, `${href} sends a visitor to the sign-in form`).not.toBe('/login')
    }
  })
}

test('the demo band sits under the hero, and its tint comes from the instance', async ({ page }) => {
  await page.goto('/')

  // One band, and it is the hero's next sibling: a stranger meets the invitation before
  // the proof, the sample certificate and the course list.
  const band = page.locator('.landing-demo')
  await expect(band).toHaveCount(1)
  await expect(page.locator('.landing-hero + .landing-demo')).toHaveCount(1)

  // Not the footer's, and said once: the page carries one address, as a button.
  await expect(page.locator('footer .landing-demo')).toHaveCount(0)
  await expect(page.locator('a[href^="mailto:"]')).toHaveCount(1)
  await expect(band.locator('a[href]')).toHaveAttribute('href', 'mailto:vakproef@markmeijerman.nl')

  // The band is tinted from the tokens (`--vakproef-surface` mixed with the instance's
  // primary): a `color-mix` the browser refuses paints nothing, and a band that is the
  // page's own background is the footnote it replaces.
  const bandFill = await band.evaluate((element) => getComputedStyle(element).backgroundColor)
  const pageFill = await page.evaluate(() => getComputedStyle(document.querySelector('.vp') as Element).backgroundColor)

  expect(bandFill, 'the band has no background of its own').not.toBe('rgba(0, 0, 0, 0)')
  expect(bandFill, 'the band is the page background').not.toBe(pageFill)
})

test('the sample certificate is drawn from the instance, not pasted in as a picture', async ({ page }) => {
  await page.goto('/')

  const sample = page.locator('.sample-certificate')
  await expect(sample).toHaveCount(1)

  // Markup with the certificate's own labels, not a screenshot: a second customer sees
  // their certificate and not a picture of the demo's.
  await expect(sample.locator('dt')).toHaveCount(3)
  expect((await sample.locator('.number').innerText()).trim().length).toBeGreaterThan(6)

  const rule = await sample.evaluate((element) => {
    const style = getComputedStyle(element)

    return { width: style.borderTopWidth, colour: style.borderTopColor }
  })

  expect(rule.width).toBe('4px')
  expect(rule.colour).not.toBe('rgba(0, 0, 0, 0)')
})
