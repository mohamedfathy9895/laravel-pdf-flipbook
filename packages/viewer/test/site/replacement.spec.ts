import type { Page } from '@playwright/test';
import { makePdf } from '../support/pdf.ts';
import { audit, cron, expect, publish, seesSpread, test, type Kind } from './site.ts';

const pdf = (texts: string[], weight = 0): Buffer => makePdf(texts.map((text) => ({ text })), weight);
const [LETTER, NILE, CHESS] = ['Dear readers welcome to this issue', 'Along the Nile we travelled nine days', 'The old master moved his knight'] as const;
const FILL = ['ants bees cats', 'dogs eels foxes', 'goats hens ibex', 'jays kites lions'];
const tab = (page: Page, name: string) => page.getByRole('navigation').getByRole('link', { name, exact: true }).click();
const status = (page: Page) => page.getByRole('status');

for (const kind of ['local', 's3', 'bare'] as Kind[]) {
  test(`${kind}: a PDF is replaced and brought back`, async ({ page, browser }) => {
    // Heavy, so that the reader has not loaded all of it when it is replaced.
    const address = await publish(page, kind, pdf([LETTER, NILE, ...FILL, ...FILL, ...FILL], 400_000), 'Weekly');
    await page.getByRole('link', { name: 'Settings' }).click();
    await tab(page, 'Articles');
    await expect(page.getByLabel('Title')).toBeEnabled();
    await page.getByLabel('Title').fill('Nile');
    await page.getByLabel('First page', { exact: true }).fill('2');
    await page.getByRole('radio', { name: 'None' }).check();
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(status(page)).toHaveText('Saved.');

    // Not signed in: publishers can go on reading the old one.
    const guest = await browser.newContext();
    const other = await guest.newPage();
    await other.goto(address);
    await expect(other.getByRole('button', { name: 'Next page' })).toBeVisible();

    await tab(page, 'PDF');
    await audit(page);
    await page.getByRole('link', { name: 'Replace the PDF' }).click();
    await expect(page.getByRole('heading')).toHaveText('A new PDF for: Weekly');
    await expect(page.getByLabel('Title')).toHaveCount(0);
    await audit(page);
    await page.getByLabel('PDF file').setInputFiles({ name: 'new.pdf', mimeType: 'application/pdf', buffer: pdf([LETTER, CHESS, CHESS, NILE]) });
    await page.getByRole('button', { name: 'Upload' }).click();
    await expect(async () => {
      await cron(page, kind);
      await expect(status(page)).toHaveText('The PDF is online.', { timeout: 4_000 });
    }).toPass({ timeout: 30_000 });
    await expect(page.getByRole('link', { name: 'Read it' })).toHaveAttribute('href', address);

    if (kind !== 's3') {
      // Links of S3 go on working for their time.
      const field = other.getByRole('textbox', { name: 'Go to page' });
      await field.fill('13');
      await field.press('Enter');
      await expect(other.getByText('A new version of this document was published. Please load the page again.')).toBeVisible();
    }
    await guest.close();

    await page.getByRole('link', { name: 'Publications' }).click();
    const entry = page.getByRole('listitem').filter({ hasText: 'Some articles may be on another page now.' }).filter({ has: page.locator(`a[href="${address}"]`) });
    await entry.getByRole('link', { name: /Check the articles/ }).click();
    await expect(page.getByRole('listitem')).toContainText('This article seems to begin on page 4 now.');
    await audit(page);
    await page.getByRole('button', { name: 'Move it to page 4: Nile' }).click();
    await expect(status(page)).toHaveText('Saved.');
    await expect(page.getByRole('listitem')).toContainText('Page 4');
    await page.goto(`${address}/nile`);
    await seesSpread(page, '4 none');

    await page.goBack();
    await tab(page, 'PDF');
    page.on('dialog', (dialog) => void dialog.accept());
    await page.getByRole('button', { name: 'Put it online' }).click();
    await expect(page.getByRole('listitem').filter({ hasText: 'PDF number 1' })).toContainText('Online');
    await page.getByRole('button', { name: 'Delete' }).click();
    await expect(page.getByRole('listitem')).toHaveCount(1);
    await page.goto(`${address}/nile`);
    await seesSpread(page, '2 3');
  });
}
