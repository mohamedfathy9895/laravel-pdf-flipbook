import type { Page } from '@playwright/test';
import { makePdf } from '../support/pdf.ts';
import { audit, expect, origins, publish, seesSpread, signIn, test, type Kind } from './site.ts';

const pdf = makePdf(Array.from({ length: 8 }, (_, i) => ({ text: `Words of page ${i + 1}` })));

/** Sets up the form as its publisher. */
async function setUp(page: Page, choose: (page: Page) => Promise<void>): Promise<void> {
  await page.getByRole('link', { name: 'Settings' }).click();
  await expect(page.getByLabel('Title')).toBeEnabled();
  await page.getByRole('link', { name: 'Form', exact: true }).click();
  await page.getByLabel('Show the form to readers').check();
  await choose(page);
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByText('Saved.')).toBeVisible();
}

const tend = async (page: Page, kind: Kind): Promise<void> => expect((await page.request.post(`${origins[kind]}/run/flipbook:tend`)).ok()).toBe(true);

for (const kind of ['local', 's3'] as const) {
  test(`a reader sees some pages, and all of them after the form, ${kind}`, async ({ page, browser }) => {
    const address = await publish(page, kind, pdf, `Gate ${Math.random()}`);
    await setUp(page, async () => {
      await page.getByLabel('After some pages').check();
      await page.getByLabel('Pages that can be read before').fill('3');
      await page.getByLabel('Consent', { exact: true }).fill('Send me news');
      await audit(page);
    });
    await expect(page.getByText('is being made')).toBeVisible();
    // Runs of other tests may hold the lock, and then do this one as well.
    await expect(async () => {
      await tend(page, kind);
      await page.reload();
      await expect(page.getByText('is being made')).toBeHidden({ timeout: 1000 });
    }).toPass({ timeout: 30_000 });

    const context = await browser.newContext();
    const reader = await context.newPage();
    await reader.goto(address);
    await seesSpread(reader, 'none 1');
    await reader.getByRole('button', { name: 'Next page' }).click();
    await seesSpread(reader, '2 3');
    await reader.getByRole('button', { name: 'Next page' }).click();
    const form = reader.getByRole('dialog', { name: 'Read on' });
    await expect(form).toContainText('to read all 8 pages');
    await audit(reader);
    await reader.getByLabel('Email address').fill('mona@example.com');
    await reader.getByLabel('Send me news').check();
    await form.getByRole('button', { name: 'Read on' }).click();
    await seesSpread(reader, '4 5');
    await expect(form).toBeHidden();
    // Also after coming back, and with the search.
    await reader.goto(`${address}?page=8`);
    await seesSpread(reader, '8 none');
    await reader.getByRole('button', { name: 'Search' }).click();
    await reader.getByRole('searchbox').fill('page 7');
    await expect(reader.getByRole('button', { name: /^Page 7/ })).toBeVisible();
    await context.close();

    await page.reload();
    await expect(page.getByText('Answers: 1')).toBeVisible();
    await expect(page.getByRole('listitem')).toContainText('mona@example.com');
    await expect(page.getByRole('listitem')).toContainText('Consent: yes');
    await audit(page);
    page.once('dialog', (dialog) => void dialog.accept());
    await page.getByRole('button', { name: 'Delete: mona@example.com' }).click();
    await expect(page.getByText('Nobody has sent the form yet.')).toBeVisible();
  });
}

test('a browser that keeps no cookies goes on reading as well', async ({ page, browser, playwright }) => {
  const address = await publish(page, 'local', pdf, `No cookies ${Math.random()}`);
  await setUp(page, () => page.getByLabel('Before the first page').check());
  const context = await browser.newContext();
  const reader = await context.newPage();
  await context.route('**/*', async (route) => {
    // Each request on its own, so that nothing is kept between them.
    const alone = await playwright.request.newContext();
    const { cookie, ...sent } = await route.request().allHeaders();
    const answer = await alone.fetch(route.request(), { headers: sent, maxRedirects: 0 });
    const { 'set-cookie': kept, ...headers } = answer.headers();
    await route.fulfill({ response: answer, headers });
    await alone.dispose();
  });
  await reader.goto(`${address}?page=6`);
  await expect(reader.locator('.fbk-asked img')).toBeVisible();
  await reader.getByLabel('Email address').fill('mona@example.com');
  await reader.getByRole('button', { name: 'Read on' }).click();
  await seesSpread(reader, '6 7');
  expect(await context.cookies()).toEqual([]);
  await context.close();
});

test('the form of a server without programs, in Arabic, on a phone', async ({ page, browser }) => {
  const address = await publish(page, 'bare', pdf, 'العدد', true);
  await setUp(page, () => page.getByLabel('After some pages').check());
  await expect(page.getByText('This server has no Ghostscript')).toBeVisible();
  await signIn(page, 'bare', 'ar');
  await page.setViewportSize({ width: 320, height: 640 });
  await page.reload();
  await expect(page.getByRole('heading', { name: 'طرح أسئلة على القراء' })).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
  await audit(page);

  const context = await browser.newContext({ viewport: { width: 320, height: 640 } });
  await context.addCookies([{ name: 'language', value: 'ar', url: origins.bare }]);
  const reader = await context.newPage();
  await reader.goto(address);
  await reader.getByLabel('البريد الإلكتروني').fill('mona');
  await reader.getByRole('button', { name: 'متابعة القراءة' }).click();
  await expect(reader.getByLabel('البريد الإلكتروني')).toHaveAttribute('aria-invalid', 'true');
  expect(await reader.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
  await audit(reader);
  await reader.getByLabel('البريد الإلكتروني').fill('mona@example.com');
  await reader.getByRole('button', { name: 'متابعة القراءة' }).click();
  await expect(reader.locator('.fbk-paper canvas').first()).toBeVisible();
  await context.close();
});
