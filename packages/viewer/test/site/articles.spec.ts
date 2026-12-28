import type { Page } from '@playwright/test';
import { makePdf } from '../support/pdf.ts';
import { audit, expect, origins, publish, seesSpread, signIn, test, type Kind } from './site.ts';

const pdf = (pages = 8): Buffer => makePdf(Array.from({ length: pages }, (_, i) => ({ text: `Words of page ${i + 1}` })));
const status = (page: Page) => page.getByRole('status');
const save = async (page: Page, answer = 'Saved.'): Promise<void> => {
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(status(page)).toHaveText(answer);
};
const articles = async (page: Page): Promise<void> => {
  await page.getByRole('link', { name: 'Settings' }).click();
  await page.getByRole('link', { name: 'Articles' }).click();
  await expect(page.getByLabel('Title')).toBeEnabled();
};
/** A picture as it arrives: its size, and the colour in its middle. */
const look = (page: Page, address: string) => page.evaluate(async (address) => {
  const bitmap = await createImageBitmap(await (await fetch(address)).blob());
  const context = Object.assign(document.createElement('canvas'), { width: bitmap.width, height: bitmap.height }).getContext('2d')!;
  context.drawImage(bitmap, 0, 0);
  return { size: [bitmap.width, bitmap.height], colour: [...context.getImageData(bitmap.width / 2, bitmap.height / 2, 1, 1).data].slice(0, 3) };
}, address);

for (const kind of ['local', 'bare'] as Kind[]) {
  test(`${kind}: an article is made, found, changed and deleted`, async ({ page }) => {
    const title = `Issue ${Math.random()}`;
    const address = await publish(page, kind, pdf(), title);
    await articles(page);
    await expect(page.getByText('There are no articles yet.')).toBeVisible();
    await audit(page);

    await save(page, 'Not saved. Please check the marked fields.');
    await expect(page.getByLabel('Title')).toBeFocused();
    await page.getByLabel('Title').fill('Along the Nile');
    await page.getByLabel('First page', { exact: true }).fill('9');
    await save(page, 'Not saved. Please check the marked fields.');
    await expect(page.getByLabel('First page', { exact: true })).toHaveAccessibleDescription(/a page of this publication/);
    await audit(page);
    await page.getByLabel('First page', { exact: true }).fill('4');
    await page.getByLabel('Last page').fill('5');
    await page.getByLabel('Section').fill('Travel');
    await page.getByLabel('Short text').fill('Slowly along the river.');
    await save(page);
    await expect(page.getByRole('listitem')).toContainText('Pages 4 to 5');
    await audit(page);

    const read = (await page.getByRole('link', { name: 'Read it: Along the Nile' }).getAttribute('href'))!;
    expect(read).toBe(`${address}/along-the-nile`);
    const head = await (await page.request.get(read)).text();
    const picture = /property="og:image" content="([^"]+)"/.exec(head)![1]!;
    expect((await look(page, picture)).size).toEqual([1200, 630]);
    expect((await look(page, picture.replace('share.jpg', 'image.jpg'))).size).toEqual([1200, 1600]);

    // From another page of the site.
    await page.goto(`${origins[kind]}/highlights/${address.split('/').pop()}`);
    await audit(page);
    await expect(page.getByRole('region', { name: 'In this issue' }).locator('img')).toHaveJSProperty('naturalWidth', 1200);
    await page.getByRole('link', { name: /Along the Nile/ }).click();
    await expect(page).toHaveTitle(`Along the Nile - ${title}`);
    await seesSpread(page, '4 5');
    await expect(page).toHaveURL(read);
    await page.getByRole('button', { name: 'Next page' }).click();
    await expect(page).toHaveURL(`${read}?page=6`);
    await page.getByRole('button', { name: 'Previous page' }).click();
    await expect(page).toHaveURL(read);
    await page.getByRole('button', { name: 'Pages and contents' }).click();
    await page.getByRole('button', { name: 'Contents', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Along the Nile' })).toBeVisible();

    await page.goto(`${origins[kind]}/flipbook`);
    await page.getByRole('link', { name: title, exact: true }).click();
    await page.getByRole('link', { name: 'Articles' }).click();
    await page.getByRole('button', { name: 'Edit: Along the Nile' }).click();
    await expect(page.getByLabel('Short text')).toHaveValue('Slowly along the river.');
    await expect(page.getByLabel('As it is')).toBeChecked();
    await page.getByRole('radio', { name: 'Another picture' }).check();
    await save(page, 'Not saved. Please check the marked fields.');
    await expect(page.locator('input[type=file]')).toHaveAccessibleDescription('Please choose a picture.');
    // Transparent, and wider than needed.
    const png = Buffer.from(await page.evaluate(async () => {
      const canvas = Object.assign(document.createElement('canvas'), { width: 2000, height: 1000 });
      canvas.getContext('2d')!.clearRect(0, 0, 1, 1);
      return [...new Uint8Array(await (await new Promise<Blob>((done) => { canvas.toBlob((blob) => done(blob!)); })).arrayBuffer())];
    }));
    await page.locator('input[type=file]').setInputFiles({ name: 'p.png', mimeType: 'image/png', buffer: png });
    await page.getByLabel('Title').fill('Up the Nile');
    await page.getByLabel('Name in the address').fill('up-the-nile');
    await save(page);
    await expect(page.getByRole('link', { name: 'Read it: Up the Nile' })).toHaveAttribute('href', `${address}/up-the-nile`);
    const now = await (await page.request.get(read)).text();
    const other = /property="og:image" content="([^"]+)"/.exec(now)![1]!;
    expect(other).not.toBe(picture);
    expect(await look(page, other.replace('share.jpg', 'image.jpg'))).toEqual({ size: [1600, 800], colour: [255, 255, 255] });

    page.once('dialog', (dialog) => void dialog.accept());
    await page.getByRole('button', { name: 'Delete: Up the Nile' }).click();
    await expect(status(page)).toHaveText('The article was deleted.');
    expect((await page.request.get(read)).status()).toBe(404);

    await page.getByRole('link', { name: 'Settings' }).click();
    page.once('dialog', (dialog) => void dialog.dismiss());
    await page.getByRole('button', { name: 'Delete this publication' }).click();
    await expect(page.getByRole('heading')).toHaveText(title);
    page.once('dialog', (dialog) => void dialog.accept());
    await page.getByRole('button', { name: 'Delete this publication' }).click();
    await expect(page.getByRole('heading', { name: 'Publications' })).toBeVisible();
    await expect(page.getByText(title)).toHaveCount(0);
    expect((await page.request.get(address)).status()).toBe(404);
  });
}

test('articles in Arabic on a phone', async ({ page }) => {
  await publish(page, 'local', pdf(2), 'العدد', true);
  await articles(page);
  await signIn(page, 'local', 'ar');
  await page.setViewportSize({ width: 320, height: 640 });
  await page.reload();
  await page.getByLabel('العنوان').fill('النيل في الشتاء');
  await page.getByLabel('الصفحة الأولى').fill('2');
  await page.getByRole('button', { name: 'حفظ' }).click();
  await expect(status(page)).toHaveText('تم الحفظ.');
  await expect(page.getByRole('listitem')).toContainText('الصفحة 2');
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
  await audit(page);
});
