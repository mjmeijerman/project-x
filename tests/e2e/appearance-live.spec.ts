import { expect, test, type Page } from './support/admin-session'

/*
 * A save on Weergave is visible before the hand leaves the mouse.
 *
 * The operator, twice: "ik moet ook nog steeds refreshen als ik een weergave item wijzig.
 * Ik wijzig, druk op opslaan en zie de wijziging niet. Ik refresh en dan zie ik de wijziging
 * pas." Every other assertion in this repository reads the markup the next request would
 * send; this one reads what the browser is showing *now*, because that is the thing that was
 * wrong. Nothing here reloads the page between the save and the measurement, and a
 * navigation would fail the URL check at the end.
 *
 * The tokens block was already swapped on save (feat/ui-live). What was still baked into the
 * layout - the panel's ten-shade colour scale, the tab icon, the panel's brand mark - moved
 * only on the next request, and this file is what says so from the outside.
 */

type Shown = {
  /** The variable Filament paints its buttons with, resolved, not the markup. */
  primary600: string
  /** A primary button's own background: the pixel the operator looked at. */
  button: string
  /** A card's corner, which is the radius token at a step. */
  radius: string
  density: string
  row: string
  dark: boolean
  /** The page's own surface, which follows the dark class. */
  surface: string
  name: string
  /** The panel's logo, as the browser holds it: the URL, and the height it was painted at. */
  logo: string
  logoHeight: string
  icons: string[]
}

/** Everything at once, from the page as it stands: one round trip, one moment in time. */
const shown = (page: Page): Promise<Shown> =>
  page.evaluate(() => {
    const style = (element: Element | null): CSSStyleDeclaration | null =>
      element === null ? null : getComputedStyle(element)

    const root = getComputedStyle(document.documentElement)
    const save = document.querySelector('.fi-btn')
    const card = document.querySelector('.fi-section')
    const mark = document.querySelector<HTMLImageElement>('img.fi-logo')

    return {
      primary600: root.getPropertyValue('--primary-600').trim(),
      button: style(save)?.backgroundColor ?? '',
      radius: style(card)?.borderTopLeftRadius ?? '',
      density: root.getPropertyValue('--vakproef-density').trim(),
      row: root.getPropertyValue('--vakproef-density-row').trim(),
      dark: document.documentElement.classList.contains('dark'),
      surface: style(document.querySelector('.fi-body'))?.backgroundColor ?? '',
      name:
        (
          document.querySelector('[data-panel-brand]') ??
          // Without a logo the panel draws the name itself, and there is no second element
          // to carry it: either shape has to follow the save.
          document.querySelector('.fi-logo')
        )?.textContent?.trim() ?? '',
      logo: mark?.src ?? '',
      logoHeight: mark === null ? '' : (getComputedStyle(mark).height ?? ''),
      icons: Array.from(document.querySelectorAll('head link[rel="icon"], head link[rel="apple-touch-icon"]')).map(
        (link) => link.getAttribute('href') ?? '',
      ),
    }
  })

/** The appearance form's two uploads, by the label each field belongs to. */
type Upload = 'icon' | 'logo'

const field = (page: Page, upload: Upload) =>
  page.locator('.fi-fo-file-upload').filter({ has: page.locator(`input[aria-labelledby="form.${upload}-label"]`) })

const fileInput = (page: Page, upload: Upload) =>
  field(page, upload).locator(`input[aria-labelledby="form.${upload}-label"]`)

/** The cropper that owns one of those fields, never the other one beside it. */
const uploadCropper = (page: Page, upload: Upload) =>
  page.locator(upload === 'icon' ? '#favicon-cropper' : '#logo-cropper')

/**
 * The form is bound, and this is the page saying so.
 *
 * Everything the operator touches here is Livewire's: `wire:model.blur` on the text and
 * number fields, `x-model` with `x-on:blur` on the colour pickers, `wire:click` on Save.
 * Those listeners are attached when the runtime starts and not before, and Livewire
 * publishes that moment itself: `initialRenderIsFinished` is set in the tick after
 * `Alpine.start()`, which is what walks the form and binds it. A control driven inside
 * that window keeps the value the server sent - the typing reaches nobody and the save
 * that follows writes the old one - which is the same shape as the field the bytes went
 * into before FilePond had taken it over.
 */
