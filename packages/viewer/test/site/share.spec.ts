import { readFileSync } from 'node:fs';
import { makePdf } from '../support/pdf.ts';
import { audit, expect, origins, publish, seesSpread, signIn, test } from './site.ts';

const pdf = makePdf(Array.from({ length: 8 }, (_, i) => ({ text: `Words of page ${i + 1}` })));

test('a reader shares a page by a short link, and somebody else opens it', async ({ page, browser }) => {
  const address = await publish(page, 'local', pdf, `Share ${Math.random()}`);
  // Somebody who is not signed in.
  const reader = await (await browser.newContext()).newPage();
  await reader.goto(`${address}?page=4`);
  await seesSpread(reader, '4 5');
  await reader.getByRole('button', { name: 'Share' }).click();
  const link = reader.getByRole('textbox', { name: 'Link' });
  await expect(link).toHaveValue(address);
  await reader.getByLabel('Open it at page 4').check();
  await expect(link).toHaveValue(`${address}?page=4`);
  await reader.getByLabel('Short link').check();
  await expect(link).toHaveValue(/\/s\/[a-z2-9]{7}$/);
  await audit(reader);
  const short = await link.inputValue();
  await reader.context().close();

  const other = await (await browser.newContext()).newPage();
  await other.goto(short);
  await seesSpread(other, '4 5');
  await expect(other).toHaveURL(`${address}?page=4`);
  await other.context().close();
});

test('the publisher gets links, QR codes and a text for each article', async ({ page, browserName }) => {
  const title = `Kit ${Math.random()}`;
  const address = await publish(page, 'local', pdf, title);
  await page.getByRole('link', { name: 'Settings' }).click();
  await page.getByRole('link', { name: 'Articles' }).click();
  await page.getByLabel('Title').fill('Along the Nile');
  await page.getByLabel('Author').fill('Mona');
  await page.getByLabel('First page', { exact: true }).fill('4');
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByRole('status')).toHaveText('Saved.');
  await page.getByRole('link', { name: 'Share' }).click();
  await expect(page.getByRole('listitem')).toHaveCount(2);
  await audit(page);

  const kit = page.getByRole('listitem').filter({ hasText: 'Along the Nile' });
  const short = await kit.getByLabel('Short link', { exact: true }).inputValue();
  await expect(kit.getByLabel('Text to send')).toHaveValue(`Along the Nile\nMona\n${short}`);
  if (browserName === 'chromium') await page.context().grantPermissions(['clipboard-read', 'clipboard-write'], { origin: origins.local });
  await kit.getByRole('button', { name: 'Copy the text: Along the Nile' }).click();
  await expect(page.getByRole('status')).toHaveText('Copied.');
  await kit.getByLabel('Text to send').fill('Dear Mona & all\nit is online');
  await expect(kit.getByRole('link', { name: 'Send it by email: Along the Nile' })).toHaveAttribute('href', 'mailto:?subject=Along%20the%20Nile&body=Dear%20Mona%20%26%20all%0D%0Ait%20is%20online');
  for (const [name, file, start] of [['Save the QR code: Along the Nile', 'along-the-nile.png', '89504e47'], ['Save the picture: Along the Nile', 'along-the-nile.jpg', 'ffd8ff']] as const) {
    const [saved] = await Promise.all([page.waitForEvent('download'), kit.locator(`[aria-label="${name}"]`).click()]);
    expect(saved.suggestedFilename()).toBe(file);
    expect(readFileSync(await saved.path()).toString('hex').startsWith(start)).toBe(true);
  }
  await page.goto(short);
  await expect(page).toHaveURL(`${address}/along-the-nile`);
  await seesSpread(page, '4 5');
});

test('the page for sharing in Arabic on a phone', async ({ page }) => {
  await publish(page, 'local', pdf, 'العدد', true, true);
  await page.getByRole('link', { name: 'Settings' }).click();
  // WebKit reports scripts that were still loading when the page is left.
  await expect(page.getByLabel('Title')).toBeEnabled();
  await signIn(page, 'local', 'ar');
  await page.setViewportSize({ width: 320, height: 640 });
  await page.reload();
  await expect(page.getByLabel('العنوان', { exact: true })).toBeEnabled();
  await page.getByRole('link', { name: 'المشاركة' }).click();
  await expect(page.getByText('غير متاح للجميع بعد')).toBeVisible();
  await expect(page.locator('.qr svg')).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
  await audit(page);
});
