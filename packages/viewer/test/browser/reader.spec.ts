import { AxeBuilder } from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';
import { openReader, seesPages, seesSpread, test } from '../support/book.ts';
import { makePdf } from '../support/pdf.ts';

const book = makePdf(Array.from({ length: 9 }, (_, i) => ({ text: `Words of page ${i + 1}`, ...(i === 1 ? { links: [{ rect: [100, 100, 300, 160], does: '/Dest [@6 /Fit]' }] } : {}) })), 0,
  [{ title: 'Opening', page: 1 }, { title: 'Middle', page: 5 }, { title: 'End', page: 9 }]);
const named = (page: Page, name: string) => page.getByRole('button', { name, exact: true });
const field = (page: Page) => page.getByRole('textbox', { name: 'Go to page' });

async function audit(page: Page): Promise<void> {
  const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
  expect(violations.map(({ id, nodes }) => [id, nodes.map(({ html, failureSummary }) => `${html} ${failureSummary}`)])).toEqual([]);
}

test('the bar turns pages, zooms and changes the view', async ({ page, site }) => {
  await openReader(page, site, book);
  await expect(field(page)).toHaveValue('1');
  await expect(named(page, 'Previous page')).toHaveAttribute('aria-disabled', 'true');
  await named(page, 'Next page').click();
  await seesPages(page, [2, 3]);
  await expect(field(page)).toHaveValue('2-3');
  await field(page).fill('٧');
  await field(page).press('Enter');
  await seesPages(page, [6, 7]);
  await field(page).fill('nonsense');
  await field(page).press('Enter');
  await expect(field(page)).toHaveValue('6-7');

  await expect(named(page, 'Fit the page')).toBeHidden();
  await named(page, 'Zoom in').click();
  expect(await page.evaluate(() => window.viewer.zoom)).toBe(1.5);
  await named(page, 'Fit the page').click();
  expect(await page.evaluate(() => window.viewer.zoom)).toBe(1);

  await named(page, 'More').click();
  await page.getByRole('radio', { name: 'Single page' }).check();
  expect(await page.evaluate(() => window.viewer.view)).toBe('single');
  await page.keyboard.press('Escape');
  await expect(page.getByRole('radio')).toHaveCount(0);
  await expect(named(page, 'More')).toBeFocused();
});

test('everything can be done with the keyboard', async ({ page, site, browserName }) => {
  await openReader(page, site, book);
  // Safari skips buttons with Tab unless Alt is held.
  const tab = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
  await page.locator('body').click({ position: { x: 5, y: 400 } });
  await named(page, 'Pages and contents').focus();
  const visited: string[] = [];
  for (let i = 0; i < 11; i++) {
    visited.push(await page.evaluate(() => document.activeElement!.getAttribute('aria-label') ?? document.activeElement!.className));
    const outline = await page.evaluate(() => getComputedStyle(document.activeElement!).outlineStyle);
    if (i > 0) expect(outline, visited.at(-1)!).toBe('solid');
    await page.keyboard.press(tab);
  }
  expect(visited).toEqual(['Pages and contents', 'Search', 'Previous page', 'Go to page', 'Next page', 'Zoom out', 'Zoom in', 'Share', 'Full screen', 'More', 'Document']);
  // The keys of the book also work on its buttons.
  await named(page, 'Next page').focus();
  await page.keyboard.press('ArrowRight');
  await seesPages(page, [2, 3]);
  await page.keyboard.press('Space');
  await seesPages(page, [4, 5]);
  await page.locator('.fbk-stand').focus();
  await page.keyboard.press('Space');
  await seesPages(page, [6, 7]);
  await page.keyboard.press('Shift+Space');
  await seesPages(page, [4, 5]);
  await field(page).focus();
  await page.keyboard.press('ArrowRight');
  await page.waitForTimeout(100);
  await seesPages(page, [4, 5]);
});

test('the keys scroll the pages', async ({ page, site }) => {
  await openReader(page, site, book, { view: 'scroll' });
  await page.locator('.fbk-stand').focus();
  const top = (): Promise<number> => page.locator('.fbk-scroll').evaluate((area) => area.scrollTop);
  const start = await top();
  await page.keyboard.press('ArrowDown');
  await expect.poll(top).toBeGreaterThan(start + 50);
  await page.keyboard.press('PageDown');
  await expect.poll(top).toBeGreaterThan(start + 500);
  await page.keyboard.press('PageUp');
  await page.keyboard.press('ArrowUp');
  await expect.poll(top).toBeLessThan(start + 5);
});

