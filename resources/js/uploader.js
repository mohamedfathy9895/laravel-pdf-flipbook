/**
 * Uploads a PDF in parts. Lost connections are waited out. After a reload of
 * the page, choosing the same file again goes on where the upload stopped.
 *
 *   import { upload } from './uploader.js';
 *   const version = await upload(file, { title: 'Spring issue', onProgress: (share) => … });
 *
 * Works without any other package, in browsers and in Node 20.
 */

/** Tries for one request, with growing pauses: about three minutes in all. */
const TRIES = 10;
const LONGEST_PAUSE = 30_000;
const SMALLEST_PART = 64 * 1024;

export class UploadError extends Error {
  /**
   * @param {string} code "aborted", "network", "signed_out", "forbidden", or the reason given by the server
   * @param {string} message for the publisher, when it came from the server
   * @param {Record<string, string[]>} [fields] what is wrong with each field that was sent
   */
  constructor(code, message = code, status = 0, fields = {}) {
    super(message);
    this.name = 'UploadError';
    this.code = code;
    this.status = status;
    this.fields = fields;
  }
}

/**
 * @param {File} file
 * @param {object} [options]
 * @param {string} [options.url] address of the package on the site
 * @param {string} [options.title] of the new publication; the file name by default
 * @param {'ltr'|'rtl'} [options.direction]
 * @param {'draft'|'published'|'private'} [options.state] of the new publication; a draft by default
 * @param {number} [options.video] id of the place that the file is a video for: see docs/videos.md
 * @param {number} [options.publication] id of the publication whose PDF is replaced
 * @param {Record<string, string>} [options.headers] such as X-CSRF-TOKEN; Laravel's cookie is used by default
 * @param {(share: number) => void} [options.onProgress] from 0 to 1
 * @param {AbortSignal} [options.signal] stops, and keeps what has arrived for later
 * @param {number} [options.pause] the first pause after a failure, in milliseconds
 * @returns {Promise<object>} the version that is now being processed, or the video
 */
export async function upload(file, options = {}) {
  let partBytes;
  let restarts = 0;
  for (;;) {
    try {
      return await attempt(file, options, partBytes);
    } catch (error) {
      if (!(error instanceof UploadError)) throw error;
      if (error.code === 'part_too_large' && error.partBytes > SMALLEST_PART) {
        partBytes = Math.max(SMALLEST_PART, Math.floor(error.partBytes / 2));
        continue;
      }
      // The parts on the server are gone or of no use, so begin once more.
      if (restarts++ === 0 && ['gone', 'file_damaged'].includes(error.code)) continue;
      throw error;
    }
  }
}

async function attempt(file, options, partBytes) {
  const start = await send(options, 'POST', 'uploads', {
    name: file.name, bytes: file.size, modified: file.lastModified, title: options.title,
    direction: options.direction, state: options.state, publication: options.publication, video: options.video, part_bytes: partBytes,
  });
  const received = new Set(start.received);
  const count = Math.ceil(file.size / start.part_bytes);
  const whole = new Sha256();
  for (let number = 0; number < count; number++) {
    let bytes;
    try {
      bytes = new Uint8Array(await file.slice(number * start.part_bytes, (number + 1) * start.part_bytes).arrayBuffer());
    } catch {
      throw new UploadError('unreadable', 'The file can no longer be read.');
    }
    whole.update(bytes);
    if (!received.has(number)) {
      const form = new FormData();
      form.set('sha256', new Sha256().update(bytes).hex());
      form.set('part', new Blob([bytes]), 'part');
      try {
        await send(options, 'POST', `uploads/${start.id}/parts/${number}`, form);
      } catch (error) {
        throw Object.assign(error, { partBytes: start.part_bytes });
      }
    }
    options.onProgress?.((number + 1) / count);
  }

  const { version, video } = await send(options, 'POST', `uploads/${start.id}/finish`, { sha256: whole.hex() });
  return version ?? video;
}

/**
 * One request to the package, repeated while the connection is lost.
 *
 * @param {object} options url, headers, signal and pause: see upload()
 * @param {string} path such as "versions/12/status"
 * @param {FormData|object} [body]
 */
export async function send(options, method, path, body) {
  const form = body instanceof FormData;
  let pause = options.pause ?? 500;
  for (let tries = 1; ; tries++) {
    let response = null;
    let answer = {};
    try {
      response = await fetch(`${(options.url ?? '/flipbook').replace(/\/$/, '')}/${path}`, {
        method,
        credentials: 'same-origin',
        signal: options.signal,
        headers: { Accept: 'application/json', ...csrf(), ...(form ? {} : { 'Content-Type': 'application/json' }), ...options.headers },
        body: form ? body : JSON.stringify(body),
      });
      answer = await response.json();
      if (response.ok) return answer;
    } catch {
      if (options.signal?.aborted) throw new UploadError('aborted');
      // No connection, or a page of a proxy in place of our answer.
    }
    const status = response?.status ?? 0;
    const known = answer?.error;
    if (known === 'incomplete' || (status === 404 && !path.endsWith('uploads'))) throw new UploadError('gone', answer?.message, status);
    if (status === 413) throw new UploadError('part_too_large', answer?.message, status);
    if (status === 401 || status === 419) throw new UploadError('signed_out', answer?.message, status);
    if (status === 403) throw new UploadError('forbidden', answer?.message, status);
    const again = status < 400 || status >= 500 || status === 408 || status === 429 || known === 'busy' || known === 'part_damaged';
    if (!again) throw new UploadError(known ?? 'refused', answer?.message, status, answer?.errors);
    if (tries >= TRIES) throw new UploadError(known ?? 'network', answer?.message, status);
    await wait(pause, options.signal);
    pause = Math.min(pause * 2, LONGEST_PAUSE);
  }
}

