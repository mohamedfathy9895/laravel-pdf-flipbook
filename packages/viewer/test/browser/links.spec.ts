import { expect } from '@playwright/test';
import { current, openBook, seesPages, seesSpread, test } from '../support/book.ts';

const book = [
  {},
  { links: [
    { rect: [100, 300, 300, 400], does: '/A << /S /URI /URI (https://example.com/shop) >>' },
    { rect: [100, 200, 300, 260], does: '/Dest [@6 /Fit]' },
    { rect: [100, 100, 300, 160], does: '/A << /S /URI /URI (javascript:document.title=1) >>' },
    { rect: [100, 50, 300, 90], does: '/A << /S /JavaScript /JS (app.alert\\(1\\)) >>' },
    { rect: [100, 10, 300, 40], does: '/A << /S /Launch /F (calc.exe) >>' },
  ] },
  { links: [
    { rect: [100, 300, 300, 400], does: '/A << /S /URI /URI (mailto:me@example.com) >>' },
    { rect: [100, 200, 300, 260], does: '/Dest /last' },
    { rect: [100, 100, 300, 160], does: '/A << /S /Named /N /FirstPage >>' },
    { rect: [100, 10, 300, 40], does: '/Dest /nowhere' },
  ] },
  {}, {}, {}, {},
];

for (const direction of ['ltr', 'rtl'] as const) {
  test(`links lead to other pages and sites, ${direction}`, async ({ page, site }) => {
    await openBook(page, site, book, { page: 2, direction });
    await seesSpread(page, direction === 'ltr' ? '2 3' : '3 2');
    const links = page.locator('.fbk-link:visible');
    await expect(links, 'without the unsafe ones').toHaveCount(6);
    const shop = page.getByRole('link', { name: 'example.com/shop (opens in a new window)' });
    await expect(shop).toHaveAttribute('href', 'https://example.com/shop');
    await expect(shop).toHaveAttribute('rel', 'noopener');
    await expect(page.locator('a[href="mailto:me@example.com"]')).not.toHaveAttribute('target');
    // In the place that the PDF gives, also in a mirrored book.
    const paper = (await page.locator('.fbk-paper[data-page="2"]').boundingBox())!;
    const box = (await shop.boundingBox())!;
    expect((box.x - paper.x) / paper.width).toBeCloseTo(100 / 600, 2);
    expect((box.y - paper.y) / paper.height).toBeCloseTo(400 / 800, 2);

    const inside = page.locator('.fbk-paper[data-page="2"] button.fbk-link');
    await inside.click();
    await seesPages(page, [6, 7]);
    await page.evaluate(() => window.viewer.goTo(3));
    const others = page.locator('.fbk-paper[data-page="3"] button.fbk-link');
    await others.nth(2).click();
    await page.waitForTimeout(400);
    await seesPages(page, [2, 3]);
    await others.nth(1).focus();
    await page.keyboard.press('Enter');
    await seesPages(page, [1]);
    await page.evaluate(() => window.viewer.goTo(3));
    await others.nth(0).click();
    await seesPages(page, [6, 7]);
  });
}

test('a page can be dragged by its links, which then do not open', async ({ page, site }) => {
  await openBook(page, site, book, { page: 2 });
  const inside = page.locator('.fbk-paper[data-page="3"] button.fbk-link').first();
  await inside.waitFor();
  const { x, y } = (await inside.boundingBox())!;
  await page.mouse.move(x + 20, y + 10);
  await page.mouse.down();
  await page.mouse.move(x + 60, y + 12, { steps: 4 });
  await page.waitForTimeout(400);
  await page.mouse.up();
  await page.waitForTimeout(900);
  expect(await current(page)).toEqual([2, 3]);
  // The next click works.
  await inside.click();
  await seesPages(page, [6, 7]);
});

test('links work in every view and while zoomed', async ({ page, site }) => {
  for (const view of ['single', 'scroll'] as const) {
    await openBook(page, site, book, { page: 2, view });
    await page.locator('.fbk-paper[data-page="2"] button.fbk-link').click();
    await seesPages(page, [6]);
  }
  await openBook(page, site, book, { page: 2 });
  await seesSpread(page, '2 3');
  await page.evaluate(() => window.viewer.setZoom(1.2));
  const zoomed = page.locator('.fbk-zoom button.fbk-link');
  await expect(zoomed).toHaveCount(4);
  // Those below are hidden from the Tab key.
  await page.locator('#book').focus();
  await page.keyboard.press('Tab');
  expect(await page.evaluate(() => document.activeElement!.closest('.fbk-zoom') !== null)).toBe(true);
  await zoomed.first().click();
  await seesPages(page, [6, 7]);
});

test('links on double pages', async ({ page, site }) => {
  await openBook(page, site, [{}, { width: 1200, double: true, links: [{ rect: [700, 300, 900, 400], does: '/Dest [@1 /Fit]' }] }, {}], { page: 2 });
  await seesSpread(page, '2 2R');
  const link = page.locator('.fbk-link:visible');
  await expect(link).toHaveCount(1);
  expect((await link.boundingBox())!.x).toBeGreaterThan(600);
  await link.click();
  await seesPages(page, [1]);
});
