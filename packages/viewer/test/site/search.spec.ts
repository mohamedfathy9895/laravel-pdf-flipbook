import { makePdf } from '../support/pdf.ts';
import { audit, cron, expect, publish, seesSpread, test, type Kind } from './site.ts';

const pdf = (texts: string[]): Buffer => makePdf(texts.map((text) => ({ text })));
const first = pdf(['Cover', 'Along the Nile we travelled nine days', 'Boats', 'Old boats on the Nile', 'Birds', 'End']);
const second = pdf(['New cover', 'Letters', 'Chess', 'Old boats on the Nile', 'Along the Nile we travelled nine days', 'End']);

for (const kind of ['local', 's3', 'bare'] as Kind[]) {
  test(`${kind}: a reader searches, quotes, and the quote moves with its words`, async ({ page, browser }) => {
    const address = await publish(page, kind, first, 'Weekly');
    const reader = await (await browser.newContext()).newPage();
    await reader.goto(address);
    await seesSpread(reader, 'none 1');
    await reader.getByRole('button', { name: 'Search', exact: true }).click();
    await reader.getByRole('searchbox').fill('NILE');
    const panel = reader.getByRole('region', { name: 'Search' });
    await expect(panel.getByRole('listitem')).toHaveText(['Page 2Along the Nile we travelled nine days', 'Page 4Old boats on the Nile']);
    await audit(reader);
    await panel.getByRole('listitem').first().getByRole('button').click();
    await expect.poll(() => reader.evaluate(() => new URL(location.href).searchParams.get('page'))).toBe('2');
    const paper = reader.locator('.fbk-book .fbk-paper[data-page="2"]');
    await expect(paper.locator('.fbk-mark')).toHaveCount(1);
    await reader.getByRole('button', { name: 'Close', exact: true }).first().click();

    await reader.getByRole('button', { name: 'More' }).click();
    await reader.getByRole('button', { name: 'Quote or copy text' }).click();
    await expect(async () => {
      const box = (await paper.boundingBox())!;
      // "the Nile we", on the line that the PDF draws 300 points above its end.
      await reader.mouse.move(box.x + box.width * 0.22, box.y + box.height * 0.62);
      await reader.mouse.down();
      await reader.mouse.move(box.x + box.width * 0.35, box.y + box.height * 0.62, { steps: 3 });
      await reader.mouse.up();
      await expect(reader.getByRole('region', { name: 'Quote or copy text' }).getByRole('status')).toHaveText('“the Nile we”', { timeout: 1000 });
    }).toPass();
    await reader.getByRole('button', { name: 'Share the quote' }).click();
    const dialog = reader.getByRole('dialog', { name: 'Share' });
    await expect(dialog.locator('blockquote')).toHaveText('“the Nile we”');
    await dialog.getByLabel('Short link').check();
    const link = await dialog.getByRole('textbox', { name: 'Link' }).inputValue();
    expect(link).toMatch(/\/s\/[a-z2-9]{7}$/);

    // Somebody else opens it.
    const other = await (await browser.newContext()).newPage();
    await other.goto(link);
    await seesSpread(other, '2 3');
    await expect(other.locator('.fbk-book .fbk-paper[data-page="2"] .fbk-mark')).toHaveCount(1);
    await expect(other).toHaveURL(/\?quote=/);
    await other.getByRole('button', { name: 'More' }).click();
    await other.getByRole('button', { name: 'Read as text' }).click();
    await expect(other.getByRole('dialog').getByText('Along the Nile we travelled nine days')).toBeVisible();
    await audit(other);

    await page.goto(address);
    await page.goBack();
    await page.getByRole('link', { name: 'Settings' }).click();
    await page.getByRole('navigation').getByRole('link', { name: 'PDF', exact: true }).click();
    await page.getByRole('link', { name: 'Replace the PDF' }).click();
    await page.getByLabel('PDF file').setInputFiles({ name: 'new.pdf', mimeType: 'application/pdf', buffer: second });
    await page.getByRole('button', { name: 'Upload' }).click();
    await expect(async () => {
      await cron(page, kind);
      await expect(page.getByRole('status')).toHaveText('The PDF is online.', { timeout: 4_000 });
    }).toPass({ timeout: 30_000 });
    await other.goto(link);
    await seesSpread(other, '4 5');
    await expect(other.locator('.fbk-book .fbk-paper[data-page="5"] .fbk-mark')).toHaveCount(1);

    // The first reader comes back.
    await reader.goto(address);
    await expect(reader.getByText('Last time you were on page 2.')).toBeVisible();
    await reader.getByRole('button', { name: 'Go there' }).click();
    await seesSpread(reader, '2 3');
    await reader.context().close();
    await other.context().close();
  });
}