/** Laravel sets this cookie on every page of the site. */
function csrf() {
  const token = globalThis.document?.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1];
  return token ? { 'X-XSRF-TOKEN': decodeURIComponent(token) } : {};
}

/** Ends early when the connection comes back. */
function wait(milliseconds, signal) {
  return new Promise((resolve, reject) => {
    const end = () => {
      clearTimeout(timer);
      globalThis.removeEventListener?.('online', end);
      signal?.removeEventListener('abort', end);
      signal?.aborted ? reject(new UploadError('aborted')) : resolve();
    };
    const timer = setTimeout(end, milliseconds);
    globalThis.addEventListener?.('online', end);
    signal?.addEventListener('abort', end);
    if (signal?.aborted) end();
  });
}

/**
 * SHA-256 of data that comes in pieces. The one built into browsers wants the
 * whole file in memory, and is missing on sites without https.
 */
export class Sha256 {
  #state = new Uint32Array([0x6a09e667, 0xbb67ae85, 0x3c6ef372, 0xa54ff53a, 0x510e527f, 0x9b05688c, 0x1f83d9ab, 0x5be0cd19]);
  #rest = new Uint8Array(64);
  #filled = 0;
  #length = 0;
  #words = new Uint32Array(64);

  /** @param {Uint8Array} data */
  update(data) {
    this.#length += data.length;
    let at = 0;
    if (this.#filled > 0) {
      at = Math.min(64 - this.#filled, data.length);
      this.#rest.set(data.subarray(0, at), this.#filled);
      this.#filled += at;
      if (this.#filled < 64) return this;
      this.#blocks(this.#rest, 0, 64);
      this.#filled = 0;
    }
    const end = data.length - ((data.length - at) % 64);
    this.#blocks(data, at, end);
    this.#rest.set(data.subarray(end));
    this.#filled = data.length - end;
    return this;
  }

  /** Call once, at the end. */
  hex() {
    const length = this.#length;
    const tail = new Uint8Array((this.#filled < 56 ? 64 : 128) - this.#filled);
    tail[0] = 0x80;
    const view = new DataView(tail.buffer);
    view.setUint32(tail.length - 8, Math.floor(length / 0x20000000));
    view.setUint32(tail.length - 4, (length * 8) >>> 0);
    this.update(tail);
    return Array.from(this.#state, (word) => word.toString(16).padStart(8, '0')).join('');
  }

  #blocks(data, from, to) {
    const w = this.#words;
    const s = this.#state;
    for (let at = from; at < to; at += 64) {
      for (let i = 0; i < 16; i++) {
        const j = at + i * 4;
        w[i] = (data[j] << 24) | (data[j + 1] << 16) | (data[j + 2] << 8) | data[j + 3];
      }
      for (let i = 16; i < 64; i++) {
        const x = w[i - 15];
        const y = w[i - 2];
        w[i] = w[i - 16] + w[i - 7]
          + (((x >>> 7) | (x << 25)) ^ ((x >>> 18) | (x << 14)) ^ (x >>> 3))
          + (((y >>> 17) | (y << 15)) ^ ((y >>> 19) | (y << 13)) ^ (y >>> 10));
      }
      let [a, b, c, d, e, f, g, h] = s;
      for (let i = 0; i < 64; i++) {
        const t = (h + (((e >>> 6) | (e << 26)) ^ ((e >>> 11) | (e << 21)) ^ ((e >>> 25) | (e << 7)))
          + ((e & f) ^ (~e & g)) + K[i] + w[i]) | 0;
        const u = ((((a >>> 2) | (a << 30)) ^ ((a >>> 13) | (a << 19)) ^ ((a >>> 22) | (a << 10)))
          + ((a & b) ^ (a & c) ^ (b & c))) | 0;
        h = g; g = f; f = e; e = (d + t) | 0; d = c; c = b; b = a; a = (t + u) | 0;
      }
      s[0] += a; s[1] += b; s[2] += c; s[3] += d; s[4] += e; s[5] += f; s[6] += g; s[7] += h;
    }
  }
}

/** The first 32 bits after the point of the cube roots of the first 64 primes. */
const K = (() => {
  const words = [];
  for (let n = 2; words.length < 64; n++) {
    let prime = true;
    for (let d = 2; d * d <= n; d++) if (n % d === 0) prime = false;
    if (prime) words.push(((Math.cbrt(n) % 1) * 0x100000000) | 0);
  }
  return new Int32Array(words);
})();
