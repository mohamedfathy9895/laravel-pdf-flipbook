import { expect } from '@playwright/test';
import { current, freezeTurn, look, marks, openBook, pages, seesPages, seesSpread, test } from '../support/book.ts';

test('turns the pages of a book from left to right', async ({ page, site }) => {
  await openBook(page, site, pages(6));
  await seesSpread(page, 'none 1');
  await page.evaluate(() => window.viewer.next());
  await seesPages(page, [2, 3]);
  await seesSpread(page, '2 3');
  expect(await marks(page)).toEqual(['left', 'left']);
  await page.evaluate(() => { window.viewer.next(); window.viewer.next(); });
  await seesSpread(page, '6 none');
  await page.evaluate(() => window.viewer.next());
  await seesPages(page, [6]);
  await page.evaluate(() => window.viewer.previous());
  await seesPages(page, [4, 5]);
  await seesSpread(page, '4 5');
  expect(await page.evaluate(() => window.told.filter(([name]) => name === 'pages').map(([, value]) => value))).toEqual([[2, 3], [4, 5], [6], [4, 5]]);
});

test('turns the pages of an Arabic book from right to left', async ({ page, site }) => {
  await openBook(page, site, pages(5), { direction: 'rtl' });
  await seesSpread(page, '1 none');
  await page.evaluate(() => window.viewer.next());
  await seesPages(page, [2, 3]);
  await seesSpread(page, '3 2');
  expect(await marks(page), 'the pages themselves are not mirrored').toEqual(['left', 'left']);
  await page.evaluate(() => window.viewer.next());
  await seesSpread(page, '5 4');
  await page.evaluate(() => window.viewer.goTo(1));
  await seesSpread(page, '1 none');
});

for (const direction of ['ltr', 'rtl'] as const) {
  test(`shows pages while they turn, ${direction}`, async ({ page, site }) => {
    await openBook(page, site, pages(8), { direction, page: 2 });
    await seesSpread(page, direction === 'ltr' ? '2 3' : '3 2');
    // The next pages are drawn in advance.
    await expect.poll(() => page.locator('.fbk-paper canvas').count()).toBe(8);
    await freezeTurn(page, 350);
    const outer = direction === 'ltr' ? [130, 1070] : [1070, 130];
    const [back, below] = await look(page, [[outer[0]!, 300], [outer[1]!, 640]]);
    expect(back, 'the page before stays').toBe('2');
    expect(below, 'the page after appears below').toBe('5');
  });
}

test('double pages become two pages of the book', async ({ page, site }) => {
  await openBook(page, site, [{}, { width: 1200, double: true }, {}], { direction: 'rtl', page: 2 });
  await seesSpread(page, '2 2R');
  await seesPages(page, [2]);
  await page.evaluate(() => window.viewer.next());
  await seesPages(page, [3]);
});

test('shows one page at a time, and all below each other', async ({ page, site }) => {
  await openBook(page, site, pages(9), { view: 'single', page: 4 });
  await seesSpread(page, '4 4');
  await page.evaluate(() => window.viewer.next());
  await seesSpread(page, '5 5');
  await page.evaluate(() => window.viewer.setView('scroll'));
  await seesSpread(page, '5 5');
  await page.locator('.fbk-scroll').evaluate((area) => { area.scrollTop += 1310; });
  await seesPages(page, [6]);
  await page.evaluate(() => window.viewer.next());
  await seesPages(page, [7]);
  await page.evaluate(() => window.viewer.goTo(9));
  await seesSpread(page, '9 9');
  await page.evaluate(() => window.viewer.setView('book'));
  await seesSpread(page, '8 9');
  expect(await page.evaluate(() => window.told.filter(([name]) => name === 'view').map(([, value]) => value))).toEqual(['scroll', 'book']);
});

test('keeps the place when the window changes', async ({ page, site }) => {
  await openBook(page, site, pages(9), { page: 5 });
  await seesSpread(page, '4 5');
  await page.setViewportSize({ width: 400, height: 700 });
  await seesSpread(page, '5 5');
  await page.setViewportSize({ width: 1200, height: 700 });
  await seesSpread(page, '4 5');
  await page.evaluate(() => { window.viewer.setView('scroll'); window.viewer.goTo(7); });
  await page.setViewportSize({ width: 500, height: 600 });
  await expect.poll(async () => (await current(page))[0]).toBe(7);
});

test('a book of one page, and one of two', async ({ page, site }) => {
  await openBook(page, site, pages(1));
  await seesSpread(page, '1 1');
  await page.evaluate(() => { window.viewer.next(); window.viewer.previous(); });
  await seesPages(page, [1]);
  await openBook(page, site, pages(2));
  await page.evaluate(() => window.viewer.next());
  await seesSpread(page, '2 none');
});

