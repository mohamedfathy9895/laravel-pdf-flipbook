import { readFile, writeFile } from 'node:fs/promises';
import { AxeBuilder } from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';
import { makePdf } from '../support/pdf.ts';
import { cron, origins, publish, seesSpread, signIn, test, type Kind } from './site.ts';

const texts = (count: number) => Array.from({ length: count }, (_, i) => ({ text: `Words of page ${i + 1}` }));
const audit = async (page: Page): Promise<void> => {
  const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
  expect(violations.map(({ id, nodes }) => [id, nodes.map(({ html }) => html)])).toEqual([]);
};
const version = (page: Page): string => new URL(page.url()).searchParams.get('version')!;

for (const kind of ['local', 's3'] as Kind[]) {
  test(`${kind}: a PDF is uploaded, processed, read and saved`, async ({ page }) => {
    // More than this PHP accepts at once.
    const pdf = makePdf(texts(12), 400_000);
    const address = await publish(page, kind, pdf, 'Spring / 1', kind === 's3');
    const ranges: string[] = [];
    page.on('request', (request) => { if (request.headers()['range']) ranges.push(new URL(request.url()).origin); });
    await page.goto(address);
    await expect(page).toHaveTitle('Spring / 1');
    await expect(page.getByRole('link', { name: 'Test site' })).toBeVisible();
    const next = page.getByRole('button', { name: 'Next page' });
    await expect(next).toBeVisible();
    await next.click();
    await seesSpread(page, kind === 's3' ? '3 2' : '2 3');
    await expect(page.locator('section.fbk-unseen')).toContainText('Words of page 3');
    expect(new Set(ranges)).toEqual(new Set([kind === 's3' ? 'http://s3-site:7070' : origins.local]));

    // The open page is in the address, so a reload stays there.
    await expect(page).toHaveURL(/\?page=2$/);
    await page.reload();
    await seesSpread(page, kind === 's3' ? '3 2' : '2 3');

    await page.getByRole('button', { name: 'More' }).click();
    const [saved] = await Promise.all([page.waitForEvent('download'), page.getByText('Download', { exact: true }).click()]);
    expect(saved.suggestedFilename()).toBe('Spring - 1.pdf');
    expect((await readFile(await saved.path())).equals(pdf)).toBe(true);
    await expect(page).toHaveURL(/\?page=2$/);
  });
}

test('s3: reading goes on after the link has run out', async ({ page }) => {
  const address = await publish(page, 's3', makePdf(texts(20), 300_000), 'Long');
  let links = 0;
  page.on('response', (response) => { if (response.url().endsWith('/source')) links++; });
  await page.goto(address);
  await expect(page.getByRole('button', { name: 'Next page' })).toBeVisible();
  // These links work for three seconds.
  await page.waitForTimeout(4_500);
  const before = links;
  const field = page.getByRole('textbox', { name: 'Go to page' });
  await field.fill('14');
  await field.press('Enter');
  await seesSpread(page, '14 15');
  expect(links).toBeGreaterThan(before);
});

test('bare: the browser makes what the server cannot', async ({ page }) => {
  const address = await publish(page, 'bare', makePdf(texts(5), 100_000), 'Bare');
  const about = `${origins.bare}/flipbook/versions/${version(page)}`;
  expect((await (await page.request.get(`${about}/status`)).json()).wanted).toEqual([]);
  const source = await (await page.request.get(`${about}/source`)).json();
  expect(source.pages).toEqual(Array(5).fill([600, 800]));
  expect(await (await page.request.get(`${about}/pages/4/text`)).json()).toEqual({ text: 'Words of page 4' });
  // Page 1 in its colour, on the cover and on the image for shared links.
  for (const [name, size] of [['cover.jpg', [1500, 2000]], ['share.jpg', [1200, 630]]] as const) {
    expect(await page.evaluate(async (address) => {
      const bitmap = await createImageBitmap(await (await fetch(address)).blob());
      const context = Object.assign(document.createElement('canvas'), { width: bitmap.width, height: bitmap.height }).getContext('2d')!;
      context.drawImage(bitmap, 0, 0);
      // The colour of page 1, in the middle.
      const seen = context.getImageData(bitmap.width / 2, bitmap.height / 2, 1, 1).data;
      return [[bitmap.width, bitmap.height], [90, 30, 30].every((c, i) => Math.abs(c - seen[i]!) < 14)];
    }, `${about}/files/${name}`)).toEqual([size, true]);
  }
  await page.goto(address);
  await expect(page.locator('.fbk-reader')).toHaveAttribute('data-theme', 'dark');
  await page.getByRole('button', { name: 'Next page' }).click();
  await seesSpread(page, '2 3');
});

