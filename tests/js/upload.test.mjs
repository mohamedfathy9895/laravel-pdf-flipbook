// The real uploader against a real PHP server that accepts 2 MB per request.
// Processing is done by the cron command alone. With S3_ENDPOINT set, all files
// are kept there.
import assert from 'node:assert/strict';
import { execFileSync, spawn } from 'node:child_process';
import { createHash, randomBytes } from 'node:crypto';
import { mkdtempSync, readdirSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after, before, beforeEach, test } from 'node:test';
import { setTimeout as sleep } from 'node:timers/promises';
import { fileURLToPath } from 'node:url';
import { Sha256, UploadError, upload as uploadAs } from '../../resources/js/uploader.js';

const s3 = Boolean(process.env.S3_ENDPOINT);
const script = fileURLToPath(new URL('../Support/site.php', import.meta.url));
const folder = mkdtempSync(join(tmpdir(), 'flipbook-site-'));
const origin = 'http://127.0.0.1:8123';
const url = `${origin}/flipbook`;
const env = {
  ...process.env, SITE: folder, SITE_URL: origin, PHP_CLI_SERVER_WORKERS: '4',
  FLIPBOOK_LINK_MINUTES: '0.05', ...(s3 ? { FLIPBOOK_DISK: 's3', FLIPBOOK_UPLOADS_DISK: 's3' } : {}),
};
const amal = { 'X-User': 'amal' };
/** Online at once, so that the tests can read as anybody. */
const upload = (file, options) => uploadAs(file, { state: 'published', ...options });
const nodeFetch = globalThis.fetch;
let cookies = '';
let server;

/** Like a browser, which sends the cookies of the site to the site only. */
const realFetch = (address, init = {}) => nodeFetch(address, address.startsWith(origin)
  ? { ...init, headers: { ...init.headers, Cookie: cookies } } : init);

const site = (...command) => execFileSync('php', [script, ...command], { env, encoding: 'utf8' });
const doctor = () => {
  try { return site('flipbook:doctor'); } catch (error) { return error.stdout; }
};

async function startServer() {
  server = spawn('php', ['-d', 'upload_max_filesize=2M', '-d', 'post_max_size=2M', '-S', '127.0.0.1:8123', script],
    { env, stdio: 'ignore', detached: true });
  for (let i = 0; i < 100; i++) {
    try { return await realFetch(`${origin}/`); } catch { await sleep(50); }
  }
  throw new Error('The server did not start.');
}

/** With its workers, at once. */
async function stopServer() {
  const ended = new Promise((resolve) => server.once('exit', resolve));
  process.kill(-server.pid, 'SIGKILL');
  await ended;
}

/** A sound PDF of about `size` bytes that cannot be made smaller. */
function pdf(size, name = 'issue.pdf') {
  const objects = [
    '<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 600 800] /Contents 4 0 R /Resources << >> >>', '<< /Length 0 >>\nstream\n\nendstream',
  ].map((body) => Buffer.from(body));
  objects.push(Buffer.concat([Buffer.from(`<< /Length ${size} >>\nstream\n`), randomBytes(size), Buffer.from('\nendstream')]));
  const pieces = [Buffer.from('%PDF-1.5\n')];
  const offsets = [];
  let length = pieces[0].length;
  const add = (data) => { pieces.push(data); length += data.length; };
  objects.forEach((body, i) => {
    offsets.push(length);
    add(Buffer.concat([Buffer.from(`${i + 1} 0 obj\n`), body, Buffer.from('\nendobj\n')]));
  });
  const index = length;
  add(Buffer.from(`xref\n0 6\n0000000000 65535 f \n${offsets.map((o) => `${String(o).padStart(10, '0')} 00000 n \n`).join('')}trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n${index}\n%%EOF\n`));
  const bytes = Buffer.concat(pieces);
  return Object.assign(new File([bytes], name, { lastModified: 1 }), { content: bytes });
}

/** Counts requests for parts, and lets a test change some of them. */
function watch(change = () => undefined) {
  const parts = [];
  globalThis.fetch = async (address, init) => {
    const number = /\/parts\/(\d+)$/.exec(address)?.[1];
    if (number !== undefined) parts.push(Number(number));
    return (await change({ address, init, number, parts })) ?? realFetch(address, init);
  };
  return parts;
}

