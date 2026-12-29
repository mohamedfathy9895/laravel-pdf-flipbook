import type { PDFDocumentProxy } from 'pdfjs-dist';
import { Book } from './book.ts';
import { gestures } from './gestures.ts';
import { Links, type LinkWords } from './links.ts';
import { pagesOf, toLeaves, type Direction, type DoublePages, type Leaf } from './leaves.ts';
import { Marks, type Mark } from './marks.ts';
import { openPdf, type OpenedPdf } from './pdf.ts';
import { Picker, type Choice } from './picker.ts';
import { Scroll } from './scroll.ts';
import { Shelf } from './shelf.ts';
import { Single } from './single.ts';
import type { Pdf } from './source.ts';
import { clamp, type Desk, type View, type ViewName } from './view.ts';
import { Videos, type Video } from './videos.ts';
import { linesOf, type Line } from './text.ts';
import { Zoom } from './zoom.ts';

export interface Options {
  /** The address of the PDF, or a function that gives a link which may run out: see fromServer(). */
  pdf: Pdf;
  /** Of the text. Books read from right to left also turn that way. */
  direction?: Direction;
  /** "book" turns pages, "single" shows one page without movement, "scroll" shows all below each other. */
  view?: ViewName;
  /** The page to begin with, from 1. */
  page?: number;
  doublePages?: DoublePages;
  /** What screen readers say about links and videos, in the language of the site. */
  words?: Partial<LinkWords>;
  /** Videos that lie on the pages. */
  videos?: Video[];
  /** Address of the folder "pdfjs". By default it is beside this file. */
  pdfjs?: string;
  /** Gives up opening the book. */
  signal?: AbortSignal;
}

export interface Events {
  /** Other pages are seen. */
  pages: number[];
  view: ViewName;
  zoom: number;
  /** The connection was lost (true) or is back (false). */
  stall: boolean;
  /** The reader wants to go to a page after the last one: this one. */
  beyond: number;
  /** A page could not be drawn, or the PDF can no longer be read. */
  error: Error;
}

const STEP = 1.5;
const LINE = 80;
const WORDS: LinkWords = { linkInside: 'Go to another page', newWindow: 'opens in a new window', playVideo: (title) => `Play the video: ${title}`, close: 'Close' };

/** Opens a PDF inside an element, which must have a height. */
export async function open(root: HTMLElement, options: Options): Promise<Viewer> {
  const listeners: Listeners = new Map();
  const pdf = await openPdf(options.pdf, {
    pdfjs: options.pdfjs,
    onError: (error) => emit(listeners, 'error', error),
    onStall: (stalled) => emit(listeners, 'stall', stalled),
    signal: options.signal,
  });
  try {
    return new Viewer(root, pdf, toLeaves(await pdf.sizes(), options.direction ?? 'ltr', options.doublePages), options, listeners);
  } catch (error) {
    void pdf.close();
    throw error;
  }
}

type Listeners = Map<keyof Events, Set<(value: never) => void>>;

function emit<K extends keyof Events>(listeners: Listeners, name: K, value: Events[K]): void {
  for (const listener of [...listeners.get(name) ?? []]) (listener as (value: Events[K]) => void)(value);
}

export class Viewer {
  readonly root: HTMLElement;
  readonly pageCount: number;
  readonly direction: Direction;
  readonly document: PDFDocumentProxy;
  readonly #pdf: OpenedPdf;
  readonly #leaves: Leaf[];
  readonly #listeners: Listeners;
  readonly #failed: (error: Error) => void;
  readonly #desk: Desk;
  readonly #zoom: Zoom;
  readonly #observer: ResizeObserver;
  readonly #stop: (() => void)[] = [];
  readonly #marks = new Marks();
  readonly #shelves = new Set<Shelf>();
  #picker: Picker | null = null;
  #view: View;
  #seen = '';
  #size = '';
  #closed = false;