async function bound(page: Page): Promise<void> {
  await page.waitForFunction(
    () =>
      (window as unknown as { Livewire?: { initialRenderIsFinished?: boolean } }).Livewire
        ?.initialRenderIsFinished === true,
  )
}

/**
 * The two readiness signals the page publishes before a field may be handed a file, the
 * same pair `panel-brand.spec.ts` waits for since #76, and neither of them a guess.
 *
 * The cropper sets `data-cropper-ready="1"` on its own element once the document listener
 * that keeps the chosen file away from the upload library is attached, and FilePond marks
 * the field's input `filepond--browser` once it has taken that input over. FilePond
 * *replaces* the input while it mounts: the node the page shipped ends up detached and a
 * new one inside `.filepond--root` carries the class. A cropper that recorded the shipped
 * node - which is what the document listener does when the change arrives early - hands
 * the cropped file to a node nobody listens on, the field never gets an item, and the
 * dialog closes over a file that went nowhere. Nothing on the page reports an error.
 */
async function fieldReady(page: Page, upload: Upload) {
  const cropper = uploadCropper(page, upload)
  const input = fileInput(page, upload)

  await expect(cropper).toHaveAttribute('data-cropper-ready', '1')
  await expect(input).toHaveClass(/filepond--browser/)

  return { cropper, input }
}

test('a save on Weergave reaches the page that saved it, without a reload', async ({ page }) => {
  await page.goto('/admin/appearance')

  await bound(page)

  const before = await shown(page)

  // The file first, while the page is the one the request served: the cropper binds itself
  // to the document once, and a field that has already been edited has been morphed.
  //
  // A square, so the crop is accepted as offered rather than dragged.
  const square = await page.evaluate(() => {
    const canvas = document.createElement('canvas')

    canvas.width = 64
    canvas.height = 64

    const context = canvas.getContext('2d')!

    context.fillStyle = '#c81e1e'
    context.fillRect(0, 0, 64, 64)

    return canvas.toDataURL('image/png')
  })

  const icon = await fieldReady(page, 'icon')

  await icon.input.setInputFiles({
    name: 'favicon.png',
    mimeType: 'image/png',
    buffer: Buffer.from(square.replace(/^data:image\/png;base64,/, ''), 'base64'),
  })

  // A raster file is the cropper's, not the field's: it takes the change event before the
  // upload library sees it, and hands the field the square that was chosen. The operator
  // presses the same button. The cropper's own readout is the receipt that the bytes
  // arrived and decoded, so a file that went nowhere fails here, by name, instead of
  // passing on a dialog that merely lost `hidden`.
  await expect(icon.cropper).toBeVisible()
  await expect(icon.cropper.locator('.cropper-size')).toContainText('64 × 64')
  await icon.cropper.locator('.cropper-use').click()

  // The renditions are written before the row is updated, so the save waits for the field
  // to have taken the file rather than for a fixed pause.
  await expect(field(page, 'icon').locator('.filepond--item').first()).toHaveAttribute(
    'data-filepond-item-state',
    'processing-complete',
  )

  // A colour far from the shipped green, a name that shares no word with the old one, a
  // radius at a value the panel does not use anywhere, the other density, and the other
  // mode: every one of them is visible in a different way, and a fix that only moves the
  // custom property passes the first assertion and none of the others.
  //
  // The label carries a required marker in its text, so the name is matched loosely; the
  // brand field is the first `Naam` on the page.
  await page.getByLabel('Naam').first().fill('Kliniek Zonnewende')
  await page.getByLabel('Primair').first().fill('#c81e1e')
  await page.getByLabel('Afronding (px)').first().fill('20')
  await page.getByLabel('Dichtheid').first().selectOption('roomy')
  await page.getByLabel('Standaardweergave').first().selectOption('dark')

  await Promise.all([
    page.waitForResponse(
      (response) => response.url().includes('/livewire/update') && response.ok() && (response.request().postData() ?? '').includes('save'),
    ),
    page.getByRole('button', { name: 'Opslaan' }).first().click(),
  ])

  // No `page.goto`, no `page.reload`, no waiting for the next request: what follows is the
  // page the operator is looking at, a moment after the click.

  // The panel's own palette: Filament paints from `--primary-600`, and it used to be a
  // colour computed when the layout rendered - the reason the buttons kept the old hue.
  await expect.poll(async () => (await shown(page)).primary600).not.toBe(before.primary600)

  // And the pixel: a primary button is the thing the operator saw stay green.
  await expect.poll(async () => (await shown(page)).button).not.toBe(before.button)

  // The radius, at a card's corner rather than in the token.
  await expect.poll(async () => (await shown(page)).radius).toBe('20px')

  // Density is two variables and one row height, so the row is what proves the rule ran.
  await expect.poll(async () => (await shown(page)).density).toBe('roomy')
  await expect.poll(async () => (await shown(page)).row).toBe('1.15rem')

  // Mode: the class Filament's own switch sets, and a surface that answers it.
  await expect.poll(async () => (await shown(page)).dark).toBe(true)
  await expect.poll(async () => (await shown(page)).surface).not.toBe(before.surface)

  // The brand, in the panel's top bar, after a save and not after a refresh.
  await expect.poll(async () => (await shown(page)).name).toBe('Kliniek Zonnewende')

  // The tab icon: the four links the pages emit, from the file that was just saved, and not
  // the layout's single frozen `.ico`.
  await expect.poll(async () => (await shown(page)).icons).not.toEqual(before.icons)
  await expect.poll(async () => (await shown(page)).icons.some((href) => href.includes('favicon-32.png'))).toBe(true)

  expect(new URL(page.url()).pathname).toBe('/admin/appearance')
})

