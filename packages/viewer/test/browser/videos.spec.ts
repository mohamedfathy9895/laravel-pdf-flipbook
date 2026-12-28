import { AxeBuilder } from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';
import type { Video } from '../../src/index.ts';
import { openBook, openReader, seesPages, seesSpread, test } from '../support/book.ts';
import { makePdf } from '../support/pdf.ts';

const place = { x: 0.1, y: 0.25, width: 0.5, height: 0.2 };
const videos: Video[] = [
  { page: 2, ...place, title: 'The Nile', youtube: 'dQw4w9WgXcQ' },
  { page: 3, ...place, title: 'The desert', vimeo: '76979871/8272103f6e' },
  { page: 4, ...place, title: 'The sea', src: '/clips/sea.mp4' },
];
const pages = Array.from({ length: 7 }, () => ({}));
const play = (page: Page, name: string) => page.getByRole('button', { name: `Play the video: ${name}` });
const player = (page: Page) => page.getByRole('dialog');

/** Stands in for the other sites. Gives the addresses that were asked for. */
async function outside(page: Page): Promise<string[]> {
  const asked: string[] = [];
  await page.route(/youtube|vimeo|clips/, (route) => {
    asked.push(route.request().url());
    return route.fulfill({ contentType: 'text/html', body: '<!doctype html><title>Player</title><button>Pause</button>' });
  });
  return asked;
}

for (const direction of ['ltr', 'rtl'] as const) {
  test(`videos lie where they were placed, ${direction}, also zoomed and scrolled`, async ({ page, site }) => {
    const check = async (within: string): Promise<void> => {
      const paper = page.locator(`${within} .fbk-paper[data-page="2"]`).filter({ visible: true });
      const video = paper.getByRole('button', { name: 'Play the video: The Nile' });
      await expect(async () => {
        const [outer, inner] = [(await paper.boundingBox())!, (await video.boundingBox())!];
        const shares = [(inner.x - outer.x) / outer.width, (inner.y - outer.y) / outer.height, inner.width / outer.width, inner.height / outer.height];
        shares.forEach((share, i) => expect(share).toBeCloseTo([0.1, 0.25, 0.5, 0.2][i]!, 2));
      }).toPass({ timeout: 5000 });
    };
    await openBook(page, site, pages, { page: 2, direction, videos });
    await seesSpread(page, direction === 'ltr' ? '2 3' : '3 2');
    await check('.fbk-book');
    await page.evaluate(() => window.viewer.setZoom(2));
    await check('.fbk-zoom');
    await page.evaluate(() => window.viewer.setView('single'));
    await check('');
    await page.evaluate(() => window.viewer.setView('scroll'));
    await check('.fbk-scroll');
    await page.evaluate(() => window.viewer.setZoom(1.5));
    await check('.fbk-scroll');
  });
}

test('nothing is loaded before a video is played, and nothing plays after it is closed', async ({ page, site }) => {
  const asked = await outside(page);
  await openBook(page, site, pages, { page: 2, videos });
  await play(page, 'The Nile').waitFor();
  await page.waitForTimeout(300);
  expect(asked).toEqual([]);

  await play(page, 'The Nile').click();
  await expect(player(page).locator('iframe')).toHaveAttribute('title', 'The Nile');
  await expect.poll(() => asked).toEqual(['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0']);
  // What happens in the player does not turn the pages below it.
  const box = (await player(page).boundingBox())!;
  await page.mouse.click(box.x + 20, box.y + 20);
  await page.mouse.wheel(0, 200);
  await page.getByRole('button', { name: 'Close' }).focus();
  await page.keyboard.press('ArrowRight');
  await page.keyboard.press('Escape');
  await expect(player(page)).toHaveCount(0);
  await expect(play(page, 'The Nile')).toBeFocused();
  await page.waitForTimeout(500);
  await seesPages(page, [2, 3]);

  await play(page, 'The desert').press('Enter');
  await expect.poll(() => asked.at(-1)).toBe('https://player.vimeo.com/video/76979871?autoplay=1&dnt=1&h=8272103f6e');
  await page.getByRole('button', { name: 'Close' }).click();
  await expect(page.locator('iframe')).toHaveCount(0);

  await page.evaluate(() => window.viewer.goTo(4));
  await play(page, 'The sea').click();
  await expect(player(page).locator('video')).toHaveJSProperty('controls', true);
  await expect.poll(() => asked.at(-1)).toBe(`${site.origin}/clips/sea.mp4`);
  await page.evaluate(() => window.viewer.destroy());
  await expect(page.locator('dialog')).toHaveCount(0);
});

test('a video plays while the pages are zoomed', async ({ page, site }) => {
  await outside(page);
  await openBook(page, site, pages, { page: 2, videos });
  await play(page, 'The Nile').waitFor();
  await page.evaluate(() => window.viewer.setZoom(1.2));
  await page.locator('.fbk-zoom').getByRole('button', { name: 'The Nile' }).click();
  await page.frameLocator('iframe').getByRole('button', { name: 'Pause' }).click();
  await page.getByRole('button', { name: 'Close' }).click();
  expect(await page.evaluate(() => window.viewer.zoom)).toBeCloseTo(1.2);
});

test('codes and addresses that are not what they seem are not played', async ({ page, site }) => {
  await outside(page);
  await openBook(page, site, pages, { videos: [
    { page: 1, ...place, title: 'a', youtube: 'x"/../../evil' }, { page: 1, ...place, y: 0.5, title: 'b', vimeo: '1/../2' },
    { page: 1, ...place, y: 0.75, title: 'c', src: 'javascript:alert(1)' }] });
  for (const name of ['a', 'b', 'c']) await play(page, name).click();
  await expect(page.locator('dialog, iframe, video')).toHaveCount(0);
});

test('a video in Arabic, with axe and a strict content policy', async ({ page, site }) => {
  await outside(page);
  site.policy = "default-src 'none'; script-src 'self' 'wasm-unsafe-eval'; style-src 'self'; worker-src 'self'; font-src 'self' data:; img-src 'self' blob:; connect-src 'self'; media-src 'self'; frame-src https://www.youtube-nocookie.com https://player.vimeo.com";
  await page.setViewportSize({ width: 320, height: 600 });
  await openReader(page, site, makePdf(pages), { page: 2, direction: 'rtl', language: 'ar', videos });
  const button = page.getByRole('button', { name: 'تشغيل الفيديو: The Nile' });
  await button.waitFor();
  const audit = async (): Promise<void> => {
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).exclude('iframe').analyze();
    expect(violations.map(({ id, nodes }) => [id, nodes.map(({ html }) => html)])).toEqual([]);
  };
  await audit();
  await button.click();
  await expect(page.frameLocator('iframe').getByRole('button', { name: 'Pause' })).toBeVisible();
  await audit();
  expect(await player(page).evaluate((e) => e.getBoundingClientRect().right <= 320 && e.getBoundingClientRect().left >= 0)).toBe(true);
  await page.getByRole('button', { name: 'إغلاق' }).click();
  await expect(player(page)).toHaveCount(0);
});
