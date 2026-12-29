import { icon, type Icon } from './icons.ts';

type Attributes = Record<string, string | boolean | undefined>;

/** An element with attributes. "text" becomes its text; false and undefined are left out. */
export function make<K extends keyof HTMLElementTagNameMap>(tag: K, attributes: Attributes = {}, ...children: (Node | string)[]): HTMLElementTagNameMap[K] {
  const made = document.createElement(tag);
  for (const [name, value] of Object.entries(attributes)) {
    if (value === undefined || value === false) continue;
    made.setAttribute(name, value === true ? '' : value);
  }
  made.append(...children);
  return made;
}

export function button(label: string, onClick: () => void, picture?: Icon): HTMLButtonElement {
  const made = make('button', { type: 'button', class: picture ? 'fbk-icon' : 'fbk-button', ...(picture ? { 'aria-label': label, title: label } : {}) }, picture ? icon(picture) : label);
  made.addEventListener('click', onClick);
  return made;
}

/** Another name and picture for a button. */
export function relabel(made: HTMLButtonElement, label: string, picture: Icon): void {
  made.setAttribute('aria-label', label);
  made.title = label;
  made.replaceChildren(icon(picture));
}

/** Keeps the colours of a shell: "auto" follows the device. */
export function follow(shell: HTMLElement, theme: string, signal: AbortSignal): void {
  const dark = matchMedia('(prefers-color-scheme: dark)');
  const set = (): void => { shell.dataset.theme = theme === 'auto' ? (dark.matches ? 'dark' : 'light') : theme; };
  set();
  if (theme === 'auto') dark.addEventListener('change', set, { signal });
}

let count = 0;
export const newId = (): string => `fbk-${++count}`;

/**
 * A part that a button shows and hides. Escape closes it, and the button gets
 * the focus back.
 */
export class Drop {
  readonly #button: HTMLButtonElement;
  readonly #part: HTMLElement;
  readonly #onChange: (open: boolean) => void;

  constructor(button: HTMLButtonElement, part: HTMLElement, onChange: (open: boolean) => void = () => undefined) {
    this.#button = button;
    this.#part = part;
    this.#onChange = onChange;
    part.id = newId();
    part.hidden = true;
    button.setAttribute('aria-controls', part.id);
    button.setAttribute('aria-expanded', 'false');
    button.addEventListener('click', () => this.set(!this.isOpen));
    part.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape') return;
      event.preventDefault();
      event.stopPropagation();
      this.set(false);
    });
  }

  get isOpen(): boolean {
    return !this.#part.hidden;
  }

  set(open: boolean): void {
    if (open === this.isOpen) return;
    const within = this.#part.contains(document.activeElement);
    this.#part.hidden = !open;
    this.#button.setAttribute('aria-expanded', String(open));
    if (!open && within) this.#button.focus();
    this.#onChange(open);
  }
}
