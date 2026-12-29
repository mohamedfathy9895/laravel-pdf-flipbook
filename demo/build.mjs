// Makes the sample magazines and a folder with the demo: see docker/build-demo.sh.
import { chromium } from '@playwright/test';
import { cpSync, mkdirSync, rmSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { dirname, join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { arabic, document, english } from './magazines.mjs';

const { resolve } = createRequire(import.meta.url);
const font = (name, file) => pathToFileURL(join(dirname(resolve(`@fontsource/${name}/package.json`)), file)).href;
rmSync('demo/site', { recursive: true, force: true });
mkdirSync('demo/site', { recursive: true });
writeFileSync('demo/fonts.css', [font('fraunces', '600.css'), font('source-serif-4', '400.css'), font('source-serif-4', '400-italic.css'), font('source-serif-4', '600.css'), font('amiri', '400.css'), font('amiri', '700.css'), font('cairo', '600.css')].map((href) => `@import "${href}";`).join('\n'));

const browser = await chromium.launch();
for (const magazine of [english, arabic]) {
  const html = join('demo', magazine.file.replace('.pdf', '.html'));
  writeFileSync(html, document(magazine));
  const page = await browser.newPage();
  await page.goto(pathToFileURL(html).href);
  await page.evaluate(() => globalThis.document.fonts.ready);
  await page.pdf({ path: join('demo/site', magazine.file), preferCSSPageSize: true, printBackground: true, tagged: true });
}
await browser.close();

writeFileSync('demo/site/magazines.json', JSON.stringify([english, arabic].map(({ pages, ...about }) => about)));
for (const file of ['index.html', 'demo.css', 'demo.js']) cpSync(join('demo', file), join('demo/site', file));
cpSync('dist', 'demo/site/flipbook', { recursive: true, filter: (path) => !path.includes('types') });