const json = async (path, headers = amal) => (await realFetch(`${url}/${path}`, { headers })).json();

async function assertReadable(version, file) {
  site('flipbook:process');
  assert.equal((await json(`versions/${version.id}/status`)).status, 'ready');
  const source = await json(`versions/${version.id}/source`, {});
  const got = Buffer.from(await (await realFetch(source.url)).arrayBuffer());
  assert.ok(got.equals(file.content), 'the PDF is the one that was sent');
  return source;
}

before(async () => {
  writeFileSync(join(folder, 'site.sqlite'), '');
  site('migrate');
  if (s3) site('bucket');
  await startServer();
  // The page with the form brings the session and the token against forged requests.
  const page = await realFetch(`${origin}/`);
  cookies = page.headers.getSetCookie().map((cookie) => cookie.split(';')[0]).join('; ');
  globalThis.document = { cookie: cookies };
});
after(async () => {
  await stopServer();
  rmSync(folder, { recursive: true });
});
beforeEach(() => { globalThis.fetch = realFetch; });

test('SHA-256 is right however the data is cut', () => {
  for (let size = 0; size < 200; size++) {
    const data = randomBytes(size);
    const hash = new Sha256();
    for (let i = 0; i < size; i += 1 + (i % 71)) hash.update(data.subarray(i, i + 1 + (i % 71)));
    assert.equal(hash.hex(), createHash('sha256').update(data).digest('hex'));
  }
});

test('a PDF larger than PHP accepts is uploaded and then processed by cron alone', async () => {
  const file = pdf(7_000_000);
  const parts = watch();
  const progress = [];
  const version = await upload(file, { url, pause: 20, headers: amal, title: 'العدد', direction: 'rtl', onProgress: (share) => progress.push(share) });
  assert.deepEqual(parts, [0, 1, 2, 3]);
  assert.deepEqual(progress, [0.25, 0.5, 0.75, 1]);
  assert.equal(version.publication.title, 'العدد');
  const source = await assertReadable(version, file);

  const range = await realFetch(source.url, { headers: { Range: 'bytes=3000000-3000099' } });
  assert.equal(range.status, 206);
  assert.equal(range.headers.get('content-range'), `bytes 3000000-3000099/${file.size}`);
  assert.ok(Buffer.from(await range.arrayBuffer()).equals(file.content.subarray(3_000_000, 3_000_100)));
});

test('after a reload only the missing parts are sent', async () => {
  const file = pdf(7_000_000, 'reload.pdf');
  const stop = new AbortController();
  watch(({ parts }) => { if (parts.length === 3) stop.abort(); });
  await assert.rejects(upload(file, { url, pause: 20, headers: amal, signal: stop.signal }), { code: 'aborted' });

  // Somebody else with the same file starts from the beginning.
  let parts = watch();
  await upload(file, { url, headers: { 'X-User': 'omar' } });
  assert.deepEqual(parts, [0, 1, 2, 3]);
  parts = watch();
  await assertReadable(await upload(file, { url, pause: 20, headers: amal }), file);
  assert.deepEqual(parts, [2, 3]);
});

test('a server that goes away in the middle is waited for', async () => {
  const file = pdf(7_000_000, 'restart.pdf');
  let stopped = false;
  const parts = watch(async ({ number }) => {
    if (number === '2' && !stopped) {
      stopped = true;
      await stopServer();
      setTimeout(startServer, 700);
    }
  });
  await assertReadable(await upload(file, { url, headers: amal, pause: 200 }), file);
  assert.deepEqual([...new Set(parts)], [0, 1, 2, 3]);
  assert.ok(parts.length > 4);
});

test('damaged parts, lost answers and pages of a proxy are repeated without duplicates', async () => {
  const file = pdf(5_000_000, 'trouble.pdf');
  const seen = new Set();
  const once = (name) => !seen.has(name) && seen.add(name);
  watch(async ({ address, init, number }) => {
    if (number === '0' && once('damaged')) {
      const form = new FormData();
      form.set('sha256', init.body.get('sha256'));
      form.set('part', new Blob([randomBytes(init.body.get('part').size)]), 'part');
      return realFetch(address, { ...init, body: form });
    }
    if (number === '1' && once('proxy')) return new Response('<h1>Bad gateway</h1>', { status: 502 });
    if (number === '2' && once('answer')) { await realFetch(address, init); throw new TypeError('connection lost'); }
    if (address.endsWith('/finish') && once('finish')) { await realFetch(address, init); throw new TypeError('connection lost'); }
  });
  const version = await upload(file, { url, pause: 20, headers: amal });
  assert.equal(seen.size, 4);
  await assertReadable(version, file);
  const next = await upload(pdf(1000, 'next.pdf'), { url, pause: 20, headers: amal });
  assert.equal(next.id, version.id + 1, 'one version was made');
});

