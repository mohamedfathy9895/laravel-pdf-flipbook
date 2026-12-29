import { button, Drop, follow, make, newId, relabel } from './dom.ts';
import { FormDialog, type FormOptions } from './form.ts';
import { localeFor } from './locales/index.ts';
import type { Strings } from './locales/strings.ts';
import { firstNumber } from './numbers.ts';
import type { Mark } from './marks.ts';
import { PrintDialog } from './printer.ts';
import { QuoteBar, type MakeQuote } from './quoting.ts';
import { ReadingDialog, type Passage } from './reading.ts';
import { searchIn, SearchPanel, type Search } from './search.ts';
import { ShareDialog, type ShareOptions } from './share.ts';
import { Sidebar, type Contents } from './sidebar.ts';
import type { FlipbookError } from './source.ts';
import type { Line } from './text.ts';
import type { ViewName } from './view.ts';
import { open, type Options, type Viewer } from './viewer.ts';

export type { Contents };

export interface ReaderOptions extends Omit<Options, 'signal' | 'words'> {
  /** Of the document. */
  title?: string;
  /** Of the buttons and messages, such as "ar". By default that of the site. */
  language?: string;
  /** Replaces some of the texts. */
  strings?: Partial<Strings>;
  /** "auto" (default) follows the device; "light", "dark", or a theme of your own. */
  theme?: string;
  /** Shown at the beginning of the bar. */
  brand?: { name: string; logo?: string; href?: string; newWindow?: boolean } | null;
  /** Table of contents. By default the one in the PDF. */
  contents?: Contents[];
  /** The text of a page, for screen readers. By default the one in the PDF. */
  text?: (page: number) => Promise<string>;
  /** Whether readers are offered to print. */
  print?: boolean;
  /** Whether readers are offered the PDF, or another address to download from. Hiding the button does not protect it. */
  download?: boolean | string;
  /** Whether readers are offered a link to share, and which. */
  share?: boolean | ShareOptions;
  /** False leaves out the bar with the controls. Turning pages, zooming and the keys still work. */
  bar?: boolean;
  /** False leaves out the contents and the small pictures of the pages. */
  sidebar?: boolean;
  /** Whether readers can search, or a function that does it. By default it looks through the text in the PDF. */
  search?: boolean | Search;
  /** Whether readers can choose words to copy, or a function that gives the lines of a page. By default those in the PDF. */
  words?: boolean | ((page: number) => Promise<Line[]>);
  /** Makes a link to words that the reader chose. Without it they can only be copied. */
  quote?: MakeQuote;
  /** Gives the article to which a page belongs as plain text. Without it this is not offered. */
  passage?: (page: number) => Promise<Passage>;
  /** Places that are coloured from the beginning. The first one is moved into sight. */
  marks?: Mark[];
  /** Something to tell the reader at the beginning. */
  notice?: string;
  /** A name for the document in this browser, under which it remembers the page. Without it nothing is remembered. */
  resume?: string;
  /** Questions to the reader. */
  form?: FormOptions;
  /** Told what the reader does, besides turning pages. */
  onAction?: OnAction;
}

/** `name` says more: the words that were looked for, or the network that something was shared on ("copy", "qr" and "device" stand for the other ways). */
export type OnAction = (kind: 'search' | 'share' | 'quote' | 'download' | 'print', name: string) => void;

const VIEWS: ViewName[] = ['book', 'single', 'scroll'];
/** Pages that fly past are not read out. */
const REST = 400;

/** What this browser remembers under a name. Browsers may refuse to remember anything. */
function stored(name: string, value?: string): string | null {
  try {
    if (value !== undefined) localStorage.setItem(name, value);
    return localStorage.getItem(name);
  } catch {
    return null;
  }
}

/** Shows a PDF with everything a reader needs around it. The element must have a height. */
export function read(root: HTMLElement, options: ReaderOptions): Reader {
  return new Reader(root, options);
}

export class Reader {
  /**
   * The open book. Waits for as long as the book cannot be opened, which the
   * reader is told, with a button to try again.
   */
  readonly ready: Promise<Viewer>;
  /** Null until the book is open. */
  viewer: Viewer | null = null;
  readonly #options: ReaderOptions;
  readonly #strings: Strings;
  readonly #shell: HTMLElement;
  readonly #stage: HTMLElement;
  readonly #notice: HTMLElement;
  readonly #live: HTMLElement;
  readonly #text: HTMLElement;
  readonly #closed = new AbortController();
  #opened!: (viewer: Viewer) => void;
  #controls: { bar: HTMLElement; sidebar: Sidebar; search: SearchPanel | null; printer: PrintDialog; share: ShareDialog | null } | null = null;
  readonly #timers = new Map<string, ReturnType<typeof setTimeout>>();

