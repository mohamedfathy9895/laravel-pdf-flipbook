import assert from 'node:assert/strict';
import { after, before, beforeEach, test } from 'node:test';
import { randomBytes } from 'node:crypto';
import { FlipbookError, Source, fromServer } from '../src/source.ts';
import { Site } from './support/site.ts';

const file = randomBytes(100_000);
let site: Site;
before(async () => { site = await Site.open(); });
after(() => site.close());
beforeEach(() => { site.reset(); site.pdfs.set('a.pdf', file); });

const own = (): string => `${site.origin}/pdf/a.pdf`;
const linked = () => fromServer(`${site.origin}/source/a.pdf`);
const same = (got: Uint8Array, begin: number, end: number): void => assert.ok(Buffer.from(got).equals(file.subarray(begin, end)));
const code = (wanted: string) => (error: unknown): boolean => error instanceof FlipbookError && error.code === wanted;

test('reads ranges, also at the end of the file', async () => {
  const source = new Source(own());
  same(await source.start(1000), 0, 1000);
  assert.equal(source.size, 100_000);
  same(await source.read(99_000, 101_000), 99_000, 100_000);
});

test('takes the whole file from a server without ranges', async () => {
  site.knowsRanges = false;
  const source = new Source(own());
  assert.equal((await source.start(1000)).length, 100_000);
});

test('renews a link before it runs out, once for all ranges that wait', async () => {
  Object.assign(site, { life: 0.5 });
  const source = new Source(linked());
  await source.start(1000);
  await new Promise((resolve) => setTimeout(resolve, 420));
  await Promise.all([1, 2, 3, 4].map(async (i) => same(await source.read(i * 1000, i * 1000 + 1000), i * 1000, i * 1000 + 1000)));
  assert.equal(site.links, 2);
});

test('renews a link that the storage refuses, whatever was promised', async () => {
  Object.assign(site, { life: 0.1, promised: 3600 });
  const source = new Source(linked());
  await source.start(1000);
  await new Promise((resolve) => setTimeout(resolve, 150));
  same(await source.read(5000, 6000), 5000, 6000);
  assert.equal(site.links, 2);
});

test('gives up when a new link is refused as well', async () => {
  site.life = -1;
  await assert.rejects(new Source(linked()).start(1000), code('refused'));
  assert.equal(site.links, 2);
});

test('waits out a server in trouble, and tells it once', async () => {
  const told: boolean[] = [];
  const source = new Source(own(), { pause: 10, onStall: (stalled) => told.push(stalled) });
  await source.start(1000);
  let left = 6;
  site.trouble = (_, response) => {
    if (left-- <= 0) return false;
    if (left % 2) response.writeHead(503).end(); else response.destroy();
    return true;
  };
  const [a, b] = await Promise.all([source.read(1000, 2000), source.read(2000, 3000)]);
  same(a!, 1000, 2000);
  same(b!, 2000, 3000);
  assert.deepEqual(told, [true, false]);
});

test('says why a book cannot be opened', async () => {
  await assert.rejects(new Source(`${site.origin}/pdf/none.pdf`).start(10), code('missing'));
  await assert.rejects(new Source(fromServer(`${site.origin}/nothing`)).start(10), code('missing'));
  site.trouble = (_, response) => { response.destroy(); return true; };
  await assert.rejects(new Source(own(), { pause: 1, tries: 2 }).start(10), code('network'));
});

test('does not mix two files', async () => {
  const source = new Source(own());
  await source.start(1000);
  site.pdfs.set('a.pdf', randomBytes(90_000));
  await assert.rejects(source.read(1000, 2000), code('changed'));
  // As the server of the package says it.
  site.trouble = (_, response) => { response.writeHead(410).end(); return true; };
  await assert.rejects(new Source(own()).start(10), code('changed'));
});

test('stops at once when closed or given up', async () => {
  site.trouble = (_, response) => { response.destroy(); return true; };
  const source = new Source(own(), { pause: 60_000 });
  const waiting = source.start(10);
  setTimeout(() => source.close(), 50);
  await assert.rejects(waiting, { name: 'AbortError' });
  const giveUp = new AbortController();
  const other = new Source(own(), { pause: 60_000, signal: giveUp.signal }).start(10);
  setTimeout(() => giveUp.abort(), 50);
  await assert.rejects(other, { name: 'AbortError' });
});
