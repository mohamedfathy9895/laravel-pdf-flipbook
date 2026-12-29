import { copyText } from './copy.ts';
import { button, make } from './dom.ts';
import type { Strings } from './locales/strings.ts';
import type { Choice } from './picker.ts';
import type { ShareDialog } from './share.ts';
import type { Line } from './text.ts';
import type { Viewer } from './viewer.ts';

/** What the server made of a choice: its own words, and links that lead to them. */
export interface Quote { text: string; url: string; short?: string }
export type MakeQuote = (choice: { page: number; first: number; last: number }) => Promise<Quote>;

/** The most words of a quote that is shared. */
const MOST = 100;

/** Over the book while words are chosen: what can be done with them. */
export class QuoteBar {
  readonly element: HTMLElement;
  readonly #viewer: Viewer;
  readonly #strings: Strings;
  readonly #words: ((page: number) => Promise<Line[]>) | undefined;
  readonly #status = make('p', { role: 'status' });
  readonly #buttons: HTMLButtonElement[];
  readonly #onQuote: () => void;
  #stop: (() => void) | null = null;
  #choice: Choice | null = null;

  constructor(viewer: Viewer, strings: Strings, words: ((page: number) => Promise<Line[]>) | undefined, share: ShareDialog | null, quote: MakeQuote | undefined, onQuote: () => void) {
    this.#onQuote = onQuote;
    this.#viewer = viewer;
    this.#strings = strings;
    this.#words = words;
    this.#buttons = [button(strings.copy, () => void this.#copy())];
    if (share && quote) this.#buttons.push(button(strings.shareQuote, () => void this.#share(share, quote)));
    this.element = make('section', { class: 'fbk-quoting', 'aria-label': strings.pick }, this.#status, ...this.#buttons, button(strings.pickDone, () => this.close(), 'close'));
    this.element.hidden = true;
    this.element.addEventListener('keydown', (event) => { if (event.key === 'Escape') { event.stopPropagation(); this.close(); } });
  }

  get isOpen(): boolean {
    return this.#stop !== null;
  }

  open(): void {
    if (this.#stop) return;
    this.element.hidden = false;
    this.#show(null);
    this.#stop = this.#viewer.pick((choice) => this.#show(choice), this.#words);
    this.#viewer.root.focus({ preventScroll: true });
  }

  close(): void {
    const stop = this.#stop;
    this.#stop = null;
    stop?.();
    this.element.hidden = true;
    this.#viewer.root.focus({ preventScroll: true });
  }

  #show(choice: Choice | null): void {
    this.#choice = choice;
    this.#status.textContent = choice ? `“${choice.text}”` : this.#strings.pickHint;
    this.#status.dir = choice ? 'auto' : this.#strings.direction;
    for (const made of this.#buttons) made.setAttribute('aria-disabled', String(!choice));
  }

  async #copy(): Promise<void> {
    if (!this.#choice) return;
    const { copiedText, copyFailed } = this.#strings;
    this.#status.textContent = await copyText(this.#choice.text).then(() => copiedText, () => copyFailed);
  }

  async #share(dialog: ShareDialog, make: MakeQuote): Promise<void> {
    const choice = this.#choice;
    if (!choice) return;
    if (choice.last - choice.first >= MOST) {
      this.#status.textContent = this.#strings.quoteLong(MOST);
      return;
    }
    try {
      dialog.open(await make(choice));
      this.#onQuote();
    } catch {
      this.#status.textContent = this.#strings.quoteFailed;
    }
  }
}