test('small pages and the table of contents', async ({ page, site }) => {
  await openReader(page, site, book);
  await named(page, 'Pages and contents').click();
  const small = page.locator('.fbk-small');
  const near = await small.locator('.fbk-paper').evaluateAll((all) => all.filter((paper) => paper.getBoundingClientRect().top < innerHeight).length);
  expect(near).toBeLessThan(9);
  await expect(small.locator('canvas'), 'only those that are seen').toHaveCount(near);
  await expect(small.locator('[aria-current]')).toHaveText('1');
  await named(page, 'Page 4').click();
  await seesPages(page, [4, 5]);
  await expect(small.locator('[aria-current]')).toHaveCount(2);
  await named(page, 'Contents').click();
  await named(page, 'End').click();
  await seesPages(page, [8, 9]);
  await page.keyboard.press('Escape');
  await expect(small).toBeHidden();
  await expect(named(page, 'Pages and contents')).toBeFocused();
  await expect(page.locator('.fbk-small canvas'), 'the memory is freed').toHaveCount(0);

  await openReader(page, site, book, { contents: [{ title: 'Articles', page: 2, items: [{ title: 'First article', page: 6 }] }] });
  await named(page, 'Pages and contents').click();
  await named(page, 'Contents').click();
  await named(page, 'First article').click();
  await seesPages(page, [6, 7]);
});

test('says which pages are open, and their text', async ({ page, site }) => {
  await openReader(page, site, book);
  const text = page.getByRole('region', { name: 'Text of the open pages' });
  await expect(text).toContainText('Words of page 1');
  await named(page, 'Next page').click();
  await expect(page.locator('[aria-live]')).toHaveText('Pages 2 to 3 of 9');
  await expect(text).toContainText('Words of page 2');
  await expect(text).toContainText('Words of page 3');
  await expect(text).toHaveAttribute('lang', 'en');
  await openReader(page, site, makePdf([{}]));
  await expect(page.locator('.fbk-unseen').first()).toContainText('no text that can be read out');
});

for (const theme of ['light', 'dark'] as const) {
  test(`passes the automatic checks of accessibility, ${theme}`, async ({ page, site }) => {
    await openReader(page, site, book, { theme, title: 'Spring issue', brand: { name: 'The Paper', href: '/' }, page: 2 });
    await page.locator('.fbk-link:visible').waitFor();
    await expect(page.locator('.fbk-unseen').first()).toContainText('Words');
    await audit(page);
    await named(page, 'Pages and contents').click();
    await audit(page);
    await named(page, 'Contents').click();
    await named(page, 'More').click();
    await audit(page);
    await page.getByRole('radio', { name: 'Scroll' }).check();
    await page.evaluate(() => window.viewer.setZoom(1.5));
    // axe wants something in the scrolling area that takes the focus. The book around
    // it does, and scrolls it ("the keys scroll the pages"), but axe sees only the link.
    await page.locator('.fbk-scroll .fbk-link').first().waitFor({ state: 'attached' });
    await audit(page);
    await named(page, 'Print…').click();
    await audit(page);
  });
}

test('speaks Arabic, on a site in Arabic', async ({ page, site }) => {
  await openReader(page, site, book, { language: 'ar-EG', direction: 'rtl' });
  await seesSpread(page, '1 none');
  const next = (await named(page, 'الصفحة التالية').boundingBox())!;
  const previous = (await named(page, 'الصفحة السابقة').boundingBox())!;
  expect(next.x, 'where the next page lies').toBeLessThan(previous.x);
  await named(page, 'الصفحة التالية').click();
  await seesSpread(page, '3 2');
  const more = (await named(page, 'المزيد').boundingBox())!;
  expect(more.x).toBeLessThan(200);
  await named(page, 'الصفحات والمحتويات').click();
  await audit(page);
  expect((await page.locator('.fbk-sidebar:not(.fbk-search)').boundingBox())!.x).toBeGreaterThan(800);
});

test('prints the chosen pages', async ({ page, site }) => {
  await page.addInitScript(() => {
    window.print = () => {
      (window.top as Window).printed = [...document.images].map((image) => `${image.naturalWidth}x${image.naturalHeight}`);
      dispatchEvent(new Event('afterprint'));
    };
  });
  await openReader(page, site, book, { page: 2 });
  await named(page, 'More').click();
  await named(page, 'Print…').click();
  const pages = page.getByRole('textbox', { name: 'Pages to print' });
  await expect(pages).toHaveValue('2-3');
  await expect(pages).toBeFocused();
  await pages.fill('8-12');
  await named(page, 'Print').click();
  await expect(page.getByText('There are no such pages.')).toBeVisible();
  await expect(pages).toHaveAttribute('aria-invalid', 'true');
  await pages.fill('1, 4-5');
  await named(page, 'Print').click();
  await expect.poll(() => page.evaluate(() => window.printed)).toEqual(['1250x1667', '1250x1667', '1250x1667']);
  await expect(pages).toBeHidden();
  await expect(page.locator('iframe')).toHaveCount(0);
});

