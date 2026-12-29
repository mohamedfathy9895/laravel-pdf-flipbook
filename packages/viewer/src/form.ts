import { button, follow, make, newId } from './dom.ts';
import { localeFor } from './locales/index.ts';
import type { Strings } from './locales/strings.ts';

export interface FormField {
  name: string;
  label: string;
  type: 'text' | 'email' | 'tel' | 'checkbox';
  required?: boolean;
  /** What browsers may fill in: https://developer.mozilla.org/docs/Web/HTML/Attributes/autocomplete */
  autocomplete?: string;
}

/** Questions to the reader. */
export interface FormOptions {
  /** Before the first page, after the page "page", or before the download. */
  when: 'open' | 'page' | 'download';
  page?: number | null;
  /** Whether reading goes on only after it. This is no protection: whoever has the PDF has all of it. */
  required?: boolean;
  title: string;
  text?: string | null;
  button: string;
  fields: FormField[];
  privacy?: { label: string; href: string };
  /** Takes the answers. When it fails with "fields", those are shown: { email: ['Please …'] }. */
  send: (values: Record<string, string | boolean>) => Promise<void>;
  /** The reader wants to go on without. */
  onSkip?: () => void;
}

/** Fields that people do not see. Programs fill them in. */
const TRAP = 'more_about_you';

/** The form itself, for a dialog or a page. */
class Form {
  readonly element: HTMLFormElement;
  readonly heading = newId();
  readonly #options: FormOptions;
  readonly #strings: Strings;
  readonly #status = make('p', { role: 'status', class: 'fbk-form-status' });
  readonly #fields: { field: FormField; input: HTMLInputElement; wrong: HTMLElement }[];
  readonly #onSent: () => void;
  #busy = false;

  constructor(options: FormOptions, strings: Strings, onSent: () => void, onSkip: (() => void) | null) {
    this.#options = options;
    this.#strings = strings;
    this.#onSent = onSent;
    this.#fields = options.fields.map((field) => {
      const id = newId();
      const wrong = make('span', { id: `${id}-error`, class: 'fbk-wrong' });
      const input = make('input', { id, name: field.name, type: field.type, required: field.required, autocomplete: field.autocomplete ?? 'off', 'aria-describedby': wrong.id, ...(field.type === 'checkbox' ? {} : { dir: field.type === 'text' ? 'auto' : 'ltr', maxlength: '2000' }) });
      return { field, input, wrong };
    });
    const trap = make('input', { type: 'text', name: TRAP, tabindex: '-1', autocomplete: 'off', 'aria-hidden': 'true', class: 'fbk-trap' });
    const { privacy } = options;
    this.element = make('form', { class: 'fbk-form', novalidate: true, 'aria-labelledby': this.heading },
      make('h2', { id: this.heading, dir: 'auto' }, options.title), ...(options.text ? [make('p', { dir: 'auto' }, options.text)] : []),
      ...this.#fields.map(({ field, input, wrong }) => {
        const label = make('span', { dir: 'auto' }, field.label, ...(field.required && field.type !== 'checkbox' ? [' *'] : []));
        return make('div', { class: 'fbk-field' }, field.type === 'checkbox' ? make('label', { class: 'fbk-check' }, input, label) : make('label', {}, label, input), wrong);
      }), trap,
      ...(privacy ? [make('a', { href: privacy.href, target: '_blank', rel: 'noopener', 'aria-label': `${privacy.label} (${strings.newWindow})` }, privacy.label)] : []),
      this.#status,
      make('div', { class: 'fbk-actions' }, make('button', { type: 'submit', class: 'fbk-button fbk-main' }, options.button), ...(onSkip ? [button(strings.skip, onSkip)] : [])));
    this.element.addEventListener('submit', (event) => { event.preventDefault(); void this.#send(trap.value); });
  }

  #mark(wrong: Record<string, string>): void {
    for (const { field, input, wrong: place } of this.#fields) {
      place.textContent = wrong[field.name] ?? '';
      if (wrong[field.name]) input.setAttribute('aria-invalid', 'true'); else input.removeAttribute('aria-invalid');
    }
    this.#fields.find(({ field }) => wrong[field.name])?.input.focus();
  }

  async #send(trap: string): Promise<void> {
    if (this.#busy) return;
    const { formMissing, formEmail, formSending, formFailed } = this.#strings;
    const wrong = Object.fromEntries(this.#fields.flatMap(({ field, input }) => (
      input.validity.valueMissing || (field.required && field.type !== 'checkbox' && !input.value.trim()) ? [[field.name, formMissing]] : input.validity.typeMismatch ? [[field.name, formEmail]] : [])));
    this.#mark(wrong);
    if (Object.keys(wrong).length) return;
    this.#busy = true;
    this.#status.textContent = formSending;
    try {
      await this.#options.send({
        ...Object.fromEntries(this.#fields.map(({ field, input }) => [field.name, field.type === 'checkbox' ? input.checked : input.value.trim()])),
        ...(trap && { [TRAP]: trap }),
      });
      this.#status.textContent = '';
      this.#onSent();
    } catch (error) {
      const { fields = {} } = error as { fields?: Record<string, string | string[]> };
      this.#status.textContent = Object.keys(fields).length ? '' : formFailed;
      this.#mark(Object.fromEntries(Object.entries(fields).map(([name, text]) => [name, [text].flat().join(' ')])));
    } finally {
      this.#busy = false;
    }
  }
}