  /** Use read(). */
  constructor(root: HTMLElement, options: ReaderOptions) {
    this.#options = options;
    const site = root.closest<HTMLElement>('[lang]')?.lang ?? '';
    const { name, strings } = localeFor(options.language ?? site);
    this.#strings = { ...strings, ...options.strings, errors: { ...strings.errors, ...options.strings?.errors } };
    this.#stage = make('div', { class: 'fbk-stand', role: 'region', 'aria-label': options.title ?? this.#strings.document });
    this.#notice = make('div', { class: 'fbk-notice', role: 'status' });
    this.#live = make('div', { class: 'fbk-unseen', 'aria-live': 'polite' });
    this.#text = make('section', { class: 'fbk-unseen', 'aria-label': this.#strings.text });
    this.#shell = make('div', { class: 'fbk-reader', lang: name, dir: this.#strings.direction },
      make('div', { class: 'fbk-body' }, make('div', { class: 'fbk-place' }, this.#stage, this.#notice)), this.#text, this.#live);
    root.append(this.#shell);
    follow(this.#shell, options.theme ?? 'auto', this.#closed.signal);
    this.ready = new Promise((resolve) => { this.#opened = resolve; });
    void this.#open();
  }

  /** Leaves the element as it was. */
  async destroy(): Promise<void> {
    if (this.#closed.signal.aborted) return;
    this.#closed.abort();
    for (const timer of this.#timers.values()) clearTimeout(timer);
    this.#controls?.sidebar.destroy();
    this.#controls?.search?.destroy();
    this.#controls?.printer.destroy();
    if (document.fullscreenElement === this.#shell) await document.exitFullscreen().catch(() => undefined);
    this.#shell.remove();
    await this.viewer?.destroy();
  }

  async #open(): Promise<void> {
    this.#say(this.#strings.loading);
    const { signal } = this.#closed;
    try {
      const viewer = await open(this.#stage, { ...this.#options, words: this.#strings, signal });
      if (signal.aborted) return void viewer.destroy();
      this.#say('');
      this.viewer = viewer;
      this.#furnish(viewer);
      this.#opened(viewer);
    } catch (error) {
      if (!signal.aborted) this.#fail(error, () => void this.#open());
    }
  }

  /** Over the book, for things that the reader should know. */
  #say(text: string, ...more: Node[]): void {
    this.#notice.replaceChildren(...(text ? [make('span', {}, text), ...more] : []));
  }

  #fail(error: unknown, again?: () => void): void {
    const { errors, retry, close } = this.#strings;
    const code = (error as FlipbookError).code as keyof Strings['errors'];
    const text = typeof code === 'string' && Object.hasOwn(errors, code) ? errors[code] : errors.other;
    this.#say(text, again ? button(retry, again) : button(close, () => this.#say('')));
  }

  /** Everything that needs the open book. */
  #furnish(viewer: Viewer): void {
    const strings = this.#strings;
    const options = this.#options;
    const { signal } = this.#closed;
    const shell = this.#shell;
    const narrow = (): boolean => shell.clientWidth < 720;
    const toBook = (): void => this.#stage.focus({ preventScroll: true });

    const did: OnAction = (kind, name) => options.onAction?.(kind, name);

    const opener = button(strings.sidebar, () => undefined, 'sidebar');
    const sidebar = new Sidebar(viewer, opener, strings, options.contents, () => {
      if (!narrow()) return;
      sidebar.drop.set(false);
      toBook();
    });
    const finder = button(strings.search, () => undefined, 'search');
    const search = options.search === false ? null
      : new SearchPanel(viewer, finder, strings, typeof options.search === 'function' ? options.search : searchIn(viewer), (query) => did('search', query), () => {
        if (!narrow()) return;
        search!.drop.set(false);
        toBook();
      });
    // One of them at a time beside the book.
    opener.addEventListener('click', () => { if (sidebar.drop.isOpen) search?.drop.set(false); });
    const find = (): void => { if (search!.drop.isOpen) sidebar.drop.set(false); };
    finder.addEventListener('click', find);
    const printer = new PrintDialog(viewer, strings, () => did('print', ''));

    // They point the way the pages lie, whatever the language of the buttons.
    const rtl = viewer.direction === 'rtl';
    const previous = button(strings.previous, () => viewer.previous(), rtl ? 'next' : 'previous');
    const next = button(strings.next, () => viewer.next(), rtl ? 'previous' : 'next');
    const input = make('input', { type: 'text', inputmode: 'numeric', autocomplete: 'off', 'aria-label': strings.page, dir: 'ltr' });
    const total = make('span', {}, strings.of(viewer.pageCount));
    const pager = make('form', { class: 'fbk-pager', dir: viewer.direction }, previous, make('span', { class: 'fbk-where', dir: strings.direction }, input, total), next);
    const number = (): void => {
      const { pages } = viewer;
      input.value = pages.length > 1 ? `${pages[0]}-${pages.at(-1)}` : String(pages[0]);
    };
    pager.addEventListener('submit', (event) => {
      event.preventDefault();
      const page = firstNumber(input.value);
      if (page !== null) viewer.goTo(page);
      number();
      input.select();
    });
    input.addEventListener('focus', () => input.select());
    input.addEventListener('blur', number);

    const zoomButtons = (): HTMLButtonElement[] => [button(strings.zoomOut, () => viewer.zoomOut(), 'zoomOut'), button(strings.zoomIn, () => viewer.zoomIn(), 'zoomIn')];
    const zooms = [zoomButtons(), zoomButtons()] as const;
    const fit = button(strings.fit, () => { viewer.setZoom(1); toBook(); });
    fit.classList.add('fbk-fit');
    this.#notice.before(fit);

    const form = options.form ? this.#ask(viewer, options.form) : null;

    const more = button(strings.more, () => undefined, 'more');
    const group = newId();
    const views = VIEWS.map((name) => {
      const radio = make('input', { type: 'radio', name: group, value: name });
      radio.addEventListener('change', () => viewer.setView(name));
      return radio;
    });
    const share = options.share === false ? null
      : new ShareDialog(viewer, strings, typeof options.share === 'object' ? options.share : {}, options.title ?? strings.document, (way) => did('share', way));
    const menu = make('div', { class: 'fbk-menu' },
      make('div', { class: 'fbk-zooms' }, ...zooms[1]),
      make('fieldset', {}, make('legend', {}, strings.view), ...views.map((radio) => make('label', {}, radio, strings[radio.value as ViewName]))));
    const drop = new Drop(more, menu);
    const sharer = share && button(strings.share, () => share.open(), 'share');
    if (share) {
      sharer!.classList.add('fbk-wide');
      // Narrow screens have room for one of them only: see reader.css.
      const entry = button(`${strings.share}…`, () => { drop.set(false); share.open(); });
      entry.classList.add('fbk-narrow');
      menu.append(entry);
    }
    if (search) {
      finder.classList.add('fbk-wide');
      const entry = button(`${strings.search}…`, () => { drop.set(false); search.drop.set(true); find(); });
      entry.classList.add('fbk-narrow');
      menu.append(entry);
    }
    const quoting = options.words === false ? null
      : new QuoteBar(viewer, strings, typeof options.words === 'function' ? options.words : undefined, share, options.quote, () => did('quote', ''));
    if (quoting) {
      menu.append(button(strings.pick, () => { drop.set(false); quoting.open(); }));
      this.#notice.before(quoting.element);
    }
    if (options.passage) {
      const reading = new ReadingDialog(viewer, strings, options.passage);
      menu.append(button(strings.readText, () => { drop.set(false); void reading.open(); }));
      shell.append(reading.element);
    }
    if (options.print !== false) menu.append(button(strings.print, () => { drop.set(false); printer.open(); }));
    if (options.download !== false) menu.append(this.#download(form, () => { drop.set(false); did('download', ''); }));
    document.addEventListener('pointerdown', (event) => {
      if (!event.composedPath().some((part) => part === menu || part === more)) drop.set(false);
    }, { signal });
    menu.addEventListener('focusout', ({ relatedTarget }) => {
      if (relatedTarget && relatedTarget !== more && !menu.contains(relatedTarget as Node)) drop.set(false);
    });

    const bar = make('div', { class: 'fbk-bar', role: 'group', 'aria-label': strings.controls },
      make('div', { class: 'fbk-side' }, ...(options.sidebar === false ? [] : [opener]), ...(search ? [finder] : []), ...this.#brand()), pager,
      make('div', { class: 'fbk-side fbk-end' }, make('div', { class: 'fbk-zooms' }, ...zooms[0]), ...(sharer ? [sharer] : []), this.#fullScreen(), more, menu));
    if (options.bar !== false) shell.prepend(bar);
    shell.querySelector('.fbk-body')!.prepend(sidebar.element, ...(search ? [search.element] : []));
    shell.append(printer.element, ...(share ? [share.element] : []));
    this.#controls = { bar, sidebar, search, printer, share };

    const pages = (): void => {
      number();
      const seen = viewer.pages;
      // Not "disabled", which would take the focus away from the button.
      previous.setAttribute('aria-disabled', String(seen[0] === 1));
      // After the last page a form may still be waiting.
      next.setAttribute('aria-disabled', String(seen.at(-1) === viewer.pageCount && !(form?.when === 'page' && !form.isDone)));
      sidebar.mark(seen);
      this.#read(viewer, false);
    };
    const view = (): void => {
      shell.dataset.view = viewer.view;
      for (const radio of views) radio.checked = radio.value === viewer.view;
    };
    const zoom = (): void => {
      fit.hidden = viewer.zoom <= 1;
      for (const [out, larger] of zooms) {
        out!.setAttribute('aria-disabled', String(viewer.zoom <= 1));
        larger!.setAttribute('aria-disabled', String(viewer.zoom >= 4));
      }
    };
    viewer.on('pages', () => { pages(); this.#read(viewer, true); this.#remember(viewer); });
    form?.element.addEventListener('close', pages);
    viewer.on('view', view);
    viewer.on('zoom', () => {
      zoom();
      this.#later('zoom', () => { this.#live.textContent = strings.nowZoom(Math.round(viewer.zoom * 100)); });
    });
    viewer.on('stall', (stalled) => this.#say(stalled ? strings.stalled : ''));
    viewer.on('error', (error) => this.#fail(error));
    pages();
    view();
    zoom();
    this.#begin(viewer);
    if (form && !form.isDone && (form.when === 'open' || (form.when === 'page' && Math.max(options.page ?? 1, ...viewer.pages) > (options.form!.page ?? viewer.pageCount)))) form.open();
    // So that it is read out in the right language. Empty means not known.
    this.#text.lang = '';
    viewer.document.getMetadata().then(({ info }) => { this.#text.lang = String((info as { Language?: string | null }).Language ?? ''); }).catch(() => undefined);
    // The keys of the book also work on the buttons around it.
    shell.addEventListener('keydown', (event) => {
      if (![sidebar.element, search?.element, menu].some((part) => part?.contains(event.target as Node))) viewer.key(event);
    });
  }

  /** What the reader should see or know when the book opens. */
  #begin(viewer: Viewer): void {
    const { marks = [], notice, resume } = this.#options;
    const { close, resume: before, resumeGo } = this.#strings;
    if (marks.length) {
      viewer.highlight(marks);
      viewer.reveal(marks[0]!);
    }
    const page = resume && viewer.pages[0] === 1 ? Number(stored(resume)) : 0;
    const done = button(close, () => { this.#say(''); }, 'close');
    if (notice) this.#say(notice, done);
    else if (page > 1 && page <= viewer.pageCount && Number.isInteger(page)) {
      this.#say(before(page), button(resumeGo, () => { viewer.goTo(page); this.#stage.focus({ preventScroll: true }); }), done);
      // Whoever turns the pages has decided.
      const stop = viewer.on('pages', () => { stop(); this.#say(''); });
    }
  }

  #remember(viewer: Viewer): void {
    const { resume } = this.#options;
    if (resume) stored(resume, String(viewer.pages[0]));
  }

  #brand(): Node[] {
    const { brand } = this.#options;
    if (!brand) return [];
    const inside = brand.logo ? make('img', { src: brand.logo, alt: brand.name }) : brand.name;
    return [brand.href ? make('a', { class: 'fbk-brand', href: brand.href, ...(brand.newWindow && { target: '_blank', rel: 'noopener', 'aria-label': `${brand.name} (${this.#strings.newWindow})` }) }, inside) : make('span', { class: 'fbk-brand' }, inside)];
  }

  /** Asks when the time has come. */
  #ask(viewer: Viewer, options: FormOptions): FormDialog {
    const last = options.page ?? viewer.pageCount;
    const dialog = new FormDialog(options, this.#strings, () => {
      if (options.required && options.when === 'page' && viewer.pages.some((page) => page > last)) viewer.goTo(last);
      this.#stage.focus({ preventScroll: true });
    });
    this.#shell.append(dialog.element);
    if (options.when !== 'page') return dialog;
    const ask = (): void => { if (!dialog.isDone) dialog.open(); };
    viewer.on('beyond', ask);
    viewer.on('pages', (pages) => { if (pages.some((page) => page > last)) ask(); });
    // The site gives out no more than these pages, which nothing else tells.
    if (viewer.pageCount <= last) {
      const on = button(options.button, ask);
      on.classList.add('fbk-fit', 'fbk-on');
      const show = (): void => { on.hidden = dialog.isDone || !viewer.pages.includes(viewer.pageCount) || viewer.zoom > 1; };
      viewer.on('pages', show);
      viewer.on('zoom', show);
      dialog.element.addEventListener('close', show);
      show();
      this.#notice.before(on);
    }
    return dialog;
  }

  #download(form: FormDialog | null, done: () => void): HTMLElement {
    const { download, pdf } = this.#options;
    const address = typeof download === 'string' ? download : typeof pdf === 'string' ? pdf : null;
    const link = (href: string): HTMLAnchorElement => make('a', { class: 'fbk-button', href, download: true }, this.#strings.download);
    if (address !== null) {
      const made = link(address);
      made.addEventListener('click', (event) => {
        if (form?.when === 'download' && !form.isDone) {
          event.preventDefault();
          form.open(() => made.click());
        } else done();
      });
      return made;
    }
    const ask = pdf as Exclude<Options['pdf'], string>;
    const start = (): void => {
      if (form?.when === 'download' && !form.isDone) return form.open(start);
      done();
      // Asked for only now, as the link may run out.
      ask().then(({ url }) => { Object.assign(link(url), { target: '_blank', rel: 'noopener' }).click(); }).catch((error: unknown) => this.#fail(error));
    };
    return button(this.#strings.download, start);
  }

  #fullScreen(): HTMLButtonElement {
    const shell = this.#shell;
    const { signal } = this.#closed;
    const { fullScreen, leaveFullScreen } = this.#strings;
    const isFull = (): boolean => document.fullscreenElement === shell || shell.classList.contains('fbk-full');
    const show = (): void => relabel(made, isFull() ? leaveFullScreen : fullScreen, isFull() ? 'leaveFullScreen' : 'fullScreen');
    // iPhones have no full screen for this: there the book fills the window.
    const fill = (full: boolean): void => { shell.classList.toggle('fbk-full', full); show(); };
    const made = button(fullScreen, () => {
      if (shell.classList.contains('fbk-full')) fill(false);
      else if (isFull()) void document.exitFullscreen();
      else if (document.fullscreenEnabled) shell.requestFullscreen().catch(() => fill(true));
      else fill(true);
    }, 'fullScreen');
    document.addEventListener('fullscreenchange', show, { signal });
    shell.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && !event.defaultPrevented && shell.classList.contains('fbk-full') && !(this.viewer && this.viewer.zoom > 1)) {
        event.preventDefault();
        fill(false);
      }
    });
    return made;
  }

  /** Once nothing of this kind has happened for a moment. */
  #later(kind: string, work: () => void): void {
    clearTimeout(this.#timers.get(kind));
    this.#timers.set(kind, setTimeout(work, REST));
  }

  /** Puts the text of the open pages where screen readers find it. */
  #read(viewer: Viewer, aloud: boolean): void {
    this.#later('pages', async () => {
      const { pages } = viewer;
      if (aloud) this.#live.textContent = this.#strings.nowPages(pages, viewer.pageCount);
      const texts = await Promise.all(pages.map((page) => (this.#options.text ?? viewer.text.bind(viewer))(page).catch(() => '')));
      if (this.#closed.signal.aborted || viewer.pages.join() !== pages.join()) return;
      this.#text.replaceChildren(...pages.flatMap((page, i) => [
        make('h2', {}, this.#strings.pageNumber(page)),
        ...(texts[i]!.trim() ? texts[i]!.split(/\n+/).map((line) => make('p', { dir: 'auto' }, line)) : [make('p', {}, this.#strings.noText)]),
      ]));
    });
  }
}
