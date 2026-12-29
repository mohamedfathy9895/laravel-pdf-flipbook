import type { Frame, Page } from '@playwright/test';
import { makePdf } from '../support/pdf.ts';
import { audit, expect, origins, publish, test } from './site.ts';

const pdf = makePdf(Array.from({ length: 9 }, (_, i) => ({ text: `Words of page ${i + 1}` })));
const script = (site: string) => `<script src="${site}/vendor/flipbook/embed.js" async></script>`;

/** Another website, with a content policy that forbids styles and scripts written into its pages. */
async function website(page: Page, body: string, { site = origins.local, host = 'http://blog.test', lang = 'en' } = {}): Promise<void> {
  await page.route(`${host}/**`, (route) => route.fulfill({
    contentType: 'text/html',
    headers: { 'Content-Security-Policy': `default-src 'none'; script-src ${site}; frame-src ${site}; img-src ${site}` },
    body: `<!doctype html><html lang="${lang}"><title>Blog</title><h1>Blog</h1><button>Before</button>${body}<button>After</button></html>`,
  }));
  await page.goto(`${host}/post`);
}

/** The publication inside the page. */
const inside = async (page: Page, site = origins.local): Promise<Frame> => {
  await expect.poll(() => page.frames().some((frame) => frame.url().startsWith(site))).toBe(true);
  return page.frames().find((frame) => frame.url().startsWith(site))!;
};
/** With the pages also drawn. */
const sees = async (frame: Frame, pages: string): Promise<void> => {
  await expect(frame.locator('.fbk-where input')).toHaveValue(pages, { timeout: 20_000 });
  await expect(frame.locator('.fbk-paper canvas').first()).toBeAttached();
};

/** What the website is told. */
async function listen(page: Page): Promise<() => Promise<[string, unknown][]>> {
  await page.addInitScript(() => {
    const told: [string, unknown][] = [];
    Object.assign(window, { told });
    for (const name of ['ready', 'pages', 'action', 'form', 'close']) document.addEventListener(`flipbook:${name}`, (event) => { told.push([name, (event as CustomEvent).detail]); });
  });
  return () => page.evaluate(() => (window as unknown as { told: [string, unknown][] }).told);
}

type Element = HTMLElement & { flipbook: { goTo(page: number): void; next(): void; close(): void } };

test('in the page of another website, which hears of it and can turn the pages', async ({ page, browser }) => {
  const address = await publish(page, 'local', pdf, `Embedded ${Math.random()}`);
  const reader = await (await browser.newContext({ viewport: { width: 1200, height: 900 } })).newPage();
  const told = await listen(reader);
  await website(reader, `<a id="book" href="${address}" data-flipbook-publication data-flipbook-page="4" data-flipbook-theme="dark" data-flipbook-hide="share, print">Spring issue</a>${script(origins.local)}`);
  const frame = await inside(reader);
  await sees(frame, '4-5');
  await expect(reader.locator('iframe')).toHaveAttribute('title', 'Spring issue');
  await expect(frame.locator('.fbk-reader')).toHaveAttribute('data-theme', 'dark');
  await expect(frame.getByRole('button', { name: 'Share' })).toHaveCount(0);
  await expect(frame.getByRole('link', { name: /new window/ })).toHaveAttribute('href', address);
  await expect.poll(told).toContainEqual(['ready', { pageCount: 9, pages: [4, 5] }]);

  await reader.evaluate(() => (document.getElementById('book') as Element).flipbook.goTo(8));
  await sees(frame, '8-9');
  await expect.poll(told).toContainEqual(['pages', { pages: [8, 9] }]);
  await audit(reader);

  // Messages from elsewhere do nothing, in both directions.
  await reader.evaluate(() => window.postMessage({ type: 'flipbook:pages', pages: [66] }, '*'));
  await frame.evaluate(() => window.postMessage({ type: 'flipbook:goTo', page: 1 }, '*'));
  await reader.waitForTimeout(500);
  expect(JSON.stringify(await told())).not.toContain('66');
  await sees(frame, '8-9');
  await reader.context().close();
});

test('over the page, by keyboard, and back to where one was', async ({ page, browser }) => {
  const address = await publish(page, 'local', pdf, `Popup ${Math.random()}`);
  const reader = await (await browser.newContext()).newPage();
  const told = await listen(reader);
  await website(reader, `<a href="${address}" data-flipbook-publication data-flipbook-mode="popup">Read it</a>${script(origins.local)}`);
  const link = reader.getByRole('link', { name: 'Read it' });
  await expect(link).toHaveAttribute('aria-haspopup', 'dialog');
  await link.focus();
  await reader.keyboard.press('Enter');
  const dialog = reader.getByRole('dialog', { name: 'Read it' });
  await expect(dialog).toBeVisible();
  await expect(dialog.getByRole('button', { name: 'Close' })).toBeFocused();
  await expect(dialog.getByRole('button', { name: 'Close' })).toHaveText('✕');
  let frame = await inside(reader);
  await sees(frame, '1');
  await audit(reader);

  // Into the book, where Escape first closes what is open there.
  await frame.locator('.fbk-stand').focus();
  await reader.keyboard.press('ArrowRight');
  await sees(frame, '2-3');
  await frame.getByRole('button', { name: 'Share' }).click();
  await expect(frame.getByRole('dialog', { name: 'Share' })).toBeVisible();
  await reader.keyboard.press('Escape');
  await expect(frame.getByRole('dialog', { name: 'Share' })).toBeHidden();
  await expect(dialog).toBeVisible();
  await reader.keyboard.press('Escape');
  await expect(dialog).toHaveCount(0);
  await expect(link).toBeFocused();
  await expect.poll(told).toContainEqual(['close', null]);
  expect(reader.frames()).toHaveLength(1);

  // Opened again where it was left.
  await link.click();
  frame = await inside(reader);
  await sees(frame, '2-3');
  await reader.getByRole('button', { name: 'Close' }).click();
  await expect(link).toBeFocused();
  await reader.context().close();
});

