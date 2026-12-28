import { expect, test as base, type Page } from '@playwright/test';
import type { Options, Reader, ReaderOptions, Viewer } from '../../src/index.ts';
import { colour, makePdf, type Made } from './pdf.ts';
import { Site } from './site.ts';

declare global {
  interface Window { reader: Reader; printed: string[]; viewer: Viewer; told: [string, unknown][]; opening: Promise<unknown> }
}

export const test = base.extend<{ site: Site; noErrors: void }, { server: Site }>({
  server: [async ({}, use) => {
    const site = await Site.open();
    await use(site);
    await site.close();
  }, { scope: 'worker' }],
  site: async ({ server }, use) => {
    server.reset();
    await use(server);
  },
  // Every test fails when the page has an error that nobody caught.
  noErrors: [async ({ page }, use) => {
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(String(error)));
    await use();
    expect(errors).toEqual([]);
  }, { auto: true }],
});

export const pages = (count: number): Made[] => Array.from({ length: count }, () => ({}));

type Setup = Omit<Options, 'pdf' | 'signal'> & { linked?: boolean };

/** Opens a book on an empty page. */
export async function openBook(page: Page, site: Site, made: Made[], { linked, ...options }: Setup = {}, weight = 0): Promise<void> {
  site.pdfs.set('book.pdf', makePdf(made, weight));
  await page.goto(site.origin);
  await page.evaluate(async ({ options, linked }) => {
    const { open, fromServer } = await import(`${location.origin}/dist/flipbook.js`) as typeof import('../../src/index.ts');
    window.told = [];
    window.viewer = await open(document.getElementById('book')!, { pdf: linked ? fromServer('/source/book.pdf') : '/pdf/book.pdf', ...options });
    for (const name of ['pages', 'view', 'zoom', 'stall', 'error'] as const) window.viewer.on(name, (value: unknown) => window.told.push([name, value]));
  }, { options, linked });
}

/** Opens a book with the bar and all around it. */
export async function openReader(page: Page, site: Site, pdf: Buffer, options: Omit<ReaderOptions, 'pdf' | 'text'> & { linked?: boolean } = {}): Promise<void> {
  site.pdfs.set('book.pdf', pdf);
  await page.goto(site.origin);
  await page.evaluate(async ({ linked, ...options }) => {
    const { read, fromServer } = await import(`${location.origin}/dist/flipbook.js`) as typeof import('../../src/index.ts');
    window.reader = read(document.getElementById('book')!, { pdf: linked ? fromServer('/source/book.pdf') : '/pdf/book.pdf', ...options });
    window.viewer = await window.reader.ready;
  }, options);
}

/** Begins to turn the page, and stops the clock after some milliseconds. */
export async function freezeTurn(page: Page, after: number): Promise<void> {
  await page.evaluate(async (after) => {
    const frame = window.requestAnimationFrame.bind(window);
    const end = performance.now() + after;
    window.requestAnimationFrame = (step) => frame((time) => step(Math.min(time, end)));
    window.viewer.next();
    while (performance.now() < end + 100) await new Promise((resolve) => frame(resolve));
  }, after);
}

type Seen = 'none' | `${number}${'' | 'R'}${'' | ' mirrored'}`;

/** What is really on the screen: the page at each place, by its colour, and whether its mark is on the left. */
export async function look(page: Page, spots: [x: number, y: number][]): Promise<Seen[]> {
  const shot = (await page.screenshot()).toString('base64');
  const colours = Array.from({ length: 30 }, (_, i) => [{ name: `${i + 1}`, rgb: colour(i + 1) }, { name: `${i + 1}R`, rgb: colour(i + 1, true) }]).flat();
  return await page.evaluate(async ({ shot, spots, colours }) => {
    const bitmap = await createImageBitmap(new Blob([Uint8Array.from(atob(shot), (c) => c.charCodeAt(0))]));
    const canvas = Object.assign(document.createElement('canvas'), { width: bitmap.width, height: bitmap.height });
    const context = canvas.getContext('2d')!;
    context.drawImage(bitmap, 0, 0);
    const scale = bitmap.width / innerWidth;
    return spots.map(([x, y]) => {
      const found = context.getImageData(Math.round(x * scale), Math.round(y * scale), 1, 1).data;
      return colours.find(({ rgb }) => rgb.every((c, i) => Math.abs(c - found[i]!) < 14))?.name ?? 'none';
    });
  }, { shot, spots, colours }) as Seen[];
}

/** The page seen at the left and right of the middle, a third from the top. */
export const spread = async (page: Page): Promise<string> => {
  const { width, height } = page.viewportSize()!;
  return (await look(page, [[width / 2 - 60, height / 2], [width / 2 + 60, height / 2]])).join(' ');
};

export const seesSpread = (page: Page, wanted: string): Promise<void> => expect.poll(() => spread(page)).toBe(wanted);
export const current = (page: Page): Promise<number[]> => page.evaluate(() => window.viewer.pages);
export const seesPages = (page: Page, wanted: number[]): Promise<void> => expect.poll(() => current(page)).toEqual(wanted);

/** Where the white marks of the pages are: "left" or "right" of each half of a spread. */
export async function marks(page: Page): Promise<string[]> {
  const shot = (await page.screenshot()).toString('base64');
  const boxes = await page.evaluate(() => [...document.querySelectorAll('.fbk-paper canvas')].map((c) => c.getBoundingClientRect())
    .filter((r) => r.width > 0 && r.left >= 0 && r.right <= innerWidth).sort((a, b) => a.left - b.left).map(({ left, right, top }) => ({ left, right, top })));
  return await page.evaluate(async ({ shot, boxes }) => {
    const bitmap = await createImageBitmap(new Blob([Uint8Array.from(atob(shot), (c) => c.charCodeAt(0))]));
    const canvas = Object.assign(document.createElement('canvas'), { width: bitmap.width, height: bitmap.height });
    const context = canvas.getContext('2d')!;
    context.drawImage(bitmap, 0, 0);
    const scale = bitmap.width / innerWidth;
    const white = (x: number, y: number): boolean => context.getImageData(Math.round(x * scale), Math.round(y * scale), 1, 1).data.slice(0, 3).every((c) => c > 240);
    return boxes.map(({ left, right, top }) => (white(left + 20, top + 20) ? 'left' : white(right - 20, top + 20) ? 'right' : 'none'));
  }, { shot, boxes });
}
