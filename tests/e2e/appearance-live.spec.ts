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
      icons: Array.from(document.querySelectorAll('head link[rel="icon"], head link[rel="apple-touch-icon"]')).map(
        (link) => link.getAttribute('href') ?? '',
      ),
    }
  })

test('a save on Weergave reaches the page that saved it, without a reload', async ({ page }) => {
  await page.goto('/admin/appearance')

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

  await page.locator('input[aria-labelledby="form.icon-label"]').setInputFiles({
    name: 'favicon.png',
    mimeType: 'image/png',
    buffer: Buffer.from(square.replace(/^data:image\/png;base64,/, ''), 'base64'),
  })

  // A raster file is the cropper's, not the field's: it takes the change event before the
  // upload library sees it, and hands the field the square that was chosen. The operator
  // presses the same button.
  await expect(page.locator('#favicon-cropper')).toBeVisible()
  await page.locator('#favicon-cropper .cropper-use').click()

  // The renditions are written before the row is updated, so the save waits for the field
  // to have taken the file rather than for a fixed pause.
  const field = page.locator('.fi-fo-file-upload').filter({ has: page.locator('input[aria-labelledby="form.icon-label"]') })

  await expect(field.locator('.filepond--item').first()).toHaveAttribute('data-filepond-item-state', 'processing-complete')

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
