import { AxeBuilder } from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';
import type { FormOptions } from '../../src/index.ts';
import { openReader, seesPages, test } from '../support/book.ts';
import { makePdf } from '../support/pdf.ts';

const book = makePdf(Array.from({ length: 6 }, () => ({})));
const button = (page: Page, name: string) => page.getByRole('button', { name, exact: true });
const dialog = (page: Page) => page.getByRole('dialog', { name: 'Read on' });

type Sent = { sent: Record<string, unknown>[]; skipped: number };
const sent = (page: Page): Promise<Sent> => page.evaluate(() => (window as unknown as { told: Sent }).told);

/** A reader with a form whose first answer is refused by the server. */
async function openForm(page: Page, form: Partial<FormOptions>, more: Record<string, unknown> = {}): Promise<void> {
  await page.evaluate(async ({ form, more }) => {
    const { read } = await import('/dist/flipbook.js' as string) as typeof import('../../src/index.ts');
    const told: Sent = (window as unknown as { told: Sent }).told = { sent: [], skipped: 0 };
    window.reader = read(document.getElementById('book')!, {
      pdf: '/pdf/book.pdf', ...more,
      form: {
        when: 'page', page: 3, title: 'Read on', text: 'Tell us who you are.', button: 'Go on', required: true,
        fields: [
          { name: 'email', label: 'Email address', type: 'email', required: true, autocomplete: 'email' },
          { name: 'name', label: 'Name', type: 'text' },
          { name: 'consent', label: 'Send me news', type: 'checkbox' },
        ],
        privacy: { label: 'How your data is used', href: 'https://example.com/privacy' },
        send: async (values) => {
          told.sent.push(values);
          if (told.sent.length === 1) throw Object.assign(new Error('refused'), { fields: { email: ['This address is not known.'] } });
        },
        onSkip: () => { told.skipped++; },
        ...form,
      },
    });
    window.viewer = await window.reader.ready;
  }, { form, more });
}

test.beforeEach(async ({ page, site }) => {
  await openReader(page, site, book);
  await page.evaluate(() => window.reader.destroy());
});

test('reading goes on after the form', async ({ page }) => {
  await openForm(page, {});
  await button(page, 'Next page').click();
  await seesPages(page, [2, 3]);
  await expect(dialog(page)).toBeHidden();
  await button(page, 'Next page').click();
  await expect(dialog(page)).toBeVisible();
  // Closed without an answer: back to where it was free.
  await page.keyboard.press('Escape');
  await expect(dialog(page)).toBeHidden();
  await seesPages(page, [2, 3]);
  await button(page, 'Next page').click();

  const email = page.getByLabel('Email address');
  await expect(email).toBeFocused();
  await button(page, 'Go on').click();
  await expect(email).toHaveAccessibleDescription('This is needed.');
  await email.fill('mona');
  await button(page, 'Go on').click();
  await expect(email).toHaveAccessibleDescription(/such as name@example\.com/);
  await expect(email).toHaveAttribute('aria-invalid', 'true');
  expect((await sent(page)).sent).toEqual([]);
  await email.fill('mona@example.com');
  await expect(page.getByLabel('Send me news')).not.toBeChecked();
  await page.getByLabel('Send me news').check();
  await page.keyboard.press('Enter');
  await expect(email).toHaveAccessibleDescription('This address is not known.');
  await expect(email).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(dialog(page)).toBeHidden();
  expect((await sent(page)).sent.at(-1)).toEqual({ email: 'mona@example.com', name: '', consent: true });
  await button(page, 'Next page').click();
  await seesPages(page, [6]);
  await expect(dialog(page)).toBeHidden();
});