test('downloads the PDF, also over a link that runs out', async ({ page, site }) => {
  await openReader(page, site, book);
  await named(page, 'More').click();
  const waiting = page.waitForEvent('download');
  await page.getByRole('link', { name: 'Download' }).click();
  const download = await waiting;
  expect(download.suggestedFilename()).toBe('book.pdf');
  await download.path();
  await openReader(page, site, book, { linked: true });
  await named(page, 'More').click();
  const links = site.links;
  const asked = page.context().waitForEvent('request', (request) => request.url().startsWith(site.storage) && request.isNavigationRequest());
  await named(page, 'Download').click();
  await asked;
  expect(site.links).toBe(links + 1);
});

test('leaves out what the site does not offer', async ({ page, site }) => {
  await openReader(page, site, book, { download: false, print: false });
  await named(page, 'More').click();
  await expect(page.getByText('Download')).toHaveCount(0);
  await expect(named(page, 'Print…')).toHaveCount(0);
});

test('fills the screen, or the window where that is not possible', async ({ page, site }) => {
  await openReader(page, site, book);
  await page.evaluate(() => { document.getElementById('book')!.style.height = '400px'; });
  await page.evaluate(() => Object.defineProperty(document, 'fullscreenEnabled', { value: false, configurable: true }));
  await named(page, 'Full screen').click();
  expect((await page.locator('.fbk-reader').boundingBox())!.height).toBe(700);
  await page.keyboard.press('Escape');
  expect((await page.locator('.fbk-reader').boundingBox())!.height).toBe(400);
  await page.evaluate(() => Object.defineProperty(document, 'fullscreenEnabled', { value: true }));
  await named(page, 'Full screen').click();
  await named(page, 'Leave full screen').click();
  await expect(named(page, 'Full screen')).toBeVisible();
  expect((await page.locator('.fbk-reader').boundingBox())!.height).toBe(400);
});

test('says why a book does not open, and tries again', async ({ page, site }) => {
  await page.goto(site.origin);
  await page.evaluate(async () => {
    const { read } = await import(`${location.origin}/dist/flipbook.js`) as typeof import('../../src/index.ts');
    window.reader = read(document.getElementById('book')!, { pdf: '/pdf/late.pdf', language: 'en' });
  });
  await expect(page.getByRole('status')).toContainText('This document is no longer available.');
  site.pdfs.set('late.pdf', book);
  await named(page, 'Try again').click();
  await expect(named(page, 'Next page')).toBeVisible();
  await expect(page.locator('.fbk-notice')).toHaveText('');
  await page.evaluate(() => window.reader.destroy());
  expect(await page.evaluate(() => document.getElementById('book')!.outerHTML)).toBe('<div class="book" id="book"></div>');
});

test('follows the device between light and dark', async ({ page, site }) => {
  await page.emulateMedia({ colorScheme: 'dark' });
  await openReader(page, site, book);
  const shade = (): Promise<string> => page.locator('.fbk-bar').evaluate((bar) => getComputedStyle(bar).backgroundColor);
  expect(await shade()).toBe('rgb(36, 39, 43)');
  await page.emulateMedia({ colorScheme: 'light' });
  await expect.poll(shade).toBe('rgb(255, 255, 255)');
});

test('works under a strict content policy', async ({ page, site }) => {
  site.policy = "default-src 'none'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self'; connect-src 'self'; img-src 'self' blob:; font-src 'self' data:; worker-src 'self'; frame-src 'self'";
  const blocked: string[] = [];
  page.on('console', (message) => { if (/Content.Security.Policy/i.test(message.text())) blocked.push(message.text()); });
  await openReader(page, site, book, { page: 2 });
  await page.locator('.fbk-link:visible').waitFor();
  await named(page, 'Next page').click();
  await seesPages(page, [4, 5]);
  expect(blocked).toEqual([]);
});

test('parts that are left out, and a name that leads out of a frame', async ({ page, site }) => {
  await openReader(page, site, book, { sidebar: false, brand: { name: 'The Paper', href: '/home', newWindow: true } });
  await expect(named(page, 'Pages and contents')).toHaveCount(0);
  await expect(page.getByRole('link', { name: 'The Paper (opens in a new window)' })).toHaveAttribute('target', '_blank');
  await openReader(page, site, book, { bar: false, brand: null });
  await expect(named(page, 'Next page')).toHaveCount(0);
  await page.locator('.fbk-stand').press('ArrowRight');
  await expect.poll(() => page.evaluate(() => window.viewer.pages)).toEqual([2, 3]);
  await audit(page);
});
