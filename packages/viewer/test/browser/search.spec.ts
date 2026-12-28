import { AxeBuilder } from '@axe-core/playwright';
import { expect, type Locator, type Page } from '@playwright/test';
import type { Line } from '../../src/index.ts';
import { openBook, openReader, seesPages, test } from '../support/book.ts';
import { makePdf } from '../support/pdf.ts';

const words = ['Cover', 'The Nile is long', 'Old boats', 'Birds of the Nile', 'Boats and birds', 'The end'];
const book = makePdf(words.map((text) => ({ text })));
const button = (page: Page, name: string): Locator => page.getByRole('button', { name, exact: true });
const field = (page: Page): Locator => page.getByRole('searchbox');
const results = (page: Page): Locator => page.getByRole('region', { name: 'Search' }).getByRole('listitem');

/** Where a coloured place lies, in shares of its page. */
async function place(page: Page, number: number, within = '', name = '.fbk-mark'): Promise<number[]> {
  const paper = page.locator(`${within} .fbk-paper[data-page="${number}"]`).filter({ visible: true }).first();
  const mark = paper.locator(name).first();
  await expect(mark).toBeVisible();
  const [outer, inner] = [await paper.boundingBox(), await mark.boundingBox()];
  // The page is being laid out again.
  if (!outer || !inner) return [];
  return [(inner.x - outer.x) / outer.width, (inner.y - outer.y) / outer.height, inner.width / outer.width, inner.height / outer.height].map((n) => Math.round(n * 100) / 100);
}

async function audit(page: Page): Promise<void> {
  const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
  expect(violations.map(({ id, nodes }) => [id, nodes.map(({ html }) => html)])).toEqual([]);
}

test('words are found, shown and coloured, without a server', async ({ page, site }) => {
  await openReader(page, site, book);
  await button(page, 'Search').click();
  await field(page).fill('nile');
  await expect(page.getByRole('region', { name: 'Search' }).getByRole('status')).toHaveText('Pages found: 2');
  await expect(results(page)).toHaveText(['Page 2The Nile is long', 'Page 4Birds of the Nile']);
  await expect(results(page).first().locator('mark')).toHaveText('Nile');
  await results(page).nth(1).getByRole('button').click();
  await seesPages(page, [4, 5]);
  const [x, y, width] = await place(page, 4);
  // After "Birds of the ", on a line 500 points from the top of 800.
  expect(x! > 0.2 && x! < 0.35).toBe(true);
  expect(Math.abs(y! - 0.6) < 0.03).toBe(true);
  expect(width! > 0.05 && width! < 0.12).toBe(true);
  await audit(page);

  await field(page).fill('camel');
  await expect(page.getByRole('region', { name: 'Search' }).getByRole('status')).toHaveText('Nothing was found.');
  await expect(page.locator('.fbk-mark')).toHaveCount(0);
  await field(page).fill('boats birds');
  await expect(results(page)).toHaveCount(1);
  await field(page).press('Escape');
  await expect(field(page)).toBeHidden();
  await expect(button(page, 'Search')).toBeFocused();
  await expect(page.locator('.fbk-mark')).toHaveCount(0);
  // One panel at a time.
  await button(page, 'Search').click();
  await button(page, 'Pages and contents').click();
  await expect(field(page)).toBeHidden();
  await button(page, 'Search').click();
  await expect(page.getByRole('region', { name: 'Pages and contents' })).toBeHidden();
});