/**
 * Hands the logo field a wide, flat picture - a mark, not a square - and lets the cropper
 * hand the frame back to the field.
 *
 * The cropper binds itself to the document once, on load, and takes the change event before
 * the upload library sees it (the same reason the favicon in the first test is uploaded
 * before anything is edited). Every caller here loads the page first, so the cropper holding
 * the file is the one this document has - and waits for the same two readiness signals the
 * first test waits for, because "on load" and "mounted" are two different moments here.
 */
async function uploadLogo(page: Page, colour: string, width: number): Promise<void> {
  const data = await page.evaluate(
    ({ colour, width }) => {
      const canvas = document.createElement('canvas')

      canvas.width = width
      canvas.height = Math.round(width / 4)

      const context = canvas.getContext('2d')!

      context.fillStyle = colour
      context.fillRect(0, 0, canvas.width, canvas.height)

      return canvas.toDataURL('image/png')
    },
    { colour, width },
  )

  const logo = await fieldReady(page, 'logo')

  await logo.input.setInputFiles({
    name: 'logo.png',
    mimeType: 'image/png',
    buffer: Buffer.from(data.replace(/^data:image\/png;base64,/, ''), 'base64'),
  })

  // The cropper's own readiness mark, then its readout as the receipt that the bytes arrived
  // and decoded, then the operator's button: the crop it publishes is what the field uploads,
  // so the file it hands over is the thing to wait for and not the button's clock.
  await expect(logo.cropper).toBeVisible()
  await expect(logo.cropper.locator('.cropper-size')).toContainText(`${width} × ${Math.round(width / 4)}`)
  await logo.cropper.locator('.cropper-use').click()
  await expect(logo.cropper).toHaveAttribute('data-cropper-output', /^data:image\/png/)

  await expect(field(page, 'logo').locator('.filepond--item').first()).toHaveAttribute(
    'data-filepond-item-state',
    'processing-complete',
  )
}

