import { expect, type Page } from '@playwright/test';
import { freezeTurn, openBook, openReader, pages, seesPages, seesSpread, test } from '../support/book.ts';
import { makePdf } from '../support/pdf.ts';

type Point = [x: number, y: number];

/** Real touches, which only Chromium lets a test make. */
async function touch(page: Page, ways: Point[][]): Promise<void> {
  const session = await page.context().newCDPSession(page);
  const at = (step: number) => ways.map((way, id) => ({ x: way[step]![0], y: way[step]![1], id }));
  await session.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: at(0) });
  for (let step = 1; step < ways[0]!.length; step++) {
    await session.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: at(step) });
    await page.waitForTimeout(16);
  }
  await session.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
}
const way = (from: Point, to: Point, steps = 8): Point[] => Array.from({ length: steps + 1 }, (_, i) => [
  from[0] + (to[0] - from[0]) * i / steps, from[1] + (to[1] - from[1]) * i / steps]);

test('one page fills the phone, and taps turn it', async ({ page, site }) => {
  await openBook(page, site, pages(5));
  await seesSpread(page, '1 1');
  await page.touchscreen.tap(300, 350);
  await seesSpread(page, '2 2');
  await page.touchscreen.tap(40, 350);
  await seesSpread(page, '1 1');
  await openBook(page, site, pages(5), { direction: 'rtl' });
  await page.touchscreen.tap(60, 350);
  await seesSpread(page, '2 2');
});

test('the page that turns is not empty', async ({ page, site }) => {
  await openBook(page, site, pages(6), { page: 3 });
  await seesSpread(page, '3 3');
  await freezeTurn(page, 120);
  await expect.poll(() => page.evaluate(() => {
    const moving = [...document.querySelectorAll<HTMLElement>('.fbk-leaf')].filter((leaf) => /rotate/.test(leaf.style.transform));
    return moving.length > 0 && moving.every((leaf) => {
      const canvas = leaf.querySelector('canvas')!;
      return canvas.getContext('2d')!.getImageData(canvas.width / 2, canvas.height / 2, 1, 1).data[3] === 255;
    });
  })).toBe(true);
});

test('a double tap zooms', async ({ page, site }) => {
  await openBook(page, site, pages(5));
  await seesSpread(page, '1 1');
  await page.touchscreen.tap(200, 350);
  await page.touchscreen.tap(200, 350);
  await expect.poll(() => page.evaluate(() => window.viewer.zoom)).toBe(2.5);
  await seesPages(page, [1]);
});

test.describe('fingers', () => {
  test.skip(({ browserName }) => browserName !== 'chromium', 'Only Chromium lets a test move fingers.');

  test('a swipe turns the page, in both directions of reading', async ({ page, site }) => {
    await openBook(page, site, pages(5));
    await touch(page, [way([200, 400], [100, 405], 4)]);
    await seesSpread(page, '2 2');
    await touch(page, [way([200, 400], [300, 405], 4)]);
    await seesSpread(page, '1 1');
    await openBook(page, site, pages(5), { direction: 'rtl', view: 'single' });
    await touch(page, [way([200, 400], [300, 405], 4)]);
    await seesSpread(page, '2 2');
  });

  test('two fingers zoom, and pinching back closes the zoom', async ({ page, site }) => {
    for (const view of ['book', 'scroll'] as const) {
      await openBook(page, site, pages(5), { view, page: 2 });
      await seesSpread(page, '2 2');
      await touch(page, [way([180, 350], [80, 350]), way([230, 350], [330, 350])]);
      await expect.poll(() => page.evaluate(() => window.viewer.zoom), view).toBeGreaterThan(2);
      await seesPages(page, [2]);
      await touch(page, [way([80, 350], [190, 350]), way([330, 350], [220, 350])]);
      await expect.poll(() => page.evaluate(() => window.viewer.zoom), view).toBe(1);
      expect(await page.evaluate(() => visualViewport!.scale), 'the site itself is not zoomed').toBe(1);
    }
  });

  test('up and down scrolls the site past the book', async ({ page, site }) => {
    await openBook(page, site, pages(5));
    await page.evaluate(() => { document.body.style.paddingBottom = '2000px'; });
    await touch(page, [way([200, 500], [205, 200], 12)]);
    await expect.poll(() => page.evaluate(() => scrollY)).toBeGreaterThan(100);
    await seesPages(page, [1]);
  });
});

test('the bar fits, and the side covers the book', async ({ page, site }) => {
  await openReader(page, site, makePdf(pages(9), 0, [{ title: 'Middle', page: 5 }]));
  await page.setViewportSize({ width: 320, height: 600 });
  const bar = page.locator('.fbk-bar');
  expect(await bar.evaluate((e) => [e.scrollWidth, ...[...e.querySelectorAll('.fbk-side > button, .fbk-pager > *')].map((b) => b.getBoundingClientRect().right)].every((x) => x <= 320))).toBe(true);
  await page.getByRole('button', { name: 'More' }).tap();
  await page.getByRole('button', { name: 'Zoom in' }).tap();
  await expect.poll(() => page.evaluate(() => window.viewer.zoom)).toBe(1.5);
  await page.getByRole('button', { name: 'Fit the page' }).tap();
  await expect(page.getByRole('radio')).toHaveCount(0);
  await page.getByRole('button', { name: 'Pages and contents' }).tap();
  expect((await page.locator('.fbk-sidebar:not(.fbk-search)').boundingBox())!.width).toBe(320);
  await page.getByRole('button', { name: 'Page 4' }).tap();
  await expect(page.locator('.fbk-sidebar:not(.fbk-search)')).toBeHidden();
  await seesPages(page, [4]);
});