for (const direction of ['ltr', 'rtl'] as const) {
  test(`coloured places stay where they belong, ${direction}, zoomed, scrolled and on half pages`, async ({ page, site }) => {
    const mark = { page: 3, x: 0.6, y: 0.8, width: 0.2, height: 0.05 };
    await openBook(page, site, Array.from({ length: 7 }, () => ({})), { direction });
    await page.evaluate((mark) => { window.viewer.highlight([mark]); window.viewer.reveal(mark); }, mark);
    await seesPages(page, [2, 3]);
    const at = [0.6, 0.8, 0.2, 0.05];
    await expect.poll(() => place(page, 3, '.fbk-book')).toEqual(at);
    await page.evaluate(() => window.viewer.setZoom(3));
    await page.evaluate((mark) => window.viewer.reveal(mark), mark);
    await expect.poll(() => place(page, 3, '.fbk-zoom')).toEqual(at);
    await expect(page.locator('.fbk-zoom .fbk-mark')).toBeInViewport({ ratio: 1 });
    await page.evaluate(() => { window.viewer.setView('single'); window.viewer.goTo(1); });
    await page.evaluate((mark) => window.viewer.reveal(mark), mark);
    await expect.poll(() => place(page, 3)).toEqual(at);
    await page.evaluate((mark) => { window.viewer.setView('scroll'); window.viewer.setZoom(2); window.viewer.goTo(1); window.viewer.reveal(mark); }, mark);
    await expect.poll(() => place(page, 3)).toEqual(at);
    await expect(page.locator('.fbk-mark').filter({ visible: true })).toBeInViewport({ ratio: 1 });
    await page.evaluate(() => window.viewer.highlight([]));
    await expect(page.locator('.fbk-mark')).toHaveCount(0);

    // A double page: each half shows its own part.
    await openBook(page, site, [{}, { width: 1200, double: true }, { width: 1200, double: true }, {}], { direction, view: 'single' });
    await page.evaluate(() => { const mark = { page: 2, x: 0.75, y: 0.5, width: 0.125, height: 0.1 }; window.viewer.highlight([mark]); window.viewer.reveal(mark); });
    await expect(page.locator('.fbk-paper[data-half="right"]').filter({ visible: true })).toHaveCount(1);
    await expect.poll(() => place(page, 2)).toEqual([0.5, 0.5, 0.25, 0.1]);
  });
}

test('a search by the site, on a phone in Arabic', async ({ page, site }) => {
  await page.setViewportSize({ width: 320, height: 640 });
  site.pdfs.set('book.pdf', book);
  await page.goto(site.origin);
  await page.evaluate(async () => {
    const { read } = await import(`${location.origin}/dist/flipbook.js`) as typeof import('../../src/index.ts');
    const asked: string[] = [];
    Object.assign(window, { asked });
    window.reader = read(document.getElementById('book')!, { pdf: '/pdf/book.pdf', language: 'ar', direction: 'rtl', search: async (query, signal) => {
      asked.push(query);
      if (query === 'خطأ') throw new Error('No.');
      // The slow answer to an older question must not win.
      await new Promise((resolve) => { setTimeout(resolve, query === 'بطيء' ? 600 : 0); });
      signal.throwIfAborted();
      return { total: 150, results: [{ page: 5, snippet: [['قبل ', false], [query, true]], marks: [[0.1, 0.1, 0.2, 0.05]] }] };
    } });
    window.viewer = await window.reader.ready;
  });
  await button(page, 'المزيد').click();
  await button(page, 'بحث…').click();
  await expect(field(page)).toBeFocused();
  await field(page).fill('بطيء');
  await page.waitForTimeout(400);
  await field(page).fill('كتاب');
  const panel = page.getByRole('region', { name: 'بحث' });
  await expect(panel.locator('mark')).toHaveText('كتاب');
  await page.waitForTimeout(500);
  await expect(panel.locator('mark')).toHaveText('كتاب');
  await expect(panel.getByRole('status')).toContainText('تظهر أول 1 منها');
  await audit(page);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
  await panel.getByRole('listitem').getByRole('button').click();
  await expect(panel).toBeHidden();
  await seesPages(page, [5]);
  await expect.poll(() => place(page, 5)).toEqual([0.1, 0.1, 0.2, 0.05]);
  await button(page, 'المزيد').click();
  await button(page, 'بحث…').click();
  await field(page).fill('خطأ');
  await expect(panel.getByRole('status')).toContainText('تعذّر البحث');
});

/** Two columns of an Arabic page: the first word of a line is at the right. */
const lines: Line[] = [
  [['واحد', 0.8, 0.2, 0.1, 0.03], ['اثنان', 0.65, 0.2, 0.1, 0.03], ['ثلاثة', 0.55, 0.2, 0.08, 0.03]],
  [['أربعة', 0.8, 0.25, 0.1, 0.03], ['خمسة', 0.65, 0.25, 0.1, 0.03]],
  [['ستة', 0.3, 0.2, 0.1, 0.03]],
];

