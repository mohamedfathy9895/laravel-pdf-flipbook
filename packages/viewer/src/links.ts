import type { PDFDocumentProxy } from './pdfjs.ts';
import type { Leaf } from './leaves.ts';

const SAFE = ['http:', 'https:', 'mailto:', 'tel:'];

/** The address, if it is one that a PDF may lead to. Never a script or a file. */
export function safeAddress(address: unknown): string | null {
  if (typeof address !== 'string' || !URL.canParse(address)) return null;
  const url = new URL(address);
  return SAFE.includes(url.protocol) ? url.href : null;
}

/** What PDF.js tells about a link. Everything in it comes from the PDF. */
interface Annotation {
  subtype: string;
  rect: number[] | null;
  url?: string;
  dest?: unknown;
  action?: string;
  overlaidText?: string;
  contentsObj?: { str: string };
}

/** Where a place inside the PDF is, as a page from 1. Null when the PDF names one that is not there. */
export async function pageOf(document: PDFDocumentProxy, place: unknown): Promise<number | null> {
  const found: unknown = typeof place === 'string' ? await document.getDestination(place) : place;
  const target: unknown = Array.isArray(found) ? found[0] : null;
  const page = typeof target === 'number' ? target + 1
    : target && typeof target === 'object' ? await document.getPageIndex(target as Parameters<PDFDocumentProxy['getPageIndex']>[0]) + 1 : 0;
  return Number.isInteger(page) && page >= 1 && page <= document.numPages ? page : null;
}

/** Where an area of a page lies on a leaf, as shares of its size. Null when it is on the other half. */
export function placeOn(half: Leaf['half'], [x1, y1, x2, y2]: number[], width: number, height: number): { left: number; top: number; width: number; height: number } | null {
  const across = half ? 2 : 1;
  const shift = half === 'right' ? 1 : 0;
  const cut = (share: number): number => Math.max(0, Math.min(1, share));
  const left = cut(Math.min(x1!, x2!) / width * across - shift);
  const right = cut(Math.max(x1!, x2!) / width * across - shift);
  const top = cut(Math.min(y1!, y2!) / height);
  const bottom = cut(Math.max(y1!, y2!) / height);
  return right > left && bottom > top ? { left, top, width: right - left, height: bottom - top } : null;
}

export interface LinkWords {
  /** For a link inside the book that covers no text. */
  linkInside: string;
  /** Added to the name of links that open a new window. */
  newWindow: string;
  /** The name of the button that plays a video. */
  playVideo: (title: string) => string;
  /** Closes the video. */
  close: string;
}

/** Makes the links of the PDF work. */
export class Links {
  readonly #document: PDFDocumentProxy;
  readonly #goTo: (page: number) => void;
  readonly #words: LinkWords;

  constructor(document: PDFDocumentProxy, goTo: (page: number) => void, words: LinkWords) {
    this.#document = document;
    this.#goTo = goTo;
    this.#words = words;
  }

  /** The links on a leaf, to be laid over its drawing. */
  async on(leaf: Leaf): Promise<HTMLElement[]> {
    const page = await this.#document.getPage(leaf.page);
    const viewport = page.getViewport({ scale: 1 });
    const found = await page.getAnnotations() as Annotation[];
    return found.flatMap((annotation) => {
      if (annotation.subtype !== 'Link' || !annotation.rect) return [];
      const [x1, y1, x2, y2] = annotation.rect as [number, number, number, number];
      const place = placeOn(leaf.half, [...viewport.convertToViewportPoint(x1, y1), ...viewport.convertToViewportPoint(x2, y2)] as number[], viewport.width, viewport.height);
      const link = place && this.#make(annotation);
      if (!link) return [];
      link.classList.add('fbk-link');
      for (const [name, share] of Object.entries(place)) link.style.setProperty(name, `${share * 100}%`);
      return [link];
    });
  }

  #make({ url, dest, action, overlaidText, contentsObj }: Annotation): HTMLElement | null {
    const text = (contentsObj?.str || overlaidText || '').replace(/\s+/g, ' ').trim().slice(0, 200);
    const address = safeAddress(url);
    if (address) {
      const link = document.createElement('a');
      link.href = address;
      link.draggable = false;
      const site = /^https?:/.test(address);
      if (site) {
        link.target = '_blank';
        link.rel = 'noopener';
      }
      link.setAttribute('aria-label', `${text || address.replace(/^(https?:\/\/|mailto:|tel:)/, '')}${site ? ` (${this.#words.newWindow})` : ''}`);
      // Shows where the link leads, whatever the page says.
      link.title = address;
      return link;
    }
    const go = this.#inside(dest, action);
    if (!go) return null;
    // Not an <a>, because the page has no address of its own.
    const button = document.createElement('button');
    button.type = 'button';
    button.setAttribute('role', 'link');
    button.setAttribute('aria-label', text || this.#words.linkInside);
    // Which page it is gets looked up only now, as that may need more of the PDF.
    button.addEventListener('click', () => { go().then((page) => { if (page) this.#goTo(page); }).catch(() => undefined); });
    return button;
  }

  #inside(dest: unknown, action?: string): (() => Promise<number | null>) | null {
    if (dest) return () => pageOf(this.#document, dest);
    if (action === 'FirstPage') return async () => 1;
    if (action === 'LastPage') return async () => this.#document.numPages;
    return null;
  }
}
