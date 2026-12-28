import type { Page } from '@playwright/test';
import { makePdf } from '../support/pdf.ts';
import { audit, expect, publish, seesSpread, signIn, test, type Kind } from './site.ts';

const pdf = makePdf(Array.from({ length: 5 }, (_, i) => ({ text: `Words of page ${i + 1}` })));
const status = (page: Page) => page.getByRole('status');
const field = (page: Page, name: string) => page.getByLabel(name, { exact: true });

async function videos(page: Page): Promise<void> {
  await page.getByRole('link', { name: 'Settings' }).click();
  await expect(page.getByLabel('Title')).toBeEnabled();
  await page.getByRole('link', { name: 'Videos', exact: true }).click();
  await expect(page.locator('#paper canvas')).toBeVisible();
}

/** A second of film, recorded by the browser itself, where it can. */
const film = async (page: Page): Promise<Buffer | null> => {
  const made = await page.evaluate(async () => {
    if (typeof MediaRecorder === 'undefined' || !MediaRecorder.isTypeSupported('video/webm;codecs=vp8')) return null;
    const canvas = Object.assign(document.createElement('canvas'), { width: 160, height: 90 });
    const context = canvas.getContext('2d')!;
    const recorder = new MediaRecorder(canvas.captureStream(20), { mimeType: 'video/webm;codecs=vp8' });
    const parts: Blob[] = [];
    recorder.ondataavailable = ({ data }) => parts.push(data);
    const done = new Promise((resolve) => { recorder.onstop = resolve; });
    recorder.start();
    for (let i = 0; i < 20; i++) {
      context.fillStyle = `hsl(${i * 18} 80% 50%)`;
      context.fillRect(0, 0, 160, 90);
      await new Promise((resolve) => setTimeout(resolve, 50));
    }
    recorder.stop();
    await done;
    return [...new Uint8Array(await new Blob(parts).arrayBuffer())];
  });
  return made && Buffer.from(made);
};

test('a video is placed with the mouse, and lies there for readers, right to left', async ({ page }) => {
  const asked: string[] = [];
  await page.route(/youtube/, (route) => {
    asked.push(route.request().url());
    return route.fulfill({ contentType: 'text/html', body: '<!doctype html><title>Player</title><p>Playing</p>' });
  });
  const address = await publish(page, 'local', pdf, `Videos ${Math.random()}`, true);
  await videos(page);
  await expect(page.getByText('There are no videos yet.')).toBeVisible();
  await audit(page);
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(status(page)).toHaveText('Not saved. Please check the marked fields.');
  await expect(field(page, 'Its address')).toHaveAccessibleDescription(/address of a video on YouTube or Vimeo/);

  await field(page, 'Title').fill('The Nile');
  await field(page, 'Its address').fill('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
  await field(page, 'Page').fill('2');
  await field(page, 'Page').press('Tab');
  await expect(page.locator('#paper')).toHaveAttribute('data-page', '2');
  await page.locator('#paper').scrollIntoViewIfNeeded();
  const box = (await page.locator('#paper canvas').boundingBox())!;
  const at = (x: number, y: number) => [box.x + box.width * x, box.y + box.height * y] as const;
  await page.mouse.move(...at(0.8, 0.5));
  await page.mouse.down();
  await page.mouse.move(...at(0.5, 0.4), { steps: 3 });
  await page.mouse.move(...at(0.2, 0.3), { steps: 3 });
  await page.mouse.up();
  for (const [name, value] of [['From the left', 20], ['From the top', 30], ['Width', 60], ['Height', 20]] as const) {
    expect(Math.abs(Number(await field(page, name).inputValue()) - value), name).toBeLessThan(0.6);
  }
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(status(page)).toHaveText('Saved.');
  await expect(page.getByRole('listitem')).toContainText('YouTube');
  await audit(page);

  await page.goto(`${address}?page=2`);
  await seesSpread(page, '3 2');
  const paper = (await page.locator('.fbk-paper[data-page="2"]').first().boundingBox())!;
  const button = page.getByRole('button', { name: 'Play the video: The Nile' });
  const place = (await button.boundingBox())!;
  expect((place.x - paper.x) / paper.width).toBeCloseTo(0.2, 1);
  expect((place.y - paper.y) / paper.height).toBeCloseTo(0.3, 1);
  expect(asked).toEqual([]);
  await button.click();
  await expect(page.frameLocator('iframe').getByText('Playing')).toBeVisible();
  expect(asked).toHaveLength(1);
});

for (const kind of ['local', 's3'] as Kind[]) {
  test(`${kind}: a video file is uploaded, changed and played`, async ({ page }) => {
    const address = await publish(page, kind, pdf, `Videos ${Math.random()}`);
    await videos(page);
    const recorded = await film(page);
    await field(page, 'Title').fill('Colours');
    await page.getByLabel('a file of mine').check();
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(field(page, 'Video file')).toHaveAccessibleDescription(/Please choose a video/);
    await field(page, 'Video file').setInputFiles({ name: 'a.mp4', mimeType: 'video/mp4', buffer: Buffer.from('This is no video.') });
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(field(page, 'Video file')).toHaveAccessibleDescription(/not a video that browsers can play/);
    await expect(page.getByRole('listitem')).toContainText('The file is still missing');
    await field(page, 'Video file').setInputFiles({ name: 'a.webm', mimeType: 'video/webm', buffer: recorded ?? Buffer.from('1a45dfa3ffff', 'hex') });
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(status(page)).toHaveText('Saved.');
    await expect(page.getByRole('listitem')).toHaveCount(1);
    await expect(page.getByRole('listitem')).toContainText('File');

    await page.goto(address);
    await page.getByRole('button', { name: 'Play the video: Colours' }).click();
    const video = page.locator('.fbk-player video');
    if (recorded) await expect.poll(() => video.evaluate((e: HTMLVideoElement) => e.currentTime)).toBeGreaterThan(0.2);
    else await expect(video).toHaveAttribute('src', /\/flipbook\/videos\/\d+\/file$/);
    await page.getByRole('button', { name: 'Close' }).click();

    await page.goBack();
    await expect(page.locator('#paper canvas')).toBeVisible();
    page.once('dialog', (dialog) => void dialog.accept());
    await page.getByRole('button', { name: 'Delete: Colours' }).click();
    await expect(status(page)).toHaveText('The video was deleted.');
    await page.goto(address);
    await expect(page.getByRole('button', { name: 'Next page' })).toBeVisible();
    await expect(page.getByRole('button', { name: /Colours/ })).toHaveCount(0);
  });
}

test('videos in Arabic on a phone', async ({ page }) => {
  await publish(page, 'local', pdf, 'العدد', true);
  await videos(page);
  await signIn(page, 'local', 'ar');
  await page.setViewportSize({ width: 320, height: 640 });
  await page.reload();
  await expect(page.locator('#paper canvas')).toBeVisible();
  await page.getByLabel('العنوان', { exact: true }).fill('النيل');
  await page.getByLabel('رابط الفيديو').fill('vimeo.com/76979871');
  await page.getByLabel('من اليسار').fill('0');
  await page.getByRole('button', { name: 'حفظ' }).click();
  await expect(status(page)).toHaveText('تم الحفظ.');
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
  await audit(page);
});
