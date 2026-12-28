import { readFileSync } from 'node:fs';
import { AxeBuilder } from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';
import jsqr from 'jsqr';
import type { ReaderOptions } from '../../src/index.ts';
import { openReader, seesPages, test } from '../support/book.ts';
import { makePdf } from '../support/pdf.ts';

const book = makePdf(Array.from({ length: 6 }, () => ({})));
const link = (page: Page) => page.getByRole('textbox', { name: 'Link' });
const button = (page: Page, name: string) => page.getByRole('button', { name, exact: true });

/** What a phone reads from the picture on the screen. */
async function scan(page: Page): Promise<string | undefined> {
  const shot = (await page.locator('.fbk-qr').screenshot()).toString('base64');
  const { data, width, height } = await page.evaluate(async (shot) => {
    const bitmap = await createImageBitmap(new Blob([Uint8Array.from(atob(shot), (c) => c.charCodeAt(0))]));
    const context = Object.assign(document.createElement('canvas'), { width: bitmap.width, height: bitmap.height }).getContext('2d')!;
    context.drawImage(bitmap, 0, 0);
    return { data: [...context.getImageData(0, 0, bitmap.width, bitmap.height).data], width: bitmap.width, height: bitmap.height };
  }, shot);
  return ((jsqr as unknown as { default?: typeof jsqr }).default ?? jsqr)(Uint8ClampedArray.from(data), width, height)?.data;
}

for (const [language, theme] of [['en', 'light'], ['ar', 'dark']] as const) {
  test(`axe finds no errors in the share dialog, ${language}, ${theme}`, async ({ page, site }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await openReader(page, site, book, { language, theme });
    await button(page, language === 'en' ? 'More' : 'المزيد').click();
    await button(page, language === 'en' ? 'Share…' : 'مشاركة…').click();
    await expect(page.getByRole('dialog')).toBeVisible();
    expect(await page.evaluate(() => { const box = document.querySelector('.fbk-share')!; return box.scrollWidth <= box.clientWidth; })).toBe(true);
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(violations.map(({ id, nodes }) => [id, nodes.map(({ html }) => html)])).toEqual([]);
  });
}

test('the link is shown, copied, sent and scanned', async ({ page, site, browserName }) => {
  await openReader(page, site, book, { title: 'Tea & milk', share: { url: 'https://example.com/read/tea?from=mail#top' } });
  await button(page, 'Next page').click();
  await seesPages(page, [2, 3]);
  await button(page, 'Share').click();
  await expect(link(page)).toHaveValue('https://example.com/read/tea?from=mail');
  await expect(page.getByRole('link', { name: 'X (opens in a new window)' })).toHaveAttribute('href', 'https://x.com/intent/post?text=Tea%20%26%20milk&url=https%3A%2F%2Fexample.com%2Fread%2Ftea%3Ffrom%3Dmail');
  await expect(page.getByRole('link', { name: 'Email' })).toHaveAttribute('href', /^mailto:/);
  await page.getByLabel('Open it at page 2').check();
  const address = 'https://example.com/read/tea?from=mail&page=2';
  await expect(link(page)).toHaveValue(address);
  await expect(page.getByRole('link', { name: 'WhatsApp (opens in a new window)' })).toHaveAttribute('href', new RegExp(encodeURIComponent(address)));
  expect(await scan(page)).toBe(address);

  if (browserName === 'chromium') await page.context().grantPermissions(['clipboard-read', 'clipboard-write']);
  await button(page, 'Copy').click();
  await expect(page.getByRole('dialog').getByRole('status')).toHaveText('The link was copied.');
  if (browserName === 'chromium') expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(address);

  const [saved] = await Promise.all([page.waitForEvent('download'), button(page, 'Save the QR code').click()]);
  expect(saved.suggestedFilename()).toBe('Tea & milk.png');
  expect(readFileSync(await saved.path()).subarray(1, 4).toString()).toBe('PNG');

  // The keys do not turn the pages behind it.
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('Escape');
  await expect(page.getByRole('dialog')).toBeHidden();
  await expect(button(page, 'Share')).toBeFocused();
  await seesPages(page, [2, 3]);
});

test('says so when copying is not allowed, and leaves the text selected', async ({ page, site }) => {
  await openReader(page, site, book);
  await page.evaluate(() => {
    Object.defineProperty(navigator, 'clipboard', { value: undefined });
    document.execCommand = () => false;
  });
  await button(page, 'Share').click();
  await button(page, 'Copy').click();
  await expect(page.getByRole('dialog').getByRole('status')).toHaveText(/with your keyboard/);
  expect(await page.evaluate(() => { const { value, selectionStart, selectionEnd } = document.activeElement as HTMLInputElement; return value.slice(selectionStart!, selectionEnd!); })).toBe(`${site.origin}/`);
});

test('short links come from the site, and only when asked for', async ({ page, site }) => {
  site.pdfs.set('book.pdf', book);
  await page.goto(site.origin);
  await page.evaluate(async () => {
    const { read } = await import(`${location.origin}/dist/flipbook.js`) as typeof import('../../src/index.ts');
    const asked: unknown[] = [];
    const share: ReaderOptions['share'] = { networks: ['email', 'nonsense'], short: async (page) => {
      asked.push(page);
      if (asked.length > 2) throw new Error('No more.');
      return `https://example.com/s/${page ?? 'all'}`;
    } };
    Object.assign(window, { asked, reader: read(document.getElementById('book')!, { pdf: '/pdf/book.pdf', page: 4, share }) });
    window.viewer = await window.reader.ready;
  });
  const asked = () => page.evaluate(() => (window as unknown as { asked: unknown[] }).asked);
  await button(page, 'Share').click();
  await expect(page.getByRole('dialog').getByRole('link')).toHaveCount(1);
  expect(await asked()).toEqual([]);
  await page.getByLabel('Short link').check();
  await expect(link(page)).toHaveValue('https://example.com/s/all');
  await page.getByLabel('Open it at page 4').check();
  await expect(link(page)).toHaveValue('https://example.com/s/4');
  await page.getByLabel('Open it at page 4').uncheck();
  await expect(link(page)).toHaveValue('https://example.com/s/all');
  expect(await asked(), 'each only once').toEqual([null, 4]);
  await button(page, 'Close').click();
  await button(page, 'Next page').click();
  await seesPages(page, [6]);
  await button(page, 'Share').click();
  await page.getByLabel('Open it at page 6').check();
  await expect(page.getByRole('dialog').getByRole('status')).toHaveText(/The long one works/);
  await expect(page.getByLabel('Short link')).not.toBeChecked();
  await expect(link(page)).toHaveValue(`${site.origin}/?page=6`);
});

test('sharing can be left out', async ({ page, site }) => {
  await openReader(page, site, book, { share: false });
  await expect(button(page, 'Full screen')).toBeVisible();
  await expect(button(page, 'Share')).toHaveCount(0);
});