for (const view of ['book', 'single', 'scroll'] as const) {
  test(`a PDF that holds only the free pages asks at its end, ${view}`, async ({ page }) => {
    await openForm(page, { page: 6 }, { view, page: 6 });
    await seesPages(page, [6]);
    await expect(dialog(page)).toBeHidden();
    await expect(button(page, 'Go on')).toBeVisible();
    // In the scrolling view the end of the last page may still be below.
    if (view === 'scroll') await page.locator('.fbk-stand').press('ArrowRight');
    if (await dialog(page).isHidden()) await page.locator('.fbk-stand').press('ArrowRight');
    await expect(dialog(page)).toBeVisible();
    await button(page, 'Close').click();
    await page.evaluate(() => window.reader.viewer!.goTo(1));
    await expect(button(page, 'Go on')).toBeHidden();
    await page.evaluate(() => window.reader.viewer!.goTo(40));
    await expect(dialog(page)).toBeVisible();
    await button(page, 'Close').click();
    await expect(button(page, 'Next page')).toHaveAttribute('aria-disabled', 'false');
    await button(page, 'Next page').click();
    await expect(dialog(page)).toBeVisible();
  });
}

test('a page that is not there yet is asked for at once', async ({ page }) => {
  await openForm(page, { page: 6 }, { page: 20 });
  await expect(dialog(page)).toBeVisible();
});

test('a form that may be skipped, before the first page', async ({ page }) => {
  await openForm(page, { when: 'open', required: false });
  await expect(dialog(page)).toBeVisible();
  await button(page, 'Not now').click();
  await expect(dialog(page)).toBeHidden();
  expect(await sent(page)).toEqual({ sent: [], skipped: 1 });
  await button(page, 'Next page').click();
  await seesPages(page, [2, 3]);
});

test('one before the first page that is required cannot be closed', async ({ page }) => {
  await openForm(page, { when: 'open' });
  await expect(dialog(page)).toBeVisible();
  await expect(button(page, 'Close')).toBeHidden();
  await page.keyboard.press('Escape');
  await expect(dialog(page)).toBeVisible();
});

test('the download begins after the form', async ({ page }) => {
  await openForm(page, { when: 'download' }, { download: '/pdf/book.pdf' });
  await button(page, 'More').click();
  await page.getByRole('link', { name: 'Download' }).click();
  await page.getByLabel('Email address').fill('mona@example.com');
  await button(page, 'Go on').click();
  await expect(page.getByLabel('Email address')).toHaveAccessibleDescription('This address is not known.');
  const [file] = await Promise.all([page.waitForEvent('download'), button(page, 'Go on').click()]);
  expect(file.suggestedFilename()).toBe('book.pdf');
  await button(page, 'More').click();
  await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Download' }).click()]);
});

for (const [language, theme] of [['en', 'light'], ['ar', 'dark']] as const) {
  test(`the form in the place of the book, ${language}, ${theme}`, async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await page.evaluate(async ({ language, theme }) => {
      const { ask } = await import('/dist/flipbook.js' as string) as typeof import('../../src/index.ts');
      const picture = Object.assign(document.createElement('canvas'), { width: 300, height: 400 });
      picture.getContext('2d')!.fillRect(0, 0, 300, 400);
      (window as unknown as { away: () => void }).away = ask(document.getElementById('book')!, {
        language, theme, title: 'Magazine', cover: picture.toDataURL(),
        form: { when: 'open', required: true, title: 'Read on', text: 'Tell us who you are.', button: 'Go on', fields: [{ name: 'email', label: 'Email address', type: 'email', required: true }, { name: 'consent', label: 'Send me a very long letter about everything that happens', type: 'checkbox' }], send: async () => { throw new Error('no'); } },
      });
    }, { language, theme });
    await page.getByLabel('Email address').fill('mona@example.com');
    await button(page, 'Go on').click();
    await expect(page.getByRole('status')).toHaveText(language === 'en' ? 'This could not be sent. Please try again.' : 'تعذّر الإرسال. يُرجى المحاولة مرة أخرى.');
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
    const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(violations.map(({ id, nodes }) => [id, nodes.map(({ html }) => html)])).toEqual([]);
    await page.evaluate(() => (window as unknown as { away: () => void }).away());
    await expect(page.locator('#book > *')).toHaveCount(0);
  });
}
