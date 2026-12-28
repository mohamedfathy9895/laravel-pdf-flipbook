import type { PDFDocumentProxy } from 'pdfjs-dist';
import { button, Drop, make } from './dom.ts';
import { pageOf, safeAddress } from './links.ts';
import type { Strings } from './locales/strings.ts';
import type { Shelf } from './shelf.ts';
import type { Viewer } from './viewer.ts';

/** A line of the table of contents. */
export interface Contents {
  title: string;
  /** From 1. */
  page: number;
  items?: Contents[];
}

type Outline = Awaited<ReturnType<PDFDocumentProxy['getOutline']>>;
interface Line { title: string; go: (() => Promise<number | null>) | null; address: string | null; items: Line[] }

const SMALL = 110;

const fromSite = (items: Contents[]): Line[] => items.map(({ title, page, items: below = [] }) => (
  { title, go: async () => page, address: null, items: fromSite(below) }));

const fromPdf = (document: PDFDocumentProxy, items: Outline): Line[] => (items ?? []).map(({ title, dest, url, items: below }) => ({
  title: title.trim(), go: dest ? () => pageOf(document, dest) : null, address: safeAddress(url), items: fromPdf(document, below as Outline),
}));

/** Beside the book: small pages, and the table of contents if there is one. */
export class Sidebar {
  readonly element: HTMLElement;
  readonly drop: Drop;
  readonly #viewer: Viewer;
  readonly #strings: Strings;
  readonly #onChoice: () => void;
  readonly #holders: HTMLElement[] = [];
  readonly #buttons: HTMLButtonElement[] = [];
  readonly #small: HTMLElement;
  readonly #list: HTMLElement;
  readonly #head: HTMLElement;
  readonly #seen = new Set<number>();
  #shelf: Shelf | null = null;
  #watcher: IntersectionObserver | null = null;

  /** @param onChoice a page was chosen */
  constructor(viewer: Viewer, opener: HTMLButtonElement, strings: Strings, contents: Contents[] | undefined, onChoice: () => void) {
    this.#viewer = viewer;
    this.#strings = strings;
    this.#onChoice = onChoice;
    this.#small = make('ul', { class: 'fbk-small', dir: viewer.direction });
    this.#list = make('div', { class: 'fbk-contents', dir: 'auto' });
    this.#head = make('div', { class: 'fbk-head' }, make('strong', {}, strings.pages), button(strings.close, () => this.drop.set(false), 'close'));
    this.#list.hidden = true;
    this.element = make('section', { class: 'fbk-sidebar', 'aria-label': strings.sidebar }, this.#head, this.#small, this.#list);
    this.drop = new Drop(opener, this.element, (open) => this.#changed(open));
    if (contents) this.#show(fromSite(contents));
    // A PDF without one, or with a damaged one, just has none.
    else viewer.document.getOutline().then((found) => this.#show(fromPdf(viewer.document, found))).catch(() => undefined);
  }

  /** Marks the pages that are seen. */
  mark(pages: number[]): void {
    if (!this.#buttons.length) return;
    this.#buttons.forEach((made, i) => {
      if (pages.includes(i + 1)) made.setAttribute('aria-current', 'page'); else made.removeAttribute('aria-current');
    });
    if (this.drop.isOpen && !this.element.contains(document.activeElement)) this.#reveal(pages[0]!);
  }

  destroy(): void {
    this.#watcher?.disconnect();
    this.#shelf?.close();
  }

  #changed(open: boolean): void {
    if (!open) {
      this.#watcher?.disconnect();
      this.#seen.clear();
      this.#shelf?.close();
      this.#shelf = null;
      return;
    }
    if (!this.#buttons.length) this.#fill();
    this.#shelf = this.#viewer.previews(this.#holders);
    // Draws only the ones that are looked at.
    this.#watcher = new IntersectionObserver((entries) => {
      for (const { target, isIntersecting } of entries) {
        const index = this.#holders.indexOf(target as HTMLElement);
        if (isIntersecting) this.#seen.add(index); else this.#seen.delete(index);
      }
      this.#shelf?.show([...this.#seen].sort((a, b) => a - b), () => SMALL);
    }, { root: this.#small });
    for (const holder of this.#holders) this.#watcher.observe(holder);
    this.mark(this.#viewer.pages);
    this.#reveal(this.#viewer.pages[0]!);
    this.element.querySelector('button')?.focus({ preventScroll: true });
  }

  #fill(): void {
    for (let page = 1; page <= this.#viewer.pageCount; page++) {
      const holder = make('span', { class: 'fbk-paper' });
      holder.style.aspectRatio = String(this.#viewer.ratio(page));
      const made = make('button', { type: 'button', 'aria-label': this.#strings.pageNumber(page) }, holder, make('span', {}, String(page)));
      made.addEventListener('click', () => this.#choose(page));
      this.#holders.push(holder);
      this.#buttons.push(made);
      this.#small.append(make('li', {}, made));
    }
  }

  #choose(page: number): void {
    this.#viewer.goTo(page);
    this.#onChoice();
  }

  /** Only the list moves, not the site around it. */
  #reveal(page: number): void {
    const item = this.#buttons[page - 1];
    if (!item || this.#small.hidden) return;
    const [list, box] = [this.#small.getBoundingClientRect(), item.getBoundingClientRect()];
    if (box.top < list.top || box.bottom > list.bottom) this.#small.scrollTop += box.top - list.top - (list.height - box.height) / 2;
  }

  #show(lines: Line[]): void {
    if (!lines.length) return;
    this.#list.append(this.#lines(lines));
    const parts: [string, HTMLElement][] = [[this.#strings.pages, this.#small], [this.#strings.contents, this.#list]];
    const tabs = parts.map(([label, part]) => {
      const tab = button(label, () => {
        parts.forEach(([, other], i) => {
          other.hidden = other !== part;
          tabs[i]!.setAttribute('aria-pressed', String(other === part));
        });
        this.#reveal(this.#viewer.pages[0]!);
      });
      tab.setAttribute('aria-pressed', String(!part.hidden));
      return tab;
    });
    this.#head.querySelector('strong')!.replaceWith(make('span', { class: 'fbk-tabs' }, ...tabs));
  }

  #lines(lines: Line[]): HTMLElement {
    return make('ul', {}, ...lines.map(({ title, go, address, items }) => {
      let line: HTMLElement;
      if (go) {
        line = button(title, () => { go().then((page) => { if (page) this.#choose(page); }).catch(() => undefined); });
      } else if (address) {
        line = make('a', { class: 'fbk-button', href: address, target: '_blank', rel: 'noopener' }, title);
      } else {
        line = make('span', { class: 'fbk-button' }, title);
      }
      return make('li', {}, line, ...(items.length ? [this.#lines(items)] : []));
    }));
  }
}