  /** Use open(). */
  constructor(root: HTMLElement, pdf: OpenedPdf, leaves: Leaf[], options: Options, listeners: Listeners) {
    this.root = root;
    this.#pdf = pdf;
    this.document = pdf.document;
    this.pageCount = pdf.document.numPages;
    this.direction = options.direction ?? 'ltr';
    this.#leaves = leaves;
    this.#listeners = listeners;
    this.#failed = (error) => emit(listeners, 'error', error);
    const words = { ...WORDS, ...options.words };
    const links = new Links(pdf.document, (page) => this.goTo(page), words);
    const videos = new Videos(options.videos ?? [], root, words);
    this.#stop.push(() => videos.destroy());
    const overlay = { marks: (leaf: Leaf) => this.#marks.on(leaf), on: async (leaf: Leaf) => [...videos.on(leaf), ...await links.on(leaf).catch(() => [])] };
    this.#desk = {
      root, leaves, direction: this.direction,
      shelf: (holders) => {
        const shelf = new Shelf(pdf.document, leaves, holders, this.#failed, overlay);
        this.#shelves.add(shelf);
        return shelf;
      },
      turned: () => this.#turned(),
      zoomed: () => emit(listeners, 'zoom', this.zoom),
      beyond: () => emit(listeners, 'beyond', this.pageCount + 1),
    };
    const focusable = root.hasAttribute('tabindex');
    root.classList.add('fbk');
    if (!focusable) root.tabIndex = 0;
    this.#stop.push(() => {
      root.classList.remove('fbk', 'fbk-zoomed');
      if (!root.classList.length) root.removeAttribute('class');
      delete root.dataset.view;
      if (!focusable) root.removeAttribute('tabindex');
    });
    this.#view = this.#make(options.view ?? 'book', this.#indexOf(options.page ?? 1));
    this.#seen = this.pages.join();
    this.#zoom = new Zoom(this.#desk);
    this.#size = this.#measure();
    this.#observer = new ResizeObserver(() => this.#resized());
    this.#observer.observe(root);
    this.#stop.push(gestures(root, {
      mode: () => (this.#zoom.isOpen ? 'zoomed' : this.#view instanceof Scroll ? 'none' : 'pages'),
      box: () => (this.#view instanceof Scroll ? root.getBoundingClientRect() : (this.#view as Book | Single).box()),
      turnAt: (x) => { if (!(this.#view instanceof Scroll)) (this.#view as Book | Single).turnAt(x); },
      zoom: () => this.zoom,
      zoomTo: (scale, x, y) => this.#zoomTo(scale, x, y),
      move: (x, y) => this.#zoom.move(x, y),
      hover: (x, y) => { if (this.#view instanceof Book) this.#view.hover(x, y); },
      drag: (...way) => { if (this.#view instanceof Book) this.#view.drag(...way); },
      release: (...way) => { if (!(this.#view instanceof Scroll)) (this.#view as Book | Single).release(...way); },
    }));
    const keys = (event: KeyboardEvent): void => this.key(event);
    root.addEventListener('keydown', keys);
    this.#stop.push(() => root.removeEventListener('keydown', keys));
  }

  /** The pages that are seen, from 1. */
  get pages(): number[] {
    return pagesOf(this.#leaves, this.#view.open());
  }

  get view(): ViewName {
    return this.#view.name;
  }

  /** 1 when the pages fit. */
  get zoom(): number {
    return this.#view instanceof Scroll ? this.#view.zoom : this.#zoom.scale;
  }

  next(): void {
    this.#view.turn(1);
  }

  previous(): void {
    this.#view.turn(-1);
  }

  /** @param page from 1; numbers beyond the ends lead to the first or last page */
  goTo(page: number): void {
    this.#view.goTo(this.#indexOf(page));
    if (page > this.pageCount) emit(this.#listeners, 'beyond', page);
  }

  /** Colours places on the pages, instead of those before. */
  highlight(marks: Mark[]): void {
    this.#marks.found = marks;
    this.#recolour();
  }

  /** Turns to a place and moves it into sight. */
  reveal({ page, x, y, width, height }: Mark): void {
    const [across, down] = [x + width / 2, y + height / 2];
    const index = this.#leaves.findIndex((leaf) => leaf.page === page && (!leaf.half || (leaf.half === 'right') === across > 0.5));
    if (index < 0) return;
    this.#view.goTo(index);
    const share = this.#leaves[index]!.half ? across * 2 % 1 : across;
    if (this.#view instanceof Scroll) this.#view.show(index, share, down); else if (this.#zoom.isOpen) this.#zoom.show(index, share, down);
  }

  /**
   * Lets the reader choose words with the mouse, a finger or the keys, until
   * the returned function is called. Pages turn by other means meanwhile.
   *
   * @param words gives the lines of a page; by default as the PDF holds them
   */
  pick(onChoice: (choice: Choice | null) => void, words: (page: number) => Promise<Line[]> = (page) => this.lines(page)): () => void {
    this.#picker?.close();
    const picker = new Picker(this, words, (choice) => {
      this.#marks.chosen = choice?.marks ?? [];
      this.#recolour();
      onChoice(choice);
    });
    this.#picker = picker;
    return () => picker.close();
  }

  /** Another way of reading, at the same place. */
  setView(name: ViewName): void {
    if (name === this.view) return;
    this.#zoom.close();
    const index = this.#view.open()[0]!;
    this.#view.destroy();
    this.#view = this.#make(name, index);
    emit(this.#listeners, 'view', name);
    this.#turned();
  }

  /** @param zoom from 1, where the pages fit, to 4 */
  setZoom(zoom: number): void {
    this.#zoomTo(zoom <= 1 ? 0 : zoom);
  }

  zoomIn(): void {
    this.setZoom(this.zoom * STEP);
  }

  zoomOut(): void {
    this.setZoom(this.zoom / STEP < 1.05 ? 1 : this.zoom / STEP);
  }

  /** @returns a function that stops listening */
  on<K extends keyof Events>(name: K, listener: (value: Events[K]) => void): () => void {
    const all = this.#listeners.get(name) ?? new Set();
    this.#listeners.set(name, all.add(listener));
    return () => { all.delete(listener); };
  }

  /** Width divided by height of a page. */
  ratio(page: number): number {
    const leaf = this.#leaves[this.#indexOf(page)]!;
    return leaf.width * (leaf.half ? 2 : 1) / leaf.height;
  }

  /** The text of a page as the PDF holds it, a line at a time. */
  async text(page: number): Promise<string> {
    const { items } = await (await this.document.getPage(page)).getTextContent();
    return items.map((item) => ('str' in item ? item.str + (item.hasEOL ? '\n' : '') : '')).join('');
  }

  /** The words of a page and their places, as the PDF holds them. */
  async lines(page: number): Promise<Line[]> {
    const found = await this.document.getPage(page);
    return linesOf(await found.getTextContent(), found.getViewport({ scale: 1 }), found.userUnit);
  }

  /**
   * Draws small pages, when asked to, into the given elements: one for each
   * page. Close it when they are no longer needed.
   */
  previews(holders: HTMLElement[]): Shelf {
    const whole = holders.map((_, i): Leaf => ({ page: i + 1, half: null, width: this.ratio(i + 1), height: 1 }));
    return new Shelf(this.document, whole, holders, this.#failed);
  }

  /** Leaves the element as it was. */
  async destroy(): Promise<void> {
    if (this.#closed) return;
    this.#closed = true;
    this.#picker?.close();
    this.#listeners.clear();
    this.#observer.disconnect();
    this.#zoom.destroy();
    this.#view.destroy();
    for (const stop of this.#stop) stop();
    await this.#pdf.close();
  }

  #recolour(): void {
    for (const shelf of this.#shelves) if (shelf.isClosed) this.#shelves.delete(shelf); else shelf.refresh();
  }

  #make(name: ViewName, index: number): View {
    this.root.dataset.view = name;
    return new { book: Book, single: Single, scroll: Scroll }[name](this.#desk, index);
  }

  #indexOf(page: number): number {
    const wanted = clamp(Math.round(page) || 1, 1, this.pageCount);
    return this.#leaves.findIndex((leaf) => leaf.page === wanted);
  }

  /** Views call this while they are being made as well, when there is nothing to tell yet. */
  #turned(): void {
    if (!this.#seen || this.#closed) return;
    this.#zoom?.turned();
    const { pages } = this;
    if (pages.join() === this.#seen) return;
    this.#seen = pages.join();
    emit(this.#listeners, 'pages', pages);
  }

  #measure(): string {
    return `${this.root.clientWidth} ${this.root.clientHeight}`;
  }

  #resized(): void {
    const size = this.#measure();
    // Nothing to do while the element is hidden.
    if (size === this.#size || !this.root.clientWidth || !this.root.clientHeight) return;
    this.#size = size;
    this.#view.resize();
    this.#zoom.resize();
  }

  /** A scale of 0 goes back to where the pages fit. */
  #zoomTo(scale: number, x?: number, y?: number): void {
    if (this.#view instanceof Scroll) {
      const { left, top } = this.root.getBoundingClientRect();
      this.#view.zoomAt(scale, x === undefined ? x : x - left, y === undefined ? y : y - top);
    } else if (scale === 0) {
      this.#zoom.close();
    } else if (this.#zoom.isOpen) {
      this.#zoom.to(scale, x, y);
    } else {
      this.#zoom.start(this.#view as Book | Single, scale, x, y);
    }
  }

  /** Does what a key stands for. For keys that are pressed beside the book, such as on a button of yours. */
  key(event: KeyboardEvent): void {
    if (event.defaultPrevented || event.ctrlKey || event.metaKey || event.altKey) return;
    const target = event.target as Element;
    if (target.closest('input, textarea, select, [contenteditable]')) return;
    const view = this.#view;
    const zoomed = this.#zoom.isOpen;
    const move = (x: number, y: number) => (view instanceof Scroll ? () => view.move(-x, -y) : zoomed && (() => this.#zoom.move(x, y)));
    const rtl = this.direction === 'rtl';
    // Pages that are wider than the view move sideways before they turn.
    const wide = view instanceof Scroll && this.zoom > 1;
    const page = view instanceof Scroll ? view.step : 0;
    const down = page ? move(0, -page) : () => this.next();
    const up = page ? move(0, page) : () => this.previous();
    const actions: Record<string, (() => void) | false> = {
      ArrowRight: wide ? move(-LINE, 0) : () => (rtl ? this.previous() : this.next()),
      ArrowLeft: wide ? move(LINE, 0) : () => (rtl ? this.next() : this.previous()),
      ArrowDown: move(0, -LINE),
      ArrowUp: move(0, LINE),
      PageDown: down,
      PageUp: up,
      // On a button or link this key presses it.
      ' ': !target.closest('a, button') && (event.shiftKey ? up : down),
      Home: () => this.goTo(1),
      End: () => this.goTo(this.pageCount),
      '+': () => this.zoomIn(),
      '=': () => this.zoomIn(),
      '-': () => this.zoomOut(),
      0: () => this.setZoom(1),
      Escape: this.zoom > 1 && (() => this.setZoom(1)),
    };
    const action = Object.hasOwn(actions, event.key) && actions[event.key];
    if (!action) return;
    event.preventDefault();
    action();
  }
}
