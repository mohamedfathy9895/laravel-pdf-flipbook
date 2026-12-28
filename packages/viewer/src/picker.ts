import type { Mark } from './marks.ts';
import { boxes, type Line, type Located } from './text.ts';
import type { Viewer } from './viewer.ts';

/** Words of one page that the reader has chosen. */
export interface Choice {
  page: number;
  /** Numbers of the first and last word on the page, from 0. */
  first: number;
  last: number;
  text: string;
  marks: Mark[];
}

interface Spot { page: number; x: number; y: number }

/** Chooses words, while it is open, with what otherwise turns and moves the pages. */
export class Picker {
  readonly #viewer: Viewer;
  readonly #words: (page: number) => Promise<Line[]>;
  readonly #onChoice: (choice: Choice | null) => void;
  readonly #stop = new AbortController();
  /** Pages that were asked for, and what came. */
  readonly #pages = new Map<number, Line[] | null>();
  /** The word where the choice began, and the one where it ends. */
  #choice: { page: number; from: number; to: number } | null = null;
  #drag: { paper: HTMLElement; from: Spot; to: Spot } | null = null;

  constructor(viewer: Viewer, words: (page: number) => Promise<Line[]>, onChoice: (choice: Choice | null) => void) {
    this.#viewer = viewer;
    this.#words = words;
    this.#onChoice = onChoice;
    const { root } = viewer;
    root.classList.add('fbk-picking');
    for (const page of viewer.pages) void this.#load(page);
    const listen = <K extends keyof HTMLElementEventMap>(type: K, work: (event: HTMLElementEventMap[K]) => void): void => {
      // Before anything that turns pages or follows links.
      root.addEventListener(type, work, { signal: this.#stop.signal, capture: true, passive: false });
    };
    const swallow = (event: Event): void => { event.stopImmediatePropagation(); event.preventDefault(); };
    for (const type of ['click', 'dblclick'] as const) listen(type, swallow);
    listen('pointerdown', (event) => {
      if (event.pointerType === 'mouse' && event.button !== 0) return;
      swallow(event);
      root.focus({ preventScroll: true });
      const paper = (event.target as Element).closest<HTMLElement>('.fbk-paper');
      if (!paper || !event.isPrimary) return;
      const from = this.#spot(paper, event);
      this.#drag = { paper, from, to: from };
      root.setPointerCapture(event.pointerId);
      void this.#load(from.page).then(() => this.#dragged());
    });
    listen('pointermove', (event) => {
      event.stopImmediatePropagation();
      if (!this.#drag || !event.isPrimary) return;
      this.#drag.to = this.#spot(this.#drag.paper, event);
      this.#dragged();
    });
    for (const type of ['pointerup', 'pointercancel'] as const) {
      listen(type, (event) => { event.stopImmediatePropagation(); this.#drag = null; });
    }
    listen('keydown', (event) => { if (this.#key(event)) swallow(event); });
  }

  close(): void {
    if (this.#stop.signal.aborted) return;
    this.#stop.abort();
    this.#viewer.root.classList.remove('fbk-picking');
    this.#onChoice(null);
  }

  async #load(page: number): Promise<void> {
    if (this.#pages.has(page)) return;
    this.#pages.set(page, null);
    try {
      this.#pages.set(page, await this.#words(page));
    } catch {
      // Asked for again next time.
      this.#pages.delete(page);
    }
  }

  #spot(paper: HTMLElement, { clientX, clientY }: PointerEvent): Spot {
    const box = paper.getBoundingClientRect();
    const across = (clientX - box.left) / box.width;
    const { page, half } = paper.dataset;
    return { page: Number(page), x: half ? (across + (half === 'right' ? 1 : 0)) / 2 : across, y: (clientY - box.top) / box.height };
  }

  #dragged(): void {
    if (!this.#drag || this.#stop.signal.aborted) return;
    const { from, to } = this.#drag;
    const words = this.#pages.get(from.page)?.flat() ?? [];
    if (!words.length) return this.#choose(null);
    this.#choose({ page: from.page, from: this.#nearest(words, from), to: this.#nearest(words, to) });
  }

  /** Lines are nearer than words: a place beside a line belongs to it. */
  #nearest(words: Located[], { page, x, y }: Spot): number {
    const ratio = this.#viewer.ratio(page);
    let best = [Infinity, 0] as [number, number];
    words.forEach(([, left, top, width, height], i) => {
      const beside = Math.max(left - x, x - left - width, 0) * ratio;
      const over = Math.max(top - y, y - top - height, 0);
      const far = beside + over * 4;
      if (far < best[0]) best = [far, i];
    });
    return best[1];
  }

  #choose(choice: { page: number; from: number; to: number } | null): void {
    const before = this.#choice;
    if (before === choice || (before && choice && before.page === choice.page && before.from === choice.from && before.to === choice.to)) return;
    this.#choice = choice;
    if (!choice) return this.#onChoice(null);
    const { page } = choice;
    const [first, last] = [Math.min(choice.from, choice.to), Math.max(choice.from, choice.to)];
    const lines = this.#pages.get(page) ?? [];
    const chosen = new Set(Array.from({ length: last - first + 1 }, (_, i) => first + i));
    this.#onChoice({
      page, first, last,
      text: lines.flat().slice(first, last + 1).map(([text]) => text).join(' '),
      marks: boxes(lines, chosen).map(([x, y, width, height]) => ({ page, x, y, width, height })),
    });
  }

  /** The arrows move from word to word, and with Shift to the end of the choice. */
  #key({ key, shiftKey, ctrlKey, metaKey, altKey }: KeyboardEvent): boolean {
    const forward = this.#viewer.direction === 'rtl' ? 'ArrowLeft' : 'ArrowRight';
    if (ctrlKey || metaKey || altKey || !['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(key)) return false;
    const { pages } = this.#viewer;
    const now = this.#choice && pages.includes(this.#choice.page) ? this.#choice : null;
    const page = now?.page ?? pages.find((one) => this.#pages.get(one)?.length) ?? pages[0]!;
    const lines = this.#pages.get(page);
    if (!lines) {
      void this.#load(page);
      return true;
    }
    const words = lines.flat();
    if (!words.length) return true;
    let to = 0;
    if (now) {
      to = key === 'ArrowUp' || key === 'ArrowDown' ? this.#line(lines, now.to, key === 'ArrowDown' ? 1 : -1) : now.to + (key === forward ? 1 : -1);
      to = Math.max(0, Math.min(words.length - 1, to));
    }
    this.#choose({ page, from: now && shiftKey ? now.from : to, to });
    const [, x, y, width, height] = words[to]!;
    // Only where a part of the page is seen; otherwise the page would turn for nothing.
    if (this.#viewer.zoom > 1 || this.#viewer.view === 'scroll') this.#viewer.reveal({ page, x, y, width, height });
    return true;
  }

  /** The word below or above. */
  #line(lines: Line[], number: number, step: 1 | -1): number {
    let start = 0;
    const starts = lines.map((line) => (start += line.length) - line.length);
    const at = starts.findLastIndex((first) => first <= number);
    const next = lines[at + step];
    if (!next?.length) return number;
    const [, x, , width] = lines[at]![number - starts[at]!]!;
    const middle = x + width / 2;
    const far = next.map(([, left, , wide]) => Math.abs(left + wide / 2 - middle));
    return starts[at + step]! + far.indexOf(Math.min(...far));
  }
}
