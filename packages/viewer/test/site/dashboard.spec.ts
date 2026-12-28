import type { Browser, Page } from '@playwright/test';
import { makePdf } from '../support/pdf.ts';
import { audit, cron, expect, origins, publish, signIn, test } from './site.ts';

// Far from the time zone of the server, so that a mix-up is seen.
test.use({ timezoneId: 'Asia/Tokyo' });

const pdf = makePdf([{ text: 'one' }, { text: 'two' }]);
const status = (page: Page) => page.getByRole('status');
const save = async (page: Page, answer = 'Saved.'): Promise<void> => {
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(status(page)).toHaveText(answer);
};
/** What somebody who is not signed in gets. */
async function readers(browser: Browser, address: string): Promise<number> {
  const context = await browser.newContext();
  try { return (await context.request.get(address)).status(); } finally { await context.close(); }
}

test('a draft is given a title, a date and a password, and is then published', async ({ page, browser }) => {
  const title = `Draft ${Math.random()}`;
  const address = await publish(page, 'local', pdf, title, false, true);
  expect(await readers(browser, address)).toBe(404);
  await audit(page);

  await page.getByRole('link', { name: 'Settings' }).click();
  const field = page.getByLabel('Title');
  await expect(field).toHaveValue(title);
  await expect(page.getByLabel('Draft')).toBeChecked();
  const date = page.getByLabel('Date and time');
  await expect(date).toBeHidden();
  await audit(page);
  await field.fill(`${title} <b>`);
  await page.getByLabel('Scheduled').check();
  await expect(page.getByText('In your time zone, Asia/Tokyo.')).toBeVisible();

  await save(page, 'Not saved. Please check the marked fields.');
  await expect(date).toBeFocused();
  await date.fill('2020-01-01T10:00');
  await save(page, 'Not saved. Please check the marked fields.');
  await expect(date).toBeFocused();
  await expect(date).toHaveAccessibleDescription(/Please choose a date in the future/);
  await expect(date).toHaveAttribute('aria-invalid', 'true');
  await audit(page);

  await date.fill('2090-06-01T10:00');
  const sent = page.waitForRequest((request) => request.method() === 'PATCH');
  await save(page);
  expect((await sent).postDataJSON()).toEqual({ title: `${title} <b>`, state: 'scheduled', published_at: '2090-06-01T01:00:00.000Z' });
  await expect(date).toHaveValue('2090-06-01T10:00');
  await expect(date).not.toHaveAttribute('aria-invalid');
  await expect(page.getByRole('heading')).toHaveText(`${title} <b>`);
  expect(await readers(browser, address)).toBe(404);

  await page.getByRole('link', { name: 'Publications' }).click();
  const entry = page.getByRole('listitem').filter({ hasText: title });
  await expect(entry).toContainText('Scheduled');
  await expect(entry.locator('time')).toHaveText(/Jun 1, 2090.*10:00/);
  await entry.getByRole('link', { name: `${title} <b>`, exact: true }).click();

  // The date in the future is not kept for something that is online now.
  await page.getByLabel('Published').check();
  await expect(date).toHaveValue('');
  const password = page.getByRole('textbox', { name: 'Password' });
  await password.fill('short');
  await save(page, 'Not saved. Please check the marked fields.');
  await expect(password).toBeFocused();
  await expect(password).toHaveValue('short');
  await password.fill('open sesame');
  await save(page);
  await expect(password).toHaveValue('');
  await expect(password).toHaveAccessibleDescription(/Readers are asked for a password/);
  await expect(date).not.toHaveValue('');
  expect(await readers(browser, address)).toBe(200);
  const guest = await browser.newContext();
  expect(await (await guest.request.get(address)).text()).toContain('type="password"');

  await page.getByLabel('Take the password away').check();
  await expect(password).toBeDisabled();
  await save(page);
  expect(await (await guest.request.get(address)).text()).not.toContain('type="password"');
  await guest.close();
});