test('bare: work that was cut off goes on when the page is opened again', async ({ page }) => {
  await signIn(page, 'bare');
  await page.goto(`${origins.bare}/flipbook`);
  await page.getByLabel('PDF file').setInputFiles({ name: 'cut.pdf', mimeType: 'application/pdf', buffer: makePdf(texts(6)) });
  let cut = true;
  await page.route(/\/pages\/4$/, (route) => (cut ? undefined : route.continue()));
  await page.getByRole('button', { name: 'Upload and publish' }).click();
  await expect(page.getByRole('status')).toContainText(/processed|online|21 pages/);
  await expect(async () => { await cron(page, 'bare'); await expect(page.getByRole('status')).toContainText('text and cover', { timeout: 4_000 }); }).toPass();
  await expect.poll(() => page.getByRole('progressbar').evaluate((bar: HTMLProgressElement) => bar.value)).toBe(0.5);
  await audit(page);
  cut = false;
  page.on('dialog', (dialog) => void dialog.accept());
  await page.reload();
  await expect(page.getByRole('status')).toHaveText('The PDF is online.');
  const about = `${origins.bare}/flipbook/versions/${version(page)}`;
  expect(await (await page.request.get(`${about}/pages/6/text`)).json()).toEqual({ text: 'Words of page 6' });
});

test('bare: too many pages are refused once they are counted', async ({ page }) => {
  await signIn(page, 'bare');
  await page.goto(`${origins.bare}/flipbook`);
  await page.getByLabel('PDF file').setInputFiles({ name: 'long.pdf', mimeType: 'application/pdf', buffer: makePdf(texts(21)) });
  await page.getByRole('button', { name: 'Upload and publish' }).click();
  await expect(page.getByRole('status')).toContainText(/processed|online|21 pages/);
  await expect(async () => { await cron(page, 'bare'); await expect(page.getByRole('status')).toHaveText('The PDF has 21 pages. The limit on this site is 20.', { timeout: 4_000 }); }).toPass();
  await expect(page.getByRole('link', { name: 'Read it' })).toHaveCount(0);
});

/** Opens the form, sends the file and lists the parts that arrive. Part 1 does not, until mended. */
async function sendParts(page: Page, file: string): Promise<{ arrived: () => string[]; mend: () => void }> {
  await writeFile(file, makePdf(texts(8), 700_000));
  await signIn(page, 'local');
  const parts = new Set<string>();
  let broken = true;
  page.on('response', (response) => { const part = /\/parts\/(\d+)$/.exec(response.url()); if (part && response.ok()) parts.add(part[1]!); });
  await page.route(/\/parts\/1$/, (route) => (broken ? route.abort('connectionfailed') : route.continue()));
  await page.goto(`${origins.local}/flipbook`);
  await page.getByLabel('PDF file').setInputFiles(file);
  await page.getByRole('button', { name: 'Upload and publish' }).click();
  await expect.poll(() => [...parts]).toEqual(['0']);
  return { arrived: () => { const all = [...parts]; parts.clear(); return all; }, mend: () => { broken = false; } };
}

test('a lost connection is waited out', async ({ page }, info) => {
  const { arrived, mend } = await sendParts(page, info.outputPath('parts.pdf'));
  await expect(page.getByRole('button', { name: 'Upload and publish' })).toBeDisabled();
  await page.waitForTimeout(1_000);
  mend();
  await expect(page.getByRole('status')).toContainText(/processed|online/);
  expect(arrived()).toEqual(['0', '1', '2']);
  expect(new URL(page.url()).search).toMatch(/^\?version=\d+$/);
});

test('after a reload the same file goes on where it stopped', async ({ page }, info) => {
  const file = info.outputPath('reload.pdf');
  const { arrived, mend } = await sendParts(page, file);
  expect(arrived()).toEqual(['0']);
  page.on('dialog', (dialog) => void dialog.accept());
  await page.reload();
  // Only now, or the page from before could still send the part.
  mend();
  await page.getByLabel('PDF file').setInputFiles(file);
  await page.getByRole('button', { name: 'Upload and publish' }).click();
  await expect(page.getByRole('status')).toContainText(/processed|online/);
  expect(arrived()).toEqual(['1', '2']);
});

