import { copy } from './copy.ts';
import { button, make, newId } from './dom.ts';
import type { Strings } from './locales/strings.ts';
import { networks } from './networks/index.ts';
import type { Quote } from './quoting.ts';
import { qrPicture, saveQr } from './qr.ts';
import type { Viewer } from './viewer.ts';

export interface ShareOptions {
  /** The link. By default the address of the site's page. */
  url?: string;
  /** What is sent with the link. By default the title of the document. */
  text?: string;
  /** Adds a page to the link. By default as "?page=5". */
  at?: (url: string, page: number) => string;
  /** Asks the server for a shorter link: null stands for the whole document. Without it none is offered. */
  short?: (page: number | null) => Promise<string>;
  /** Which networks are offered, and in which order. By default all in src/networks. */
  networks?: string[];
}

/** Offers the link to copy, as a QR code, and to send through other sites. */
export class ShareDialog {
  readonly element: HTMLDialogElement;
  readonly #viewer: Viewer;
  readonly #strings: Strings;
  readonly #options: ShareOptions;
  readonly #text: string;
  readonly #onShare: (way: string) => void;
  readonly #field: HTMLInputElement;
  readonly #paged: HTMLInputElement;
  readonly #page = make('span');
  readonly #quoted = make('blockquote', { dir: 'auto' });
  #quote: Quote | null = null;
  readonly #short: HTMLInputElement;
  readonly #status: HTMLElement;
  readonly #code = make('div', { class: 'fbk-qr' });
  readonly #links: [HTMLAnchorElement, (url: string, text: string) => string][];
  /** Short links that the server gave. */
  readonly #known = new Map<number | null, string>();

  /** @param onShare told which way the reader chose */
  constructor(viewer: Viewer, strings: Strings, options: ShareOptions, title: string, onShare: (way: string) => void) {
    this.#onShare = onShare;
    this.#viewer = viewer;
    this.#strings = strings;
    this.#options = options;
    this.#text = options.text ?? title;
    const heading = newId();
    this.#field = make('input', { type: 'text', readonly: true, dir: 'ltr', 'aria-label': strings.shareLink });
    this.#status = make('p', { role: 'status' });
    this.#paged = make('input', { type: 'checkbox' });
    this.#short = make('input', { type: 'checkbox' });
    for (const box of [this.#paged, this.#short]) box.addEventListener('change', () => void this.#show());
    this.#links = (options.networks ?? Object.keys(networks)).flatMap((key) => {
      const network = Object.hasOwn(networks, key) ? networks[key]! : null;
      if (!network) return [];
      const name = typeof network.name === 'string' ? network.name : network.name(strings);
      const site = network !== networks['email'];
      const link = make('a', { class: 'fbk-button', ...(site ? { target: '_blank', rel: 'noopener', 'aria-label': `${name} (${strings.newWindow})` } : {}) }, name);
      link.addEventListener('click', () => onShare(key));
      return [[link, network.address]];
    });
    // Phones, and some computers, have their own list of programs.
    const others = 'share' in navigator ? [make('li', {}, button(strings.shareOthers, () => { onShare('device'); navigator.share({ url: this.#field.value, title: this.#text, ...(this.#quote ? { text: `“${this.#quote.text}”` } : {}) }).catch(() => undefined); }))] : [];
    this.element = make('dialog', { class: 'fbk-dialog fbk-share', 'aria-labelledby': heading },
      make('div', { class: 'fbk-head' }, make('h2', { id: heading }, strings.share), button(strings.close, () => this.element.close(), 'close')),
      this.#quoted, make('div', { class: 'fbk-copy' }, this.#field, button(strings.copy, () => void this.#copy())),
      make('div', { class: 'fbk-choices' }, make('label', {}, this.#paged, this.#page),
        ...(options.short ? [make('label', {}, this.#short, strings.shareShort)] : [])),
      this.#status,
      make('ul', {}, ...this.#links.map(([link]) => make('li', {}, link)), ...others),
      this.#code,
      button(strings.qrSave, () => { onShare('qr'); saveQr(this.#field.value, this.#text).catch(() => this.#say(strings.errors.other)); }));
    this.element.querySelector('.fbk-copy button')!.classList.add('fbk-main');
    // The keys of the book must not work behind it.
    this.element.addEventListener('keydown', (event) => event.stopPropagation());
  }

  /** @param quote shares these words instead of a page */
  open(quote: Quote | null = null): void {
    this.#quote = quote;
    this.#quoted.textContent = quote ? `“${quote.text}”` : '';
    this.#quoted.hidden = !quote;
    this.#paged.parentElement!.hidden = quote !== null;
    if (this.#options.short) this.#short.parentElement!.hidden = quote !== null && !quote.short;
    const page = this.#viewer.pages[0]!;
    this.#page.textContent = this.#strings.shareAt(page);
    this.#paged.value = String(page);
    this.#paged.checked = false;
    this.#say('');
    void this.#show();
    this.element.showModal();
    this.#field.select();
  }

  #say(text: string): void {
    this.#status.textContent = text;
  }

  async #copy(): Promise<void> {
    try {
      await copy(this.#field);
      this.#say(this.#strings.copied);
      this.#onShare('copy');
    } catch {
      this.#say(this.#strings.copyFailed);
    }
  }

  async #show(): Promise<void> {
    if (this.#quote) {
      this.#say('');
      this.#set(this.#short.checked && this.#quote.short ? this.#quote.short : this.#quote.url);
      return;
    }
    const page = this.#paged.checked ? Number(this.#paged.value) : null;
    this.#set(this.#long(page));
    this.#say('');
    if (!this.#short.checked) return;
    const now = (): boolean => this.#short.checked && page === (this.#paged.checked ? Number(this.#paged.value) : null);
    try {
      const link = this.#known.get(page) ?? await this.#options.short!(page);
      this.#known.set(page, link);
      if (now()) this.#set(link);
    } catch {
      if (!now()) return;
      this.#short.checked = false;
      this.#say(this.#strings.shortFailed);
    }
  }

  #long(page: number | null): string {
    const { url = location.href, at } = this.#options;
    const address = new URL(url, location.href);
    address.hash = '';
    if (this.#options.url === undefined) address.searchParams.delete('page');
    if (page === null) return address.href;
    if (at) return at(address.href, page);
    address.searchParams.set('page', String(page));
    return address.href;
  }

  #set(url: string): void {
    this.#field.value = url;
    const text = this.#quote ? `“${this.#quote.text}” ${this.#text}` : this.#text;
    for (const [link, address] of this.#links) link.href = address(url, text);
    this.#code.replaceChildren(qrPicture(url));
  }
}