test('downloads and draws only what is near', async ({ page, site }) => {
  const sent = (): number => site.ranges.reduce((sum, { begin, end }) => sum + end - begin, 0);
  const needed = 11 * 400_000;
  site.sizes = pages(30).map(() => [600, 800]);
  for (const [linked, more] of [[true, 900_000], [false, 1_500_000]] as const) {
    site.ranges = [];
    await openBook(page, site, pages(30), { page: 14, linked }, 400_000);
    await seesSpread(page, '14 15');
    await expect.poll(() => page.locator('.fbk-paper canvas').count()).toBe(11);
    expect(site.pdfs.get('book.pdf')!.length).toBeGreaterThan(12_000_000);
    expect(sent(), linked ? 'sizes from the server' : 'sizes from the PDF').toBeLessThan(needed + more);
  }
  await page.evaluate(() => window.viewer.goTo(30));
  await seesSpread(page, '30 none');
  await expect.poll(() => page.locator('.fbk-paper canvas').count()).toBe(5);
});

test('goes on reading when links run out, and when the server is away', async ({ page, site }) => {
  site.life = 1;
  site.promised = 3600;
  await openBook(page, site, pages(24), { linked: true }, 400_000);
  await seesSpread(page, 'none 1');
  await page.waitForTimeout(1100);
  await page.evaluate(() => window.viewer.goTo(12));
  await seesSpread(page, '12 13');
  expect(site.links).toBeGreaterThan(1);
  let away = true;
  site.trouble = (_, response) => {
    if (away) response.destroy();
    return away;
  };
  await page.evaluate(() => window.viewer.goTo(22));
  await expect.poll(() => page.evaluate(() => window.told.filter(([name]) => name === 'stall'))).toEqual([['stall', true]]);
  away = false;
  await seesSpread(page, '22 23');
  await expect.poll(() => page.evaluate(() => window.told.filter(([name]) => name === 'stall'))).toEqual([['stall', true], ['stall', false]]);
});

test('several books on a page, closed without a trace', async ({ page, site }) => {
  await openBook(page, site, pages(5));
  await page.evaluate(async () => {
    const second = document.body.appendChild(Object.assign(document.createElement('div'), { id: 'second' }));
    second.style.height = '600px';
    const { open } = await import(`${location.origin}/dist/flipbook.mjs`) as typeof import('../../src/index.ts');
    const other = await open(second, { pdf: '/pdf/book.pdf', direction: 'rtl', view: 'single' });
    other.next();
    if (other.pages[0] !== 2 || window.viewer.pages[0] !== 1) throw new Error('The books are not separate.');
    window.viewer.next();
    await window.viewer.destroy();
    await other.destroy();
    await other.destroy();
  });
  expect(await page.evaluate(() => [document.getElementById('book')!.outerHTML, document.getElementById('second')!.outerHTML]))
    .toEqual(['<div class="book" id="book"></div>', '<div id="second" style="height: 600px;"></div>']);
  await page.setViewportSize({ width: 500, height: 500 });
  const frames = await page.evaluate(async () => {
    let count = 0;
    const frame = window.requestAnimationFrame.bind(window);
    window.requestAnimationFrame = (step) => { count++; return frame(step); };
    await new Promise((resolve) => setTimeout(resolve, 300));
    return count;
  });
  expect(frames, 'nothing runs on').toBe(0);
});

test('rests while nothing moves', async ({ page, site }) => {
  await openBook(page, site, pages(4));
  await seesSpread(page, 'none 1');
  await expect.poll(() => page.evaluate(async () => {
    let count = 0;
    const frame = window.requestAnimationFrame;
    window.requestAnimationFrame = (step) => { count++; return frame.call(window, step); };
    await new Promise((resolve) => setTimeout(resolve, 300));
    window.requestAnimationFrame = frame;
    return count;
  })).toBe(0);
});

test('wrong sizes from the server do not distort a page', async ({ page, site }) => {
  site.sizes = [[800, 600], [800, 600]];
  await openBook(page, site, pages(2), { linked: true, view: 'single' });
  await seesSpread(page, '1 1');
  const { width, height } = await page.locator('.fbk-paper canvas').first().evaluate((c: HTMLCanvasElement) => ({ width: c.width, height: c.height }));
  expect(width / height).toBeCloseTo(0.75, 2);
});

test('says why a book does not open', async ({ page, site }) => {
  await page.goto(site.origin);
  site.pdfs.set('bad.pdf', Buffer.from('This is no PDF at all.'));
  const codes = await page.evaluate(async () => {
    const { open } = await import(`${location.origin}/dist/flipbook.mjs`) as typeof import('../../src/index.ts');
    const root = document.getElementById('book')!;
    const reason = (pdf: string, signal?: AbortSignal): Promise<string> => open(root, { pdf, ...(signal ? { signal } : {}) })
      .then(() => 'opened', (error: Error & { code?: string }) => String(typeof error.code === 'string' ? error.code : error.name));
    const stopped = new AbortController();
    const waiting = reason('/pdf/bad.pdf', stopped.signal);
    stopped.abort();
    return [await reason('/pdf/none.pdf'), await reason('/pdf/bad.pdf'), await waiting];
  });
  expect(codes).toEqual(['missing', 'damaged', 'AbortError']);
});