/** Over the book. */
export class FormDialog {
  readonly element: HTMLDialogElement;
  /** The reader has sent it, or does not want to. */
  isDone = false;
  readonly #options: FormOptions;
  #then: (() => void) | null = null;

  /** @param onClose the reader closed it, and may not go on */
  constructor(options: FormOptions, strings: Strings, onClose: () => void) {
    this.#options = options;
    const done = (): void => {
      this.isDone = true;
      this.element.close();
    };
    const form = new Form(options, strings, done, options.required ? null : () => { options.onSkip?.(); done(); });
    // Before the first page there is nothing to go back to.
    const closes = !(options.required && options.when === 'open');
    this.element = make('dialog', { class: 'fbk-dialog fbk-asking', 'aria-labelledby': form.heading },
      ...(closes ? [make('div', { class: 'fbk-head' }, button(strings.close, () => this.element.close(), 'close'))] : []), form.element);
    this.element.addEventListener('cancel', (event) => { if (!closes) event.preventDefault(); });
    this.element.addEventListener('close', () => {
      const then = this.#then;
      this.#then = null;
      if (this.isDone) then?.(); else onClose();
    });
    // The keys of the book must not work behind it.
    this.element.addEventListener('keydown', (event) => event.stopPropagation());
  }

  get when(): FormOptions['when'] {
    return this.#options.when;
  }

  /** @param then what the reader wanted, and gets afterwards */
  open(then: (() => void) | null = null): void {
    this.#then = then;
    if (this.element.open) return;
    this.element.showModal();
    this.element.querySelector('input')?.focus();
  }
}

export interface AskOptions {
  form: FormOptions;
  /** Of the document. */
  title?: string;
  /** Address of a picture of the first page. */
  cover?: string | null;
  language?: string;
  strings?: Partial<Strings>;
  theme?: string;
}

/**
 * Shows the form where the book will be, when the site gives out nothing of the
 * PDF before. The returned function takes it away.
 */
export function ask(root: HTMLElement, options: AskOptions): () => void {
  const closed = new AbortController();
  const { name, strings } = localeFor(options.language ?? root.closest<HTMLElement>('[lang]')?.lang ?? '');
  const texts = { ...strings, ...options.strings };
  // Whoever sends it is told by the site what comes next.
  const form = new Form(options.form, texts, () => undefined, null);
  const shell = make('div', { class: 'fbk-reader fbk-asked', lang: name, dir: texts.direction, role: 'region', 'aria-label': options.title ?? texts.document },
    ...(options.cover ? [make('img', { src: options.cover, alt: '' })] : []), form.element);
  follow(shell, options.theme ?? 'auto', closed.signal);
  root.append(shell);
  return () => {
    closed.abort();
    shell.remove();
  };
}