test('a title is needed, and a date that is half filled in is not lost', async ({ page, browserName }) => {
  await publish(page, 'local', pdf, 'Half');
  await page.getByRole('link', { name: 'Settings' }).click();
  const title = page.getByLabel('Title');
  await title.fill(' ');
  await save(page, 'Not saved. Please check the marked fields.');
  await expect(title).toBeFocused();
  await expect(title).toHaveAccessibleDescription(/Please enter a title/);
  await title.fill('Whole');
  // Only Chromium lets a test empty one part of a date by key.
  if (browserName === 'chromium') {
    const date = page.getByLabel('Date and time');
    await date.focus();
    await page.keyboard.press('Backspace');
    await save(page, 'Not saved. Please check the marked fields.');
    await expect(date).toHaveAccessibleDescription(/choose a date in the past/);
    await date.fill('2020-01-01T10:00');
  }
  await save(page);
  await expect(page.getByRole('heading')).toHaveText('Whole');
});

test('an address is changed, and the old one still leads there', async ({ page }) => {
  const [one, two] = [`one-${Date.now()}-${Math.floor(Math.random() * 1e6)}`, `two-${Date.now()}-${Math.floor(Math.random() * 1e6)}`];
  const address = await publish(page, 'local', pdf, one);
  await page.getByRole('link', { name: 'Settings' }).click();
  const name = page.getByLabel('Name in the address');
  await expect(name).toHaveValue(one);
  await name.fill('???');
  await save(page, 'Not saved. Please check the marked fields.');
  await expect(name).toHaveAccessibleDescription(/Please choose another name/);
  await name.fill(two);
  await save(page);
  const link = page.getByRole('link', { name: `/read/${two}` });
  await expect(link).toHaveAttribute('href', `${origins.local}/read/${two}`);
  await page.goto(`${address}?page=2`);
  await expect(page).toHaveURL(`${origins.local}/read/${two}?page=2`);
  await expect(page.getByRole('button', { name: 'Previous page' })).toBeVisible();
});

test('a change is not saved for somebody who has been signed out', async ({ page }) => {
  await publish(page, 'local', pdf, 'Signed out');
  await page.getByRole('link', { name: 'Settings' }).click();
  await page.getByLabel('Title').fill('Changed');
  await page.context().clearCookies({ name: 'user' });
  await save(page, 'Not saved: you are no longer signed in. Please load this page again.');
  await expect(page.getByLabel('Title')).toHaveValue('Changed');
});

test('bare: the list leads to work that was cut off', async ({ page }) => {
  const title = `Cut ${Math.random()}`;
  let cut = true;
  await page.route(/\/pages\/2$/, (route) => (cut ? undefined : route.continue()));
  page.on('dialog', (dialog) => void dialog.accept());
  await signIn(page, 'bare');
  await page.goto(`${origins.bare}/flipbook/new`);
  await page.getByLabel('PDF file').setInputFiles({ name: 'cut.pdf', mimeType: 'application/pdf', buffer: pdf });
  await page.getByLabel('Title').fill(title);
  await page.getByRole('button', { name: 'Upload' }).click();
  await expect(page).toHaveURL(/version=\d+$/);
  await expect(async () => { await cron(page, 'bare'); await expect(status(page)).toContainText('text and cover', { timeout: 4_000 }); }).toPass();
  await expect.poll(() => page.getByRole('progressbar').evaluate((bar: HTMLProgressElement) => bar.value)).toBe(0.5);

  await page.goto(`${origins.bare}/flipbook`);
  const entry = page.getByRole('listitem').filter({ hasText: title });
  await expect(entry).toContainText('Some text or the cover is still missing.');
  await audit(page);
  cut = false;
  await entry.getByRole('link', { name: `Finish it now: ${title}` }).click();
  await expect(status(page)).toHaveText('The PDF is online.');
  await page.getByRole('link', { name: 'Publications' }).click();
  await expect(entry).toBeVisible();
  await expect(entry).not.toContainText('missing');
});

test('the dashboard in Arabic on a phone', async ({ page }) => {
  const title = `العدد ${Math.random()}`;
  await publish(page, 'local', pdf, title, true);
  const settings = await page.getByRole('link', { name: 'Settings' }).getAttribute('href');
  await signIn(page, 'local', 'ar');
  await page.setViewportSize({ width: 320, height: 640 });
  for (const address of [`${origins.local}/flipbook`, settings!]) {
    await page.goto(address);
    await expect(page.getByText(title).first()).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    await audit(page);
  }
  await expect(page.getByLabel('من اليمين إلى اليسار')).toBeChecked();
  await page.getByLabel('مسودة').check();
  await page.getByRole('button', { name: 'حفظ' }).click();
  await expect(status(page)).toHaveText('تم الحفظ.');
});
