import type { Browser, Page } from '@playwright/test';
import { makePdf } from '../support/pdf.ts';
import { audit, expect, publish, seesSpread, signIn, test } from './site.ts';

const pdf = makePdf(Array.from({ length: 8 }, (_, i) => ({ text: `Words of page ${i + 1}` })));

type Report = { visit: string; pages: Record<string, number>; seconds: number; last: number; actions: [string, string][] };

/** Somebody with a browser that does not say it is driven by a program. */
async function person(browser: Browser, robot = false): Promise<{ page: Page; reports: Report[]; leave: () => Promise<void> }> {
  const userAgent = 'Mozilla/5.0 (Windows NT 10.0; rv:140.0) Gecko/20100101 Firefox/140.0';
  // Chromium forgets the name of a context when a page goes away, so there the whole browser gets it.
  const own = !robot && browser.browserType().name() === 'chromium' ? await browser.browserType().launch({ args: [`--user-agent=${userAgent}`] }) : null;
  const context = await (own ?? browser).newContext(robot || own ? {} : { userAgent });
  const page = await context.newPage();
  if (!robot) await page.addInitScript(() => Object.defineProperty(navigator, 'webdriver', { get: () => false }));
  const reports: Report[] = [];
  page.on('request', (request) => { if (request.url().endsWith('/visits')) reports.push(request.postDataJSON() as Report); });
  return { page, reports, leave: async () => { await context.close(); await own?.close(); } };
}

const see = (page: Page, seen: 'visible' | 'hidden'): Promise<void> => page.evaluate((seen) => {
  Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => seen });
  document.dispatchEvent(new Event('visibilitychange'));
}, seen);

test('what a reader does is seen by the publisher', async ({ page, browser }) => {
  const address = await publish(page, 'local', pdf, `Read ${Math.random()}`);
  const reader = await person(browser);
  await reader.page.goto(address);
  await seesSpread(reader.page, 'none 1');
  await expect.poll(() => reader.reports.length).toBe(1);
  await reader.page.getByRole('button', { name: 'Next page' }).click();
  await seesSpread(reader.page, '2 3');
  await reader.page.getByRole('button', { name: 'Search' }).click();
  await reader.page.getByRole('searchbox').fill('page 5');
  await reader.page.getByRole('button', { name: /^Page 5/ }).click();
  await expect(reader.page.getByRole('textbox', { name: 'Page' })).toHaveValue('4-5');
  await reader.page.waitForTimeout(2500);
  // Whoever looks at something else is not reading.
  await see(reader.page, 'hidden');
  await expect.poll(() => reader.reports.length).toBeGreaterThan(1);
  const { seconds } = reader.reports.at(-1)!;
  const known = reader.reports.length;
  await reader.page.waitForTimeout(3000);
  expect(reader.reports).toHaveLength(known);
  await see(reader.page, 'visible');
  await reader.page.waitForTimeout(1500);
  // The last report is sent while the page goes away, which Playwright does not see in every browser.
  await reader.page.goto('about:blank');
  const last = reader.reports.find((report) => report.seconds === seconds)!;
  expect(last.last).toBe(5);
  expect(last.actions).toEqual([['search', 'page 5']]);
  expect(new Set(reader.reports.map(({ visit }) => visit)).size).toBe(1);
  // Closing the whole browser would stop that report.
  await reader.page.waitForTimeout(1500);
  await reader.leave();

  // A program, and the publisher.
  const robot = await person(browser, true);
  await Promise.all([robot.page.waitForResponse((response) => response.url().endsWith('/visits')), robot.page.goto(address)]);
  await robot.leave();
  await page.goto(address);
  await seesSpread(page, 'none 1');
  await page.goBack();

  await page.getByRole('link', { name: 'Settings' }).click();
  await expect(page.getByLabel('Title')).toBeEnabled();
  await page.getByRole('link', { name: 'Statistics' }).click();
  const tile = (name: string) => page.locator('.tiles div', { has: page.getByText(name, { exact: true }) }).getByRole('definition');
  await expect(tile('Visits')).toHaveText('1');
  await expect(tile('Readers')).toHaveText('1');
  const [minutes, rest] = (await tile('Average time').innerText()).split(':').map(Number);
  expect(minutes! * 60 + rest! - seconds).toBeGreaterThan(0);
  expect(minutes! * 60 + rest! - seconds).toBeLessThan(3);
  await expect(page.getByRole('rowheader', { name: 'page 5', exact: true })).toBeVisible();
  await expect(page.getByText('left out: 1.')).toBeVisible();
  await page.locator('.bars li').last().hover();
  await expect(page.locator('.tip')).toHaveText('Page 8: visits 0');
  await page.locator('.heat a').nth(4).focus();
  await expect(page.locator('.tip')).toContainText('Page 5: seen 1 times');
  await page.getByText('Show the numbers').first().click();
  await audit(page);
  const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Save as CSV' }).click()]);
  expect(file.suggestedFilename()).toMatch(/^read-.*-statistics\.csv$/);
});

test('statistics in Arabic, in the dark and on a phone', async ({ page, browser }) => {
  const address = await publish(page, 'local', pdf, 'العدد', true);
  const reader = await person(browser);
  await reader.page.goto(address);
  await Promise.all([reader.page.waitForResponse((response) => response.url().endsWith('/visits')), seesSpread(reader.page, '1 none')]);
  await reader.leave();
  await page.getByRole('link', { name: 'Settings' }).click();
  await expect(page.getByLabel('Title')).toBeEnabled();
  await signIn(page, 'local', 'ar');
  await page.emulateMedia({ colorScheme: 'dark' });
  await page.setViewportSize({ width: 320, height: 640 });
  await page.reload();
  await expect(page.getByLabel('العنوان', { exact: true })).toBeEnabled();
  await page.getByRole('link', { name: 'الإحصاءات' }).click();
  await expect(page.getByRole('heading', { name: 'الزيارات حسب اليوم' })).toBeVisible();
  for (const summary of await page.getByText('عرض الأرقام').all()) await summary.click();
  // Today is the last day, on the left in Arabic.
  const bars = page.locator('.bars').first();
  const today = (await bars.locator('li').last().boundingBox())!;
  expect(today.x).toBeLessThan((await bars.locator('li').first().boundingBox())!.x);
  expect((await bars.locator('li span').last().boundingBox())!.height).toBeGreaterThan(100);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
  await audit(page);
});

test('a browser that blocks the statistics can still read', async ({ page }) => {
  const address = await publish(page, 'local', makePdf([{}, {}, {}]), `Blocked ${Math.random()}`);
  await page.route('**/visit.js*', (route) => route.abort());
  await page.goto(address);
  await seesSpread(page, 'none 1');
});