test('two requests that finish at the same time make one version', async () => {
  const file = pdf(3_000_000, 'twice.pdf');
  let answers;
  watch(async ({ address, init }) => {
    if (!address.endsWith('/finish') || answers) return undefined;
    answers = await Promise.all([1, 2, 3, 4].map(() => realFetch(address, init)));
    return undefined;
  });
  const version = await upload(file, { url, pause: 20, headers: amal });
  for (const answer of answers) {
    assert.ok([201, 409].includes(answer.status), String(answer.status));
    if (answer.status === 201) assert.equal((await answer.json()).version.id, version.id);
  }
  await assertReadable(version, file);
});

test('a proxy that accepts less than PHP gets smaller parts', async () => {
  const file = pdf(3_000_000, 'proxy.pdf');
  watch(({ init, number }) => (number !== undefined && init.body.get('part').size > 1_000_000
    ? new Response('too large', { status: 413 }) : undefined));
  await assertReadable(await upload(file, { url, pause: 20, headers: amal }), file);
});

test('refusals come at once, with the message of the site', async () => {
  const none = new File([randomBytes(3_000_000)], 'none.pdf');
  const parts = watch();
  await assert.rejects(upload(none, { url, pause: 20, headers: amal }), { code: 'not_a_pdf', message: 'This file is not a PDF.' });
  assert.deepEqual(parts, [0]);
  await assert.rejects(upload(new File([], 'empty.pdf'), { url, pause: 20, headers: amal }), { code: 'empty' });
  await assert.rejects(upload(none, { url }), (error) => error instanceof UploadError && error.code === 'signed_out');
});

test('requests forged by another site are refused', async () => {
  const answer = await realFetch(`${url}/uploads`, { method: 'POST', headers: { ...amal, Accept: 'application/json' } });
  assert.equal(answer.status, 419);
});

test('the doctor sees the limit of the web server and its ranges', () => {
  const report = doctor();
  assert.match(report, /OK\s+Web server: Sends parts of files, and its PHP accepts 2 MB at a time/);
});

test('no parts are left behind', { skip: s3 }, () => {
  assert.deepEqual(readdirSync(join(folder, 'files/flipbook/uploads')), []);
});

test('links to S3 run out, and a new one can be had', { skip: !s3 }, async () => {
  const file = pdf(1_000_000, 'links.pdf');
  const version = await upload(file, { url, pause: 20, headers: amal });
  const source = await assertReadable(version, file);
  assert.equal(source.expires_in, 3);
  assert.ok(source.url.startsWith(process.env.S3_ENDPOINT));
  assert.equal((await realFetch(source.url.split('?')[0])).status, 403, 'files are private');
  await sleep(4500);
  const range = { headers: { Range: 'bytes=0-9' } };
  assert.equal((await realFetch(source.url, range)).status, 403);
  const again = await json(`versions/${version.id}/source`, {});
  assert.equal((await realFetch(again.url, range)).status, 206);
  const cover = await realFetch(`${url}/versions/${version.id}/files/cover.jpg`);
  assert.equal(cover.headers.get('content-type'), 'image/jpeg');
  assert.ok(cover.redirected);
});

test('the rules for browsers in docs/storage.md are enough, and the doctor misses them', { skip: !s3 }, async () => {
  assert.match(doctor(), /ERROR\s+Storage links: Browsers may not read files .*127\.0\.0\.1:8123 \(CORS\)/);
  site('cors', origin);
  assert.match(doctor(), /OK\s+Storage links: Browsers on http:\/\/127\.0\.0\.1:8123 can read parts of files/);
  site('cors', 'https://elsewhere.example');
  assert.match(doctor(), /ERROR\s+Storage links: Browsers may not read/);
});
