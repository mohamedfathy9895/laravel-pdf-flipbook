import { AxeBuilder } from '@axe-core/playwright';
import { expect, test as base, type Page } from '@playwright/test';
import { spread } from '../support/book.ts';

export { expect };
export type Kind = 'local' | 's3' | 'bare';
export const origins: Record<Kind, string> = { local: 'http://php:8123', s3: 'http://php:8124', bare: 'http://php:8125' };

export const test = base.extend<{ noErrors: void }>({
  // Every test fails when the page has an error that nobody caught, or when
  // something is refused by the content policy.
  noErrors: [async ({ page, browserName }, use) => {
    const errors: string[] = [];
    const refused: string[] = [];
    page.on('pageerror', (error) => errors.push(String(error)));
    // Firefox and WebKit call it an error when a page is left while it still loads a script.
    // A script that is missing has an answer, and stays an error.
    const left = new Set<string>();
    const answered = new Set<string>();
    page.on('requestfailed', (request) => {
      if (request.resourceType() === 'script' && /NS_BINDING_ABORTED|cancelled/.test(request.failure()?.errorText ?? '')) left.add(request.url());
    });
    page.on('response', (response) => { if (response.status() >= 400) answered.add(response.url()); });
    const wasLeft = (error: string): boolean => [...left].some((url) => !answered.has(url)
      && (error.endsWith(`error loading dynamically imported module: ${url}`) || error.endsWith('Importing a module script failed.')));
    page.on('console', (message) => { if (/content.security.policy/i.test(message.text())) refused.push(message.text()); });
    // In WebKit, Playwright adds one style to the page for every screenshot.
    let own = 0;
    const screenshot = page.screenshot.bind(page);
    page.screenshot = (options) => { if (browserName === 'webkit') own++; return screenshot(options); };
    await use();
    expect(errors.filter((error) => !wasLeft(error))).toEqual([]);
    expect(refused.length, refused[0]).toBeLessThanOrEqual(own);
  }, { auto: true }],
});

/** Signed in as somebody of this test's own, so that tests can run side by side. */
export async function signIn(page: Page, kind: Kind, language = 'en'): Promise<void> {
  const user = `user-${Math.random().toString(36).slice(2)}`;
  await page.context().addCookies(Object.entries({ user, language }).map(([name, value]) => ({ name, value, url: origins[kind] })));
}

/** What cron does. Runs of other tests may be busy with ours. */
export async function cron(page: Page, kind: Kind): Promise<void> {
  expect((await page.request.post(`${origins[kind]}/run/flipbook:process`)).ok()).toBe(true);
}

export const seesSpread = (page: Page, wanted: string): Promise<void> => expect.poll(() => spread(page), { timeout: 20_000 }).toBe(wanted);

/** What automatic checks find. */
export const audit = async (page: Page): Promise<void> => {
  const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
  expect(violations.map(({ id, nodes }) => [id, nodes.map(({ html }) => html)])).toEqual([]);
};

/** Uploads through the form. Returns the address of the reading page. */
export async function publish(page: Page, kind: Kind, pdf: Buffer, title: string, rtl = false, draft = false): Promise<string> {
  await signIn(page, kind);
  await page.goto(`${origins[kind]}/flipbook/new`);
  await page.getByLabel('PDF file').setInputFiles({ name: 'my file.pdf', mimeType: 'application/pdf', buffer: pdf });
  await page.getByLabel('Title').fill(title);
  if (rtl) await page.getByLabel('from right to left').check();
  if (draft) await page.getByLabel('keep it as a draft').check();
  await page.getByRole('button', { name: 'Upload' }).click();
  await expect(page.getByRole('status')).toContainText(/processed|opened|online/);
  const read = page.getByRole('link', { name: 'Read it' });
  await expect(async () => {
    await cron(page, kind);
    await expect(read).toBeVisible({ timeout: 4_000 });
  }).toPass({ timeout: 30_000 });
  await expect(page.getByRole('status')).toHaveText(draft ? 'The PDF is ready. It is a draft that only publishers can see.' : 'The PDF is online.');
  return (await read.getAttribute('href'))!;
}