test('words are chosen with the mouse and the keys, copied and shared', async ({ page, site, browserName }) => {
  site.pdfs.set('book.pdf', book);
  await page.goto(site.origin);
  await page.evaluate(async (lines) => {
    const { read } = await import(`${location.origin}/dist/flipbook.js`) as typeof import('../../src/index.ts');
    window.reader = read(document.getElementById('book')!, { pdf: '/pdf/book.pdf', title: 'Magazine', direction: 'rtl', page: 2,
      words: async (page) => (page === 2 ? lines : []),
      quote: async ({ page, first, last }) => {
        if (last === 5) throw new Error('No.');
        return { text: `server ${page} ${first} ${last}`, url: 'https://example.com/read/a?quote=x', short: 'https://example.com/s/x' };
      } });
    window.viewer = await window.reader.ready;
  }, lines);
  await button(page, 'More').click();
  await button(page, 'Quote or copy text').click();
  const bar = page.getByRole('region', { name: 'Quote or copy text' });
  await expect(bar.getByRole('status')).toContainText('Drag over the words');
  await expect(button(page, 'Copy')).toHaveAttribute('aria-disabled', 'true');
  await audit(page);

  const paper = (await page.locator('.fbk-book .fbk-paper[data-page="2"]').boundingBox())!;
  const go = (x: number, y: number) => page.mouse.move(paper.x + x * paper.width, paper.y + y * paper.height, { steps: 4 });
  await go(0.7, 0.21);
  await page.mouse.down();
  await go(0.85, 0.262);
  await page.mouse.up();
  await expect(bar.getByRole('status')).toHaveText('“اثنان ثلاثة أربعة”');
  await expect.poll(() => place(page, 2, '.fbk-book', '.fbk-chosen')).toEqual([0.55, 0.2, 0.2, 0.03]);
  await page.waitForTimeout(400);
  await seesPages(page, [2, 3]);

  if (browserName === 'chromium') await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
  await button(page, 'Copy').click();
  await expect(bar.getByRole('status')).toHaveText('The text was copied.');
  if (browserName === 'chromium') expect(await page.evaluate(() => navigator.clipboard.readText())).toBe('اثنان ثلاثة أربعة');
  await button(page, 'Share the quote').click();
  const dialog = page.getByRole('dialog', { name: 'Share' });
  await expect(dialog.locator('blockquote')).toHaveText('“server 2 1 3”');
  await expect(dialog.getByRole('textbox')).toHaveValue('https://example.com/read/a?quote=x');
  await expect(dialog.getByLabel(/Open it at/)).toBeHidden();
  await expect(dialog.getByRole('link', { name: 'X (' })).toHaveAttribute('href', `https://x.com/intent/post?text=${encodeURIComponent('“server 2 1 3” Magazine')}&url=${encodeURIComponent('https://example.com/read/a?quote=x')}`);
  await audit(page);
  await dialog.getByRole('button', { name: 'Close' }).click();

  // With the keys: to the left is forward.
  await page.getByRole('region', { name: 'Magazine' }).focus();
  await page.keyboard.press('ArrowUp');
  await expect(bar.getByRole('status')).toHaveText('“واحد”');
  await page.keyboard.press('ArrowLeft');
  await page.keyboard.press('Shift+ArrowDown');
  await expect(bar.getByRole('status')).toHaveText('“اثنان ثلاثة أربعة خمسة”');
  for (let i = 0; i < 3; i++) await page.keyboard.press('Shift+ArrowLeft');
  await expect(bar.getByRole('status')).toHaveText('“اثنان ثلاثة أربعة خمسة ستة”');
  await button(page, 'Share the quote').click();
  await expect(bar.getByRole('status')).toContainText('could not be shared');

  // The place beside it has no words.
  await go(-0.5, 0.5);
  await page.mouse.down();
  await page.mouse.up();
  await expect(bar.getByRole('status')).toContainText('Drag over the words');
  await button(page, 'Stop choosing').click();
  await expect(bar).toBeHidden();
  await expect(page.locator('.fbk-mark')).toHaveCount(0);
  await page.keyboard.press('ArrowLeft');
  await seesPages(page, [4, 5]);
});

test('words of the PDF itself are chosen while zoomed, and only copied', async ({ page, site }) => {
  await openReader(page, site, book, { page: 2, view: 'single' });
  await page.evaluate(() => { window.viewer.setZoom(2); window.viewer.reveal({ page: 2, x: 0.2, y: 0.6, width: 0.01, height: 0.01 }); });
  await button(page, 'More').click();
  await button(page, 'Quote or copy text').click();
  await expect(button(page, 'Share the quote')).toHaveCount(0);
  const paper = (await page.locator('.fbk-zoom .fbk-paper').boundingBox())!;
  await page.mouse.move(paper.x + paper.width * 0.1, paper.y + paper.height * 0.62);
  await page.mouse.down();
  await page.mouse.move(paper.x + paper.width * 0.2, paper.y + paper.height * 0.62, { steps: 3 });
  await page.mouse.up();
  await expect(page.getByRole('region', { name: 'Quote or copy text' }).getByRole('status')).toHaveText('“The Nile”');
  await page.keyboard.press('Escape');
  await page.evaluate(() => window.reader.destroy());
  await expect(page.locator('#book > *')).toHaveCount(0);
});

