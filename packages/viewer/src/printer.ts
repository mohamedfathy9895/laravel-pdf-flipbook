import { button, make, newId } from './dom.ts';
import type { Strings } from './locales/strings.ts';
import { pageList } from './numbers.ts';
import { print } from './print.ts';
import type { Viewer } from './viewer.ts';

/** Asks which pages to print. */
export class PrintDialog {
  readonly element: HTMLDialogElement;
  readonly #viewer: Viewer;
  readonly #strings: Strings;
  readonly #input: HTMLInputElement;
  readonly #hint: HTMLElement;
  readonly #start: HTMLButtonElement;
  readonly #onPrint: () => void;
  #work: AbortController | null = null;

  constructor(viewer: Viewer, strings: Strings, onPrint: () => void) {
    this.#onPrint = onPrint;
    this.#viewer = viewer;
    this.#strings = strings;
    const [title, hint] = [newId(), newId()];
    this.#input = make('input', { type: 'text', autocomplete: 'off', dir: 'ltr', 'aria-describedby': hint });
    this.#hint = make('p', { id: hint, role: 'status' });
    this.#start = make('button', { type: 'submit', class: 'fbk-button fbk-main' }, strings.printStart);
    const form = make('form', {},
      make('label', { id: title }, make('span', {}, strings.printPages), this.#input), this.#hint,
      make('div', { class: 'fbk-actions' }, this.#start, button(strings.cancel, () => this.element.close())));
    form.addEventListener('submit', (event) => {
      event.preventDefault();
      void this.#print();
    });
    this.element = make('dialog', { class: 'fbk-dialog', 'aria-labelledby': title }, form);
    this.element.addEventListener('close', () => this.#work?.abort());
    // The keys of the book must not work behind it.
    this.element.addEventListener('keydown', (event) => event.stopPropagation());
  }

  open(): void {
    const { pages, pageCount } = this.#viewer;
    this.#input.value = pages.length > 1 ? `${pages[0]}-${pages.at(-1)}` : String(pages[0]);
    this.#say(this.#strings.printHint(pageCount));
    this.element.showModal();
    this.#input.select();
  }

  destroy(): void {
    this.#work?.abort();
  }

  #say(text: string, wrong = false): void {
    this.#hint.textContent = text;
    this.#input.setAttribute('aria-invalid', String(wrong));
  }

  async #print(): Promise<void> {
    if (this.#work) return;
    const pages = pageList(this.#input.value, this.#viewer.pageCount);
    if (!pages) {
      this.#say(this.#strings.printWrong, true);
      this.#input.focus();
      return;
    }
    const work = new AbortController();
    this.#work = work;
    this.#start.disabled = this.#input.disabled = true;
    this.#say(this.#strings.printing(1, pages.length));
    try {
      await print(this.#viewer.document, pages, (done) => {
        if (done < pages.length) this.#say(this.#strings.printing(done + 1, pages.length));
      }, work.signal);
      this.element.close();
      this.#onPrint();
    } catch {
      if (!work.signal.aborted) this.#say(this.#strings.printFailed);
    } finally {
      this.#work = null;
      this.#start.disabled = this.#input.disabled = false;
    }
  }
}
