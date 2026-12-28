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
  // The original, because making a PDF smaller damages its text.
  const source = fromServer(`${(options.url ?? '/flipbook').replace(/\/$/, '')}/${address}/source?original=1`, { headers: { Accept: 'application/json', ...options.headers } });
  const pdf = await openPdf(source, { signal: options.signal, onError: lose });
  try {
    await Promise.race([make(pdf.document, wanted, address, options), lost]);
  } finally {
    void pdf.close();
  }
  return wanted;
}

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

async function draw(page) {
  const { width, height } = page.getViewport({ scale: 1 });
  const viewport = page.getViewport({ scale: COVER / Math.max(width, height) });
  const canvas = Object.assign(document.createElement('canvas'), { width: Math.round(viewport.width), height: Math.round(viewport.height) });
  await page.render({ canvas, viewport }).promise;
  const image = await new Promise((resolve) => { canvas.toBlob(resolve, 'image/jpeg', 0.85); });
  // Frees the memory at once, also in Safari.
  canvas.width = canvas.height = 0;
  if (!image) throw new Error('The cover could not be drawn.');
  return image;
}
