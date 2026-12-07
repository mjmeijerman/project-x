import { type Page, expect, test } from './support/admin-session'
import { persisted, setToken } from './support/appearance'

/*
 * The brand in the panel's top bar is the site's brand, and its logo is the height the
 * Appearance page promises for the token.
 *
 * Two operator reports about the same corner of the screen. The name beside the logo was
 * plain, lower-case, grey text while the site draws the brand in capitals, with tracking,
 * in the brand colour and behind an accent rule: a second copy of the markup with type of
 * its own. And an uploaded wordmark was drawn smaller than the height the specimen shows
 * for the same token, because the bar capped the picture's box and centred the picture in
 * it - a cap on the box is a cap on the drawing.
 *
 * Both are read out of the browser as numbers, at two window widths, because "it looks
 * right" and "the bar has room" are claims that have to hold on a laptop too, and because
 * the preview's own defect was a width nobody had: a 1280 px frame in a 900 px column.
 */

const viewports = [
  { width: 1440, height: 900 },
  { width: 1024, height: 800 },
] as const

/** A wordmark, drawn in the page: a real upload without a fixture file in the repository. */
const wordmark = (page: Page): Promise<Buffer> =>
  page
    .evaluate(() => {
      const canvas = document.createElement('canvas')
      canvas.width = 400
      canvas.height = 100

      const context = canvas.getContext('2d')

      if (context === null) {
        // An empty wordmark is not a wordmark: zero bytes reach the field, the cropper opens
        // on a picture that cannot decode and closes again, and the failure surfaces as a
        // hidden dialog. Say what actually happened instead.
        throw new Error('the page refused a 2d canvas, so there is no wordmark to upload')
      }

      context.fillStyle = '#1d4ed8'
      context.fillRect(0, 0, 400, 100)

      return canvas.toDataURL('image/png')
    })
    .then((data) => Buffer.from(data.replace(/^data:image\/png;base64,/, ''), 'base64'))

test.use({ viewport: { width: 1440, height: 900 } })

test('the top bar draws the brand in the site’s type, at the height the token asks for', async ({ page }) => {
  await page.goto('/admin/appearance')

  const cropper = page.locator('#logo-cropper')
  const logoInput = page
    .locator('.fi-fo-file-upload')
    .filter({ has: page.locator('input[aria-labelledby="form.logo-label"]') })
    .locator('input[aria-labelledby="form.logo-label"]')

  // Two readiness signals before the file is handed over, and neither is a guess: the
  // cropper publishes `data-cropper-ready` once the document listener that catches the
  // chosen file is attached, and FilePond marks the field's input `filepond--browser` once
  // it has taken that input over. FilePond *replaces* the input while it mounts - the node
  // the page shipped ends up detached, a new one carries the class - and a change event
  // fired on the replaced node bubbles to nobody: not to the cropper, which listens on the
  // document, and not to the field. Handing the bytes over inside that window loses them
  // silently and leaves the dialog hidden for the whole poll.
  await expect(cropper).toHaveAttribute('data-cropper-ready', '1')
  await expect(logoInput).toHaveClass(/filepond--browser/)

  // An uploaded wordmark is what makes the panel draw a name at all: without a logo
  // Filament draws the name itself and the top bar's brand block is not there.
  await logoInput.setInputFiles({ name: 'logo.png', mimeType: 'image/png', buffer: await wordmark(page) })

  // The cropper's own readout is the receipt: it can show the picture's size only once the
  // bytes arrived and decoded, so a file that went nowhere fails here, by name, instead of
  // passing on a dialog that merely lost `hidden`.
  await expect(cropper).toBeVisible()
  await expect(cropper.locator('.cropper-size')).toContainText('400 × 100')
  await cropper.locator('.cropper-use').click()
  await expect(cropper).toHaveAttribute('data-cropper-output', /^data:image\/png/)

  // The tallest height the token allows, so a cap on the picture is the thing that shows.
  //
  // Through `setToken`, which reads the field first: the seed, or an earlier run of this
  // file, may be holding 96 already, and a field given the value it holds asks the panel for
  // nothing - the save that follows would then be waited for and never sent.
  const height = '96'

  await setToken(page, 'Hoogte van het logo (px)', height)

  // The save's receipt, read back from the instance: a hard reload of the page, and the
  // field as the panel renders it. A call the panel answered says the press arrived; only
  // this says the value reached the database, and it fails on the value rather than on a
  // request shape.
  expect(await persisted(page, 'Hoogte van het logo (px)')).toBe(height)

  // The site's own brand, for comparison: the public header draws the same component.
  await page.goto('/')

  const site = await page.locator('header [data-panel-brand]').first().evaluate((element) => {
    const style = getComputedStyle(element)

    return {
      transform: style.textTransform,
      weight: style.fontWeight,
      tracking: style.letterSpacing,
      size: style.fontSize,
      colour: style.color,
      rule: style.borderLeftWidth,
    }
  })

  for (const viewport of viewports) {
    await page.setViewportSize(viewport)
    await page.goto('/admin')

    const topBar = await page.evaluate(() => {
      const name = document.querySelector('.fi-topbar [data-panel-brand]')
      const mark = document.querySelector('img.fi-logo')

      if (name === null || mark === null) {
        return null
      }

      const nameStyle = getComputedStyle(name)
      const box = mark.getBoundingClientRect()

      // The brand colour, resolved: a token is a string, a pixel is what a person sees.
      const probe = document.createElement('span')
      probe.style.color = 'var(--vakproef-primary)'
      document.body.append(probe)
      const primary = getComputedStyle(probe).color
      probe.remove()

      // What the browser actually paints: `object-fit: contain` fits the picture inside
      // the box, so a box wider or narrower than the picture's own shape is a picture
      // drawn smaller than the box says.
      const aspect = mark.naturalWidth / mark.naturalHeight
      const painted =
        box.width / box.height > aspect ? { width: box.height * aspect, height: box.height } : { width: box.width, height: box.width / aspect }

      return {
        token: parseInt(getComputedStyle(document.documentElement).getPropertyValue('--vakproef-logo-height'), 10),
        name: {
          transform: nameStyle.textTransform,
          weight: nameStyle.fontWeight,
          tracking: nameStyle.letterSpacing,
          size: nameStyle.fontSize,
          colour: nameStyle.color,
          rule: nameStyle.borderLeftWidth,
          text: (name.textContent ?? '').trim(),
        },
        primary,
        painted: { width: Math.round(painted.width), height: Math.round(painted.height) },
        aspect: Math.round(aspect * 100) / 100,
        // The box's own shape against the picture's: a logo drawn in a box of another shape
        // is a squeezed logo, whichever way `object-fit` is worded.
        boxAspect: Math.round((box.width / box.height) * 100) / 100,
        pageWidth: document.documentElement.clientWidth,
        pageScroll: document.documentElement.scrollWidth,
      }
    })

    expect(topBar, `the top bar at ${viewport.width}x${viewport.height}`).not.toBeNull()

    // The brand's type, from the site's own rule: the admin bar used to be lower case,
    // untracked, medium-weight grey - the same words rendered as if they were a caption.
    expect(topBar!.name.transform).toBe(site.transform)
    expect(topBar!.name.transform).toBe('uppercase')
    expect(topBar!.name.weight).toBe(site.weight)

    // The tracking is the same in the unit it is written in: `.15em` resolves to a different
    // pixel count on each surface only because the panel keeps its own type step (12px, the
    // bar's `--text-xs`) where the shell's brand is 12.8px. Same rule, same em, one step
    // apart - which is the one difference left, and it is the size, not the letter spacing.
    const em = (tracking: string, size: string): number => parseFloat(tracking) / parseFloat(size)

    expect(em(topBar!.name.tracking, topBar!.name.size)).toBeCloseTo(em(site.tracking, site.size), 3)
    expect(topBar!.name.size).toBe('12px')
    expect(site.size).toBe('12.8px')
    expect(topBar!.name.colour).toBe(site.colour)
    expect(topBar!.name.rule).toBe(site.rule)
    expect(topBar!.name.colour).toBe(topBar!.primary)
    expect(topBar!.name.text.length).toBeGreaterThan(0)

    // The mark: the height token, drawn at that height. A wide wordmark inside a capped box
    // is the defect - the box says 96, the picture is 48 tall, and the Appearance page's
    // own specimen shows 96.
    expect(topBar!.token).toBe(96)
    expect(topBar!.painted.height).toBe(topBar!.token)
    expect(topBar!.painted.width).toBe(Math.round(topBar!.token * topBar!.aspect))
    expect(topBar!.boxAspect).toBeCloseTo(topBar!.aspect, 2)

    // And the page does not scroll sideways to hold it.
    expect(topBar!.pageScroll).toBeLessThanOrEqual(topBar!.pageWidth)
  }
})