/** Clicks Save and waits for the request that carries it, and for its answer. */
async function save(page: Page): Promise<void> {
  const saving = page.waitForRequest(
    (request) =>
      request.url().includes('/livewire/update') &&
      request.method() === 'POST' &&
      (request.postData() ?? '').includes('"save"'),
  )

  await page.getByRole('button', { name: 'Opslaan' }).first().click()

  const response = await (await saving).response()

  if (response === null || !response.ok()) {
    throw new Error(`The save answered ${response?.status() ?? 'nothing'}.`)
  }
}

/*
 * The height of the logo, from the field the operator changes.
 *
 * "ik wijzig hoogte van het logo en afronding. Afronding zie je gelijk, hoogte van het logo
 * na refresh" - and the reason was the same one as the colours: the height was copied into
 * an inline style while the layout rendered, and a Livewire save never re-renders the layout.
 * A navigation between the save and the measurement would hide exactly that defect, so there
 * is none, and the URL is checked at the end to prove it.
 */
test('the logo’s height follows a save without a reload', async ({ page }) => {
  await page.goto('/admin/appearance')

  await bound(page)

  // The height needs something to be applied to: an instance with no logo draws its name,
  // and a `img.fi-logo` is what the panel paints a height on.
  await uploadLogo(page, '#1d4ed8', 400)
  await save(page)

  // A page served with the logo in it: this is the markup a visitor gets, not the fragment a
  // save patched into a layout that was rendered without one.
  await page.goto('/admin/appearance')

  await bound(page)

  const before = await shown(page)

  expect(before.logo).toContain('/brand/')
  expect(before.logoHeight).not.toBe('72px')

  await page.getByLabel('Hoogte van het logo (px)').first().fill('72')
  await save(page)

  await expect.poll(async () => (await shown(page)).logoHeight).toBe('72px')

  expect(new URL(page.url()).pathname).toBe('/admin/appearance')
})

/*
 * A new upload is a new URL.
 *
 * The brand route answers `max-age=300` and the file names under it never change, so a URL
 * that stays the same is five minutes of the old logo and a hard refresh the only cure. The
 * assertion is the URL and not the bytes: two different URLs are what lets the browser fetch
 * the second one at all.
 */
test('a new logo is a new URL, so the browser cannot keep the old one', async ({ page }) => {
  await page.goto('/admin/appearance')

  await bound(page)

  await uploadLogo(page, '#1d4ed8', 400)
  await save(page)

  await page.goto('/admin/appearance')

  await bound(page)

  const before = await shown(page)

  expect(before.logo).toContain('/brand/')

  // A second mark, a different picture, the same file names on the disk: without a version
  // the URL would be identical and the panel would keep showing the first one.
  await uploadLogo(page, '#15803d', 520)
  await save(page)

  await expect.poll(async () => (await shown(page)).logo).not.toBe(before.logo)

  expect(new URL(page.url()).pathname).toBe('/admin/appearance')
})

/*
 * The specimen is a document of its own.
 *
 * The preview used to be markup inside the panel's page: Filament's own reset, its font
 * stack and its `:root` variables applied to the shell it was imitating, the shell's rules
 * applied to the panel around it, and the "phone" the admin was shown was the width of
 * their own window. An admin approved a colour on a page no learner ever opens.
 *
 * What is asserted here cannot be asserted in the markup: that the frame is the shell's own
 * document (the panel's furniture is not inside it), that it is the width of the column it
 * is drawn in so nothing in the panel scrolls sideways, that its media query answers the
 * width the frame was given rather than the window's, and that a colour typed in the form
 * arrives in the frame without a save and without a reload - never in the panel around it.
 */

/** The frame's own paint: the token the draft sets, and the pixel it produces. */
const specimenPaint = async (
  frame: ReturnType<Page['frameLocator']>,
): Promise<{ token: string; pixel: string; value: string; narrow: boolean }> =>
  frame
    .locator('#appearance-preview')
    .evaluate((element) => {
      const style = getComputedStyle(element)

      return {
        token: style.getPropertyValue('--vakproef-bg').trim(),
        pixel: style.backgroundColor,
        value: element.querySelector('code[data-specimen-value="bg"]')?.textContent?.trim() ?? '',
        // The shell's own narrow breakpoint, answered by the frame's viewport.
        narrow: window.matchMedia('(max-width: 40rem)').matches,
      }
    })

