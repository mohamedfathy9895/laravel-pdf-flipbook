// Takes the pictures of the README from demo/site, frame by frame, so that a
// turning page is as smooth as it is in a browser. docker/build-demo.sh makes
// a GIF of them.
import { chromium } from '@playwright/test';
import { createReadStream, existsSync, mkdirSync } from 'node:fs';
import { createServer } from 'node:http';
import { extname, join, normalize } from 'node:path';

const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.json': 'application/json', '.pdf': 'application/pdf', '.wasm': 'application/wasm' };
const server = createServer((request, response) => {
  const path = normalize(new URL(request.url, 'http://localhost').pathname);
  const file = join('demo/site', path.endsWith('/') ? 'index.html' : path);
  if (!existsSync(file)) return response.writeHead(404).end();
  response.setHeader('Content-Type', types[extname(file)] ?? 'application/octet-stream');
  createReadStream(file).pipe(response);
}).listen(8080);

const out = 'demo/recorded';
mkdirSync(join(out, 'frames'), { recursive: true });
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1000, height: 640 } });
let count = 0;
/** @param times how often it is shown, at 12.5 pictures a second */
const shoot = async (times = 1) => {
  const picture = await page.screenshot();
  const { writeFileSync } = await import('node:fs');
  for (let i = 0; i < times; i++) writeFileSync(join(out, 'frames', `${String(count++).padStart(4, '0')}.png`), picture);
};
/** What the action sets in motion, picture by picture. */
const film = async (action, milliseconds) => {
  await page.clock.pauseAt(new Date(Date.now() + 1000 * 3600 * ++hours));
  await action();
  for (let at = 0; at < milliseconds; at += 80) {
    await page.clock.runFor(80);
    await shoot();
  }
  await page.clock.resume();
  await page.waitForTimeout(700);
};
let hours = 0;
const open = async (magazine) => {
  await page.goto(`http://localhost:8080/?magazine=${magazine}`);
  await page.locator('.fbk-paper canvas').first().waitFor();
  await page.waitForTimeout(1500);
};
const on = () => page.locator('.fbk-stand').press('ArrowRight');
const back = () => page.locator('.fbk-stand').press('ArrowLeft');

await page.clock.install();
await open('riverbank');
await shoot(12);
await film(on, 1100);
await shoot(12);
await film(on, 1100);
await shoot(10);
await page.getByRole('button', { name: 'Search' }).first().click();
for (const letter of 'heron') {
  await page.keyboard.type(letter);
  await shoot(2);
}
await page.getByRole('button', { name: /^Page 9/ }).waitFor();
await shoot(8);
await page.getByRole('button', { name: /^Page 9/ }).click();
await page.waitForTimeout(1500);
await shoot(22);
await open('difaf');
await shoot(8);
// This one turns the other way.
await film(back, 1100);
await shoot(8);
await film(back, 1100);
await shoot(18);
await browser.close();
server.close();
console.log(`${count} pictures`);
