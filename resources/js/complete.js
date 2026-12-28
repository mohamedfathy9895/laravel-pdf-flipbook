/**
 * Makes in the browser of the publisher what the server has no programs for:
 * the number of pages, their text and the cover.
 */
const same = new URL(import.meta.url).search;
const [{ fromServer, openPdf }, { send }, { wordsOf }] = await Promise.all(
  ['flipbook', 'uploader', 'words'].map((name) => import(`./${name}.js${same}`)),
);

/** Pixels on the longer side, as on the server. */
const COVER = 2000;
const PICTURE = 1600;
/** The most the server takes for one page. */
const MOST_WORDS = 20_000;

/**
 * May be called again after a reload: what has arrived is not asked for twice,
 * except the text, which then begins again.
 *
 * @param {number} version id of a version that is ready
 * @param {object} [options] url, headers, signal and onProgress: see upload()
 * @returns {Promise<string[]>} what was sent: "page_count", "text", "cover"
 */
export async function complete(version, options = {}) {
  const address = `versions/${version}`;
  const { wanted } = await send(options, 'GET', `${address}/status`);
  if (!wanted.length) return [];
  let lose;
  const lost = new Promise((_, reject) => { lose = reject; });
  lost.catch(() => undefined);
  options.signal?.addEventListener('abort', () => lose(options.signal.reason), { once: true });
  const pdf = await openPdf(sourceOf(version, options), { signal: options.signal, onError: lose });
  try {
    await Promise.race([make(pdf.document, wanted, address, options), lost]);
  } finally {
    void pdf.close();
  }
  return wanted;
}

/** The original, because making a PDF smaller damages its text. */
const sourceOf = (version, options) => fromServer(`${(options.url ?? '/flipbook').replace(/\/$/, '')}/versions/${version}/source?original=1`, { headers: { Accept: 'application/json', ...options.headers } });

async function make(pdf, wanted, address, options) {
  if (wanted.includes('page_count')) await send(options, 'POST', `${address}/page-count`, { pages: pdf.numPages });
  if (wanted.includes('cover')) {
    const cover = await draw(await pdf.getPage(1));
    const form = new FormData();
    form.set('cover', cover, 'cover.jpg');
    await send(options, 'POST', `${address}/cover`, form);
  }
  if (!wanted.includes('text')) return;
  let size = { width: 595, height: 842 };
  for (let number = 1; number <= pdf.numPages; number++) {
    options.signal?.throwIfAborted();
    let words = [];
    try {
      const page = await pdf.getPage(number);
      const viewport = page.getViewport({ scale: 1 });
      size = { width: viewport.width, height: viewport.height };
      words = wordsOf(await page.getTextContent(), viewport, page.userUnit);
      page.cleanup();
    } catch (error) {
      // A damaged page has no text; the others do.
      console.warn(`The text of page ${number} could not be read.`, error);
    }
    await send(options, 'POST', `${address}/pages/${number}`, { ...size, words: words.slice(0, MOST_WORDS) });
    options.onProgress?.(number / pdf.numPages);
  }
}

/**
 * A page as a JPEG, for the picture of an article.
 *
 * @param {number} version
 * @param {number} number from 1
 * @param {object} [options] url, headers and signal: see upload()
 */
export async function drawPage(version, number, options = {}) {
  const pdf = await openPdf(sourceOf(version, options), { signal: options.signal });
  try {
    return await draw(await pdf.document.getPage(number), PICTURE);
  } finally {
    void pdf.close();
  }
}

/** A picture chosen by the publisher as a JPEG that is not larger than needed. */
export async function shrink(file) {
  const image = await createImageBitmap(file);
  const scale = Math.min(1, PICTURE / Math.max(image.width, image.height));
  const canvas = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(image.width * scale)), height: Math.max(1, Math.round(image.height * scale)) });
  const context = canvas.getContext('2d');
  // A JPEG has no transparent parts, which would become black.
  context.fillStyle = '#fff';
  context.fillRect(0, 0, canvas.width, canvas.height);
  context.drawImage(image, 0, 0, canvas.width, canvas.height);
  image.close();
  return toJpeg(canvas);
}

async function draw(page, side = COVER) {
  const { width, height } = page.getViewport({ scale: 1 });
  const viewport = page.getViewport({ scale: side / Math.max(width, height) });
  const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(viewport.width), height: Math.round(viewport.height) });
  await page.render({ canvas, viewport }).promise;
  return toJpeg(canvas);
}

async function toJpeg(canvas) {
  const image = await new Promise((resolve) => { canvas.toBlob(resolve, 'image/jpeg', 0.85); });
  // Frees the memory at once, also in Safari.
  canvas.width = canvas.height = 0;
  if (!image) throw new Error('The cover could not be drawn.');
  return image;
}