test('an article is read as text, in larger letters', async ({ page, site }) => {
  site.pdfs.set('book.pdf', book);
  await page.setViewportSize({ width: 320, height: 600 });
  await page.goto(site.origin);
  await page.evaluate(async () => {
    const { read } = await import(`${location.origin}/dist/flipbook.js`) as typeof import('../../src/index.ts');
    window.reader = read(document.getElementById('book')!, { pdf: '/pdf/book.pdf', page: 3, passage: async (page) => {
      if (page === 6) throw new Error('No.');
      return { title: 'النيل', author: 'منى', pages: [{ page: 3, parts: [['heading', 'عنوان'], ['text', 'كلام '.repeat(200)]] }, { page: 4, parts: null }] };
    } });
    window.viewer = await window.reader.ready;
  });
  await button(page, 'More').click();
  await button(page, 'Read as text').click();
  const dialog = page.getByRole('dialog', { name: 'النيل' });
  await expect(dialog.getByRole('heading', { name: 'عنوان' })).toBeVisible();
  await expect(dialog.getByText('This page has no text')).toBeAttached();
  const size = () => dialog.getByText('كلام').evaluate((e) => parseFloat(getComputedStyle(e).fontSize));
  expect(await size()).toBe(18);
  for (let i = 0; i < 4; i++) await button(page, 'Larger letters').click();
  expect(await size()).toBe(34);
  await expect(button(page, 'Larger letters')).toHaveAttribute('aria-disabled', 'true');
  expect(await dialog.evaluate((e) => e.scrollWidth <= e.clientWidth)).toBe(true);
  await audit(page);
  await page.setViewportSize({ width: 1200, height: 700 });
  expect((await dialog.boundingBox())!.width).toBe(760);
  await page.setViewportSize({ width: 320, height: 600 });
  await dialog.getByRole('button', { name: 'Page 4' }).click();
  await expect(dialog).toBeHidden();
  await seesPages(page, [4]);
  await page.evaluate(() => window.viewer.goTo(6));
  await button(page, 'More').click();
  await button(page, 'Read as text').click();
  await expect(page.getByRole('dialog').getByRole('status')).toContainText('could not be loaded');
});

test('a reader goes on where they stopped, and can begin again', async ({ page, site }) => {
  await openReader(page, site, book, { resume: 'book:1' });
  await expect(page.locator('.fbk-notice')).toBeEmpty();
  await page.evaluate(() => window.viewer.goTo(4));
  await openReader(page, site, book, { resume: 'book:2' });
  await expect(page.locator('.fbk-notice')).toBeEmpty();
  await openReader(page, site, book, { resume: 'book:1' });
  await expect(page.locator('.fbk-notice')).toContainText('Last time you were on page 4.');
  await seesPages(page, [1]);
  await audit(page);
  await button(page, 'Go there').click();
  await seesPages(page, [4, 5]);
  await expect(page.locator('.fbk-notice')).toBeEmpty();
  // A link that leads to a page is not disturbed.
  await openReader(page, site, book, { resume: 'book:1', page: 3 });
  await expect(page.locator('.fbk-notice')).toBeEmpty();
  // What does not make sense, and a browser that remembers nothing.
  await page.evaluate(() => localStorage.setItem('book:1', '900'));
  await openReader(page, site, book, { resume: 'book:1' });
  await expect(page.locator('.fbk-notice')).toBeEmpty();
  await page.addInitScript(() => { Object.defineProperty(window, 'localStorage', { get() { throw new Error('Refused.'); } }); });
  await openReader(page, site, book, { resume: 'book:1' });
  await page.evaluate(() => window.viewer.goTo(4));
  await seesPages(page, [4, 5]);
});

test('coloured words and a message from the beginning', async ({ page, site }) => {
  await openReader(page, site, book, { marks: [{ page: 5, x: 0.1, y: 0.1, width: 0.2, height: 0.05 }], notice: 'The words are gone.', search: false, words: false });
  await seesPages(page, [4, 5]);
  await expect.poll(() => place(page, 5)).toEqual([0.1, 0.1, 0.2, 0.05]);
  await expect(page.locator('.fbk-notice')).toContainText('The words are gone.');
  await page.locator('.fbk-notice').getByRole('button', { name: 'Close' }).click();
  await expect(page.locator('.fbk-notice')).toBeEmpty();
  await expect(button(page, 'Search')).toHaveCount(0);
  await button(page, 'More').click();
  await expect(button(page, 'Quote or copy text')).toHaveCount(0);
  await expect(button(page, 'Read as text')).toHaveCount(0);
});