test('the specimen lives in a frame of its own, and a typed colour paints it without a save', async ({ page }) => {
  await page.goto('/admin/appearance')

  // The colour field is a picker, and a picker is Alpine's: `x-model` holds what is typed
  // and `x-on:blur` is what sends it. Neither exists until the runtime has started, so the
  // typing waits for the page to say it has - otherwise the frame below is measured on a
  // draft the typing never reached.
  await bound(page)

  // The tab that is on screen: both modes are rendered, each with its own frame.
  const specimen = page.locator('[data-specimen-frames]:visible')
  const frame = specimen.frameLocator('iframe[data-specimen-width]')

  // One frame, not a pair. Two fixed frames bought their honesty at the price of a page
  // that scrolled sideways: a 1280 px document beside a ~900 px column.
  await expect(specimen.locator('iframe[data-specimen-width]')).toHaveCount(1)

  // A frame, not a page: the shell's own stylesheet is what makes the swatches visible, and
  // the panel's furniture is not in the document at all.
  await expect(frame.locator('#appearance-preview .specimen-swatches')).toBeVisible()
  await expect(frame.locator('.fi-sidebar')).toHaveCount(0)

  // And the sheet is not in the admin's own document: what the panel holds is the draft as
  // data, so the shell's rules cannot reach the page that is previewing it.
  await expect(page.locator('#appearance-preview')).toHaveCount(0)

  // The frame is its column: never wider than the box that holds it, and nothing in the
  // panel scrolls sideways to show it. Measured, because "fits" is a number here.
  const box = await page.evaluate(() => {
    const hosts = Array.from(document.querySelectorAll('[data-specimen-frames]'))
    // The tab that is on screen: the other mode's frame is rendered and display:none.
    const host = hosts.find((element) => element.getBoundingClientRect().width > 0) ?? hosts[0]

    if (host === undefined) {
      return null
    }

    const pane = host.closest('.fi-main')
    const frameElement = host.querySelector('iframe[data-specimen-width]')

    if (frameElement === null || pane === null) {
      return null
    }

    return {
      frameWidth: Math.round(frameElement.getBoundingClientRect().width),
      paneWidth: Math.round(pane.getBoundingClientRect().width),
      paneClient: pane.clientWidth,
      paneScroll: pane.scrollWidth,
      hostClient: host.clientWidth,
      hostScroll: host.scrollWidth,
    }
  }).catch(() => null)

  expect(box).not.toBeNull()
  expect(box!.frameWidth).toBeLessThanOrEqual(box!.paneWidth)
  expect(box!.hostScroll).toBeLessThanOrEqual(box!.hostClient)
  expect(box!.paneScroll).toBeLessThanOrEqual(box!.paneClient)

  // The shell's own narrow breakpoint, answered by the frame's viewport and not the admin's:
  // 40rem folds the header and the cards, and the frame is the width it was really given.
  expect((await specimenPaint(frame)).narrow).toBe(box!.frameWidth < 640)

  const before = await specimenPaint(frame)
  const panelBefore = await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--vakproef-bg').trim())

  // A colour far from the shipped one, typed the way an admin types it: the field is live
  // on blur, and the request that leaves is the typing's own - never a save.
  const background = page.getByLabel('Achtergrond').first()

  await background.fill('#c81e1e')
  await background.blur()

  await expect.poll(async () => (await specimenPaint(frame)).token).toBe('#c81e1e')
  await expect.poll(async () => (await specimenPaint(frame)).pixel).not.toBe(before.pixel)

  // The sheet itself moved with it, not only the custom property: a swatch that still shows
  // the old value while the colour next to it is new is a different lie.
  await expect.poll(async () => (await specimenPaint(frame)).value).toBe('#c81e1e')

  // Scoped, still: the draft repaints the preview and nothing around it, and the page the
  // admin is on was never reloaded to see it.
  expect(await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--vakproef-bg').trim())).toBe(panelBefore)
  expect(new URL(page.url()).pathname).toBe('/admin/appearance')
})