test('the codes that publishers copy work, in Arabic', async ({ page, browser }) => {
  const address = await publish(page, 'local', pdf, `Codes ${Math.random()}`, true);
  await page.getByRole('link', { name: 'Settings' }).click();
  await expect(page.getByLabel('Title')).toBeEnabled();
  await page.getByRole('link', { name: 'Share', exact: true }).click();
  await page.getByText('Show it on a website').click();
  await audit(page);
  const code = (name: string) => page.getByRole('textbox', { name }).inputValue();
  const [frameCode, coverCode] = [await code('In the page. Needs no script'), await code('The cover, which opens it over the page')];

  const context = await browser.newContext();
  let reader = await context.newPage();
  await website(reader, frameCode);
  await sees(await inside(reader), '1');
  await reader.close();

  reader = await context.newPage();
  await website(reader, coverCode, { lang: 'ar-EG' });
  const cover = reader.getByRole('link').filter({ has: reader.locator('img') });
  await expect.poll(() => cover.locator('img').evaluate((made: HTMLImageElement) => made.naturalWidth)).toBeGreaterThan(100);
  await expect(cover).toHaveAttribute('aria-haspopup', 'dialog');
  await cover.click();
  const frame = await inside(reader);
  await sees(frame, '1');
  await expect(frame.getByRole('button', { name: 'بحث' }).first()).toBeVisible();
  await expect(reader.getByRole('button', { name: 'إغلاق' })).toBeVisible();
  expect((await (await reader.request.get(address)).text())).toContain('json+oembed');
  await context.close();
});

test('only the websites that are named may show it', async ({ page, browser }) => {
  const address = await publish(page, 'bare', pdf, `Named ${Math.random()}`);
  const code = `<a href="${address}" data-flipbook-publication>Issue</a>${script(origins.bare)}`;
  const context = await browser.newContext();
  for (const [host, may] of [['http://friend.test', true], ['http://www.friend.test', true], ['http://blog.test', false]] as const) {
    const reader = await context.newPage();
    const told = await listen(reader);
    await website(reader, code, { site: origins.bare, host });
    await expect(reader.locator('iframe')).toBeVisible();
    if (may) await expect.poll(told).toContainEqual(['ready', { pageCount: 9, pages: [1] }]);
    else {
      // The browser shows an error of its own there, which cannot be asked in all of them.
      await reader.waitForTimeout(3000);
      expect(await told()).toEqual([]);
    }
    await reader.close();
  }
  await context.close();
});

test('a browser without cookies reads, shares and sends the form inside another website', async ({ page, browser, playwright }) => {
  const address = await publish(page, 'local', pdf, `Third ${Math.random()}`);
  await page.getByRole('link', { name: 'Settings' }).click();
  await expect(page.getByLabel('Title')).toBeEnabled();
  await page.getByRole('link', { name: 'Form', exact: true }).click();
  await page.getByLabel('Show the form to readers').check();
  await page.getByLabel('Before the first page').check();
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByText('Saved.')).toBeVisible();

  const context = await browser.newContext({ viewport: { width: 1200, height: 900 } });
  const reader = await context.newPage();
  await context.route(`${origins.local}/**`, async (route) => {
    const alone = await playwright.request.newContext();
    const { cookie, ...sent } = await route.request().allHeaders();
    const answer = await alone.fetch(route.request(), { headers: sent, maxRedirects: 0 });
    const { 'set-cookie': kept, ...headers } = answer.headers();
    await route.fulfill({ response: answer, headers });
    await alone.dispose();
  });
  const told = await listen(reader);
  await website(reader, `<div data-flipbook-publication="${address}" data-flipbook-height="600" data-flipbook-page="4"></div>${script(origins.local)}`, { lang: 'ar' });
  const frame = await inside(reader);
  await frame.getByLabel('البريد الإلكتروني').fill('mona@example.com');
  await frame.getByRole('button', { name: 'متابعة القراءة' }).click();
  await sees(frame, '4-5');
  await expect.poll(told).toContainEqual(['form', {}]);
  await frame.getByRole('button', { name: 'مشاركة' }).first().click();
  await frame.getByLabel('رابط قصير').check();
  await expect(frame.getByRole('dialog').getByRole('textbox').first()).toHaveValue(/\/s\/[0-9a-z]+$/);
  expect(await context.cookies()).toEqual([]);
  await context.close();
});
