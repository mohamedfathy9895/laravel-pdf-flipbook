import type { PDFDocumentProxy } from 'pdfjs-dist';
import { allowedWidth } from './shelf.ts';

const DOTS_PER_INCH = 150;

/**
 * Draws the pages and gives them to the printer. The PDF itself is not sent to
 * it, because browsers do not let a page print a PDF, and phones cannot.
 */
export async function print(document: PDFDocumentProxy, pages: number[], onPage: (done: number) => void, signal: AbortSignal): Promise<void> {
  const images: { address: string; width: number; height: number }[] = [];
  const frame = globalThis.document.createElement('iframe');
  const clean = (): void => {
    frame.remove();
    for (const { address } of images) URL.revokeObjectURL(address);
  };
  try {
    const canvas = globalThis.document.createElement('canvas');
    for (const number of pages) {
      signal.throwIfAborted();
      const page = await document.getPage(number);
      const { width, height } = page.getViewport({ scale: 1 });
      canvas.width = allowedWidth({ page: number, half: null, width, height }, width * DOTS_PER_INCH / 72);
      canvas.height = Math.round(canvas.width * height / width);
      const task = page.render({ canvas, viewport: page.getViewport({ scale: canvas.width / width }), intent: 'print' });
      const stop = (): void => task.cancel();
      signal.addEventListener('abort', stop, { once: true });
      await task.promise.finally(() => signal.removeEventListener('abort', stop));
      const blob = await new Promise<Blob | null>((resolve) => { canvas.toBlob(resolve, 'image/jpeg', 0.9); });
      if (!blob) throw new Error('The page could not be drawn.');
      images.push({ address: URL.createObjectURL(blob), width, height });
      onPage(images.length);
    }
    canvas.width = canvas.height = 0;
    signal.throwIfAborted();

    frame.className = 'fbk-printer';
    frame.setAttribute('aria-hidden', 'true');
    frame.tabIndex = -1;
    globalThis.document.body.append(frame);
    const inner = frame.contentDocument!;
    const { width, height } = images[0]!;
    // Set through scripts, as a strict content policy blocks written styles.
    inner.documentElement.style.margin = inner.body.style.margin = '0';
    const rules = new (frame.contentWindow as Window & typeof globalThis).CSSStyleSheet();
    rules.insertRule(`@page { size: ${width}pt ${height}pt; margin: 0; }`);
    inner.adoptedStyleSheets = [rules];
    await Promise.all(images.map(async ({ address }) => {
      const image = inner.createElement('img');
      Object.assign(image.style, { display: 'block', width: '100vw', height: '100vh', objectFit: 'contain', breakAfter: 'page', breakInside: 'avoid' });
      image.src = address;
      inner.body.append(image);
      await image.decode();
    }));
    (inner.body.lastElementChild as HTMLElement).style.breakAfter = 'auto';
    signal.throwIfAborted();
  } catch (error) {
    clean();
    throw error;
  }
  // Some browsers go on at once, others when the window of the printer is closed.
  frame.contentWindow!.addEventListener('afterprint', () => setTimeout(clean, 1000));
  frame.contentWindow!.focus();
  frame.contentWindow!.print();
}
