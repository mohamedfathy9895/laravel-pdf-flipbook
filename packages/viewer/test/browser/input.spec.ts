import { expect, type Page } from '@playwright/test';
import { current, look, openBook, pages, seesPages, seesSpread, test } from '../support/book.ts';

const zoom = (page: Page): Promise<number> => page.evaluate(() => window.viewer.zoom);

test('the arrow keys follow the direction of the book', async ({ page, site }) => {
  await openBook(page, site, pages(7));
  await page.keyboard.press('ArrowRight');
  await page.waitForTimeout(100);
  await seesPages(page, [1]);
  await page.locator('#book').focus();
  await page.keyboard.press('ArrowRight');
  await seesPages(page, [2, 3]);
  await page.keyboard.press('End');
  await seesPages(page, [6, 7]);
  await page.keyboard.press('PageUp');
  await seesPages(page, [4, 5]);
  await openBook(page, site, pages(7), { direction: 'rtl' });
  await page.locator('#book').focus();
  await page.keyboard.press('ArrowLeft');
  await seesPages(page, [2, 3]);
  await page.keyboard.press('ArrowRight');
  await seesPages(page, [1]);
});

test('a click turns the page on that side', async ({ page, site }) => {
  await openBook(page, site, pages(7), { page: 2 });
  await seesSpread(page, '2 3');
  await page.mouse.click(800, 350);
  await seesPages(page, [4, 5]);
  await page.mouse.click(400, 350);
  await seesPages(page, [2, 3]);
  await openBook(page, site, pages(7), { page: 2, direction: 'rtl' });
  await page.mouse.click(400, 350);
  await seesPages(page, [4, 5]);
});

for (const direction of ['ltr', 'rtl'] as const) {
  test(`a page follows the mouse, ${direction}`, async ({ page, site }) => {
    const x = (at: number): number => (direction === 'ltr' ? at : 1200 - at);
    await openBook(page, site, pages(8), { page: 2, direction });
    await seesSpread(page, direction === 'ltr' ? '2 3' : '3 2');
    await expect.poll(() => page.locator('.fbk-paper canvas').count()).toBe(8);
    await page.mouse.move(x(1000), 600);
    await page.mouse.down();
    await page.mouse.move(x(700), 500, { steps: 6 });
    await expect.poll(async () => (await look(page, [[x(1050), 600]]))[0], 'the page below is seen').toBe('5');
    // Let go before the middle: it falls back.
    await page.waitForTimeout(250);
    await page.mouse.up();
    await page.waitForTimeout(900);
    await seesPages(page, [2, 3]);
    await page.mouse.move(x(1000), 600);
    await page.mouse.down();
    await page.mouse.move(x(300), 500, { steps: 8 });
    await page.waitForTimeout(250);
    await page.mouse.up();
    await seesPages(page, [4, 5]);
    await seesSpread(page, direction === 'ltr' ? '4 5' : '5 4');
  });
}

test('a double click zooms in on that place, and out again', async ({ page, site }) => {
  await openBook(page, site, pages(5), { page: 2 });
  await seesSpread(page, '2 3');
  await page.mouse.dblclick(900, 600);
  await expect.poll(() => zoom(page)).toBe(2.5);
  await seesPages(page, [2, 3]);
  expect((await look(page, [[900, 600], [150, 600]]))).toEqual(['3', '3']);
  const sharp = (): Promise<number> => page.evaluate(() => Math.max(...[...document.querySelectorAll<HTMLCanvasElement>('.fbk-stage canvas')].map((c) => c.width)));
  await expect.poll(sharp, 'drawn again, larger').toBeGreaterThan(1000);
  await page.mouse.move(600, 300);
  await page.mouse.down();
  await page.mouse.move(1150, 300, { steps: 4 });
  await page.mouse.up();
  expect((await look(page, [[300, 300]]))[0], 'dragging moves the pages').toBe('2');
  await page.evaluate(() => window.viewer.next());
  await seesPages(page, [4, 5]);
  await expect.poll(async () => (await look(page, [[600, 600]]))[0]).toBe('4');
  await page.mouse.dblclick(600, 600);
  await expect.poll(() => zoom(page)).toBe(1);
  await seesSpread(page, '4 5');
});

test('zooms with the keys and with the wheel, in every view', async ({ page, site, browserName }) => {
  await openBook(page, site, pages(5));
  await page.locator('#book').focus();
  await page.keyboard.press('+');
  await page.keyboard.press('+');
  expect(await zoom(page)).toBe(2.25);
  await page.keyboard.press('Escape');
  expect(await zoom(page)).toBe(1);
  for (const view of ['single', 'scroll'] as const) {
    await page.evaluate((name) => { window.viewer.setView(name); window.viewer.goTo(3); }, view);
    await page.mouse.move(600, 300);
    await page.keyboard.down('Control');
    await page.mouse.wheel(0, -100);
    await page.keyboard.up('Control');
    await expect.poll(() => zoom(page), browserName).toBeGreaterThan(1.2);
    expect((await current(page))).toEqual([3]);
    await expect.poll(async () => (await look(page, [[600, 300]]))[0]).toBe('3');
    await page.evaluate(() => window.viewer.setZoom(1));
    expect(await zoom(page)).toBe(1);
  }
});

test('people who want less movement get none', async ({ page, site }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await openBook(page, site, pages(5));
  expect(await page.evaluate(() => { window.viewer.next(); return window.viewer.pages; })).toEqual([2, 3]);
});
