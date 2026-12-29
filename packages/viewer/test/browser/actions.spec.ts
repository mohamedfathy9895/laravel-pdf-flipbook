import { expect } from '@playwright/test';
import { openReader, seesPages, test } from '../support/book.ts';
import { makePdf } from '../support/pdf.ts';

const book = makePdf(Array.from({ length: 6 }, (_, i) => ({ text: `Words of page ${i + 1}` })));

test('the site is told what the reader does', async ({ page, site }) => {
  // It waits on purpose, and has many steps.
  test.slow();
  await openReader(page, site, book, { download: '/pdf/book.pdf' });
  const did = () => page.evaluate(() => (window as unknown as { did: string[] }).did);
  await page.evaluate(async () => {
    const { read } = await import('/dist/flipbook.js' as string) as typeof import('../../src/index.ts');
    const told: string[] = (window as unknown as { did: string[] }).did = [];
    await window.reader.destroy();
    window.reader = read(document.getElementById('book')!, { pdf: '/pdf/book.pdf', onAction: (kind, name) => told.push(`${kind}: ${name}`), quote: async () => ({ text: 'Words', url: 'https://example.com/?quote=1' }) });
    await window.reader.ready;
    window.print = () => undefined;
  });
  await seesPages(page, [1]);
  const button = (name: string) => page.getByRole('button', { name, exact: true });
  await button('Search').click();
  const field = page.getByRole('searchbox');
  // Typed slowly: only the whole word counts.
  await field.pressSequentially('page', { delay: 500 });
  await expect.poll(did).toEqual(['search: page']);
  await field.fill('words');
  await page.getByRole('button', { name: /^Page 4/ }).click();
  await expect.poll(did).toEqual(['search: page', 'search: words']);
  await button('Share').click();
  await page.getByRole('link', { name: /^X / }).evaluate((link: HTMLAnchorElement) => { link.addEventListener('click', (event) => event.preventDefault()); link.click(); });
  await Promise.all([page.waitForEvent('download'), button('Save the QR code').click()]);
  await page.getByRole('dialog').getByRole('button', { name: 'Close' }).click();
  await button('More').click();
  await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Download' }).click()]);
  expect((await did()).slice(2)).toEqual(['share: x', 'share: qr', 'download: ']);
});