test('refusals are explained, and the form can be used again', async ({ page }) => {
  await signIn(page, 'local');
  await page.goto(`${origins.local}/flipbook`);
  const file = page.getByLabel('PDF file');
  await file.setInputFiles({ name: 'photo.pdf', mimeType: 'application/pdf', buffer: Buffer.from('not a PDF') });
  await page.getByRole('button', { name: 'Upload and publish' }).click();
  await expect(page.getByRole('status')).toHaveText('This file is not a PDF.');
  await expect(file).toBeEnabled();
  await page.context().clearCookies({ name: 'user' });
  await page.getByRole('button', { name: 'Upload and publish' }).click();
  await expect(page.getByRole('status')).toContainText('no longer signed in');
});

test('a step that failed can be tried again or left out', async ({ page }) => {
  await signIn(page, 'local');
  const asked: string[] = [];
  let failed = true;
  const answer = { id: 7, step: 'cover', progress: 70, can_skip: true, publication: { url: `${origins.local}/read/x` } };
  await page.route(/versions\/7\//, async (route) => {
    const action = route.request().url().split('/').pop()!;
    if (action !== 'status') { asked.push(action); failed = action === 'retry'; }
    await route.fulfill({ json: failed ? { ...answer, status: 'failed', error: 'The cover image could not be made.', wanted: [] } : { ...answer, status: 'ready', error: null, wanted: [] } });
  });
  await page.goto(`${origins.local}/flipbook?version=7`);
  await expect(page.getByRole('status')).toHaveText('The cover image could not be made.');
  await expect(page.getByLabel('PDF file')).toBeHidden();
  await page.getByRole('button', { name: 'Try again' }).click();
  await expect.poll(() => asked).toEqual(['retry']);
  await page.getByRole('button', { name: 'Continue without this step' }).click();
  await expect(page.getByRole('status')).toHaveText('The PDF is online.');
  await page.getByRole('link', { name: 'Publish another PDF' }).click();
  await expect(page.getByLabel('PDF file')).toBeEnabled();
});

test('an Arabic site, a phone, and what automatic checks find', async ({ page }) => {
  const address = await publish(page, 'local', makePdf(texts(4)), 'العدد الأول', true);
  await audit(page);
  await page.goto(address);
  await expect(page.getByRole('button', { name: 'Next page' })).toBeVisible();
  await audit(page);
  expect(decodeURI(page.url())).toContain('/read/العدد-الأول');

  await signIn(page, 'local', 'ar');
  await page.setViewportSize({ width: 320, height: 640 });
  await page.reload();
  await expect(page.getByRole('button', { name: 'الصفحة التالية' })).toBeVisible();
  await audit(page);
  await page.goto(`${origins.local}/flipbook`);
  await expect(page.getByRole('heading')).toHaveText('نشر ملف PDF');
  await expect(page.getByLabel('من اليمين إلى اليسار')).toBeChecked();
  await expect(page.getByLabel('ملف PDF')).toBeEnabled();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
  await audit(page);
});

test('people without the right get no form', async ({ page }) => {
  expect((await page.request.get(`${origins.local}/flipbook`, { headers: { Accept: 'application/json' } })).status()).toBe(401);
});

for (const kind of ['local', 's3'] as Kind[]) {
  test(`${kind}: a publication with a password, then as a draft`, async ({ page }) => {
    const address = await publish(page, kind, makePdf(texts(6)), 'Members');
    const change = (settings: object): Promise<{ state: string; has_password: boolean }> => page.evaluate(async ([id, settings]) => {
      const { send } = await import(new URL('/vendor/flipbook/uploader.js', location.href).href);
      const { publication } = await send({ url: '/flipbook' }, 'GET', `versions/${id}/status`);
      return send({ url: '/flipbook' }, 'PATCH', `publications/${publication.id}`, settings);
    }, [version(page), settings] as const);
    expect(await change({ password: 'open sesame' })).toMatchObject({ state: 'published', has_password: true });

    const reader = await page.context().browser()!.newContext();
    try {
      const other = await reader.newPage();
      await other.goto(`${address}?page=3`);
      await expect(other.getByRole('heading')).toHaveText('Members');
      const field = other.getByLabel('Password');
      await expect(field).toBeFocused();
      await audit(other);
      await field.fill('wrong password');
      await field.press('Enter');
      await expect(other.getByRole('alert')).toContainText('not right');
      await audit(other);
      await field.fill('open sesame');
      await other.getByRole('button', { name: 'Open' }).click();
      await expect(other).toHaveURL(/page=[23]$/);
      await seesSpread(other, '2 3');

      expect(await change({ state: 'draft' })).toMatchObject({ state: 'draft' });
      expect((await other.goto(address))!.status()).toBe(404);
    } finally {
      await reader.close();
    }
    await page.goto(address);
    await seesSpread(page, 'none 1');
  });
}
