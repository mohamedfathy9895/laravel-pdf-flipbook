import { button, make, newId } from './dom.ts';
import type { Strings } from './locales/strings.ts';
import type { Viewer } from './viewer.ts';

/** An article, or a page, as text without its layout. */
export interface Passage {
  title?: string | null;
  author?: string | null;
  /** The kind of each part, "heading" or "text", and its words. Null when the text of the page cannot be read. */
  pages: { page: number; parts: [string, string][] | null }[];
}

const SIZES = [16, 18, 20, 24, 28, 34];

/** Shows the text alone, in letters of any size. */
export class ReadingDialog {
  readonly element: HTMLDialogElement;
  readonly #viewer: Viewer;
  readonly #strings: Strings;
  readonly #ask: (page: number) => Promise<Passage>;
  readonly #text = make('article', { class: 'fbk-passage' });
  readonly #title: HTMLElement;
  readonly #sizes: HTMLButtonElement[];
  #size = 1;
  #round = 0;

  constructor(viewer: Viewer, strings: Strings, ask: (page: number) => Promise<Passage>) {
    this.#viewer = viewer;
    this.#strings = strings;
    this.#ask = ask;
    const heading = newId();
    this.#title = make('h2', { id: heading, dir: 'auto' }, strings.readText);
    this.#sizes = [button(strings.smaller, () => this.#resize(-1), 'smaller'), button(strings.larger, () => this.#resize(1), 'larger')];
    // The keys scroll what has the focus.
    this.#text.tabIndex = 0;
    this.#text.setAttribute('aria-labelledby', heading);
    this.element = make('dialog', { class: 'fbk-dialog fbk-reading', 'aria-labelledby': heading },
      make('div', { class: 'fbk-head' }, this.#title, ...this.#sizes, button(strings.close, () => this.element.close(), 'close')), this.#text);
    this.element.addEventListener('keydown', (event) => event.stopPropagation());
    this.#resize(0);
  }

  async open(): Promise<void> {
    const round = ++this.#round;
    const { loading, readText, errors, noText, pageNumber } = this.#strings;
    this.#title.textContent = readText;
    this.#text.replaceChildren(make('p', { role: 'status' }, loading));
    this.element.showModal();
    this.#text.focus();
    let children: Node[];
    try {
      const { title, author, pages } = await this.#ask(this.#viewer.pages[0]!);
      if (round !== this.#round) return;
      if (title) this.#title.textContent = title;
      children = [...(author ? [make('p', { class: 'fbk-author', dir: 'auto' }, author)] : []), ...pages.flatMap(({ page, parts }) => [
        button(pageNumber(page), () => { this.element.close(); this.#viewer.goTo(page); }),
        ...(parts?.length ? parts.map(([kind, text]) => make(kind === 'heading' ? 'h3' : 'p', { dir: 'auto' }, text)) : [make('p', { class: 'fbk-none' }, noText)]),
      ])];
    } catch {
      if (round !== this.#round) return;
      children = [make('p', { role: 'status' }, errors.network)];
    }
    this.#text.replaceChildren(...children);
    this.#text.scrollTop = 0;
  }

  #resize(step: number): void {
    this.#size = Math.max(0, Math.min(SIZES.length - 1, this.#size + step));
    this.#text.style.setProperty('font-size', `${SIZES[this.#size]}px`);
    this.#sizes[0]!.setAttribute('aria-disabled', String(this.#size === 0));
    this.#sizes[1]!.setAttribute('aria-disabled', String(this.#size === SIZES.length - 1));
  }
}