// The logo the first test uploaded is the one this test measures: one file, one stack, the
// seed is reset per file and not per test.
test('the preview is one frame that fits its column, at the height the specimen shows', async ({ page }) => {
  await page.goto('/admin/appearance')

  for (const viewport of viewports) {
    await page.setViewportSize(viewport)
    await page.goto('/admin/appearance')

    const preview = page.locator('[data-specimen-frames]:visible')

    // One frame, and it is the column's: no second document parked beside it.
    await expect(preview.locator('iframe[data-specimen-width]')).toHaveCount(1)

    const measured = await page.evaluate(() => {
      const hosts = Array.from(document.querySelectorAll('[data-specimen-frames]'))
      const host = hosts.find((element) => element.getBoundingClientRect().width > 0)
      const pane = host?.closest('.fi-main') ?? null
      const frame = host?.querySelector('iframe[data-specimen-width]') ?? null

      if (host === undefined || pane === null || frame === null) {
        return null
      }

      return {
        frame: Math.round(frame.getBoundingClientRect().width),
        pane: Math.round(pane.getBoundingClientRect().width),
        paneClient: pane.clientWidth,
        paneScroll: pane.scrollWidth,
        hostClient: host.clientWidth,
        hostScroll: host.scrollWidth,
        token: parseInt(getComputedStyle(document.documentElement).getPropertyValue('--vakproef-logo-height'), 10),
      }
    })

    expect(measured, `the preview at ${viewport.width}x${viewport.height}`).not.toBeNull()
    expect(measured!.frame).toBeLessThanOrEqual(measured!.pane)
    expect(measured!.hostScroll).toBeLessThanOrEqual(measured!.hostClient)
    expect(measured!.paneScroll).toBeLessThanOrEqual(measured!.paneClient)

    // The same token, drawn the same height: the panel and the specimen agree because one
    // rule sets both, and the logo keeps its shape instead of being squeezed to fit.
    const drawn = await preview
      .frameLocator('iframe[data-specimen-width]')
      .locator('#appearance-preview .bar img.logo')
      .evaluate((element) => {
        const box = element.getBoundingClientRect()
        const aspect = element.naturalWidth / element.naturalHeight
        const painted = box.width / box.height > aspect ? { height: box.height } : { height: box.width / aspect }

        return { height: Math.round(painted.height), aspect: Math.round(aspect * 100) / 100 }
      })

    expect(drawn.height).toBe(measured!.token)
  }
})
