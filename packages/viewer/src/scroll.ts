import type { Shelf } from './shelf.ts';
import { clamp, element, paperOf, type Desk, type View } from './view.ts';

const GAP = 12;
const WIDEST = 1000;
export const MOST_ZOOM = 4;

/** All pages below each other. */
export class Scroll implements View {
  readonly name = 'scroll';
  readonly #desk: Desk;
  readonly #papers: HTMLElement[];
  readonly #column: HTMLElement;
  readonly #area: HTMLElement;
  readonly #shelf: Shelf;
  /** Where each leaf begins, and where the last one ends. */
  #tops: number[] = [];
  #width = 1;
  #zoom = 1;
  #frame = 0;

  constructor(desk: Desk, index: number) {
    this.#desk = desk;
    this.#papers = desk.leaves.map(paperOf);
    this.#column = element('fbk-column', ...this.#papers);
    this.#area = element('fbk-scroll', this.#column);
    // Some browsers would make it a second stop for the Tab key.
    this.#area.tabIndex = -1;
    desk.root.append(this.#area);
    this.#shelf = desk.shelf(this.#papers);
    this.#area.addEventListener('scroll', () => { this.#frame ||= requestAnimationFrame(() => this.#seen()); }, { passive: true });
    this.#layout();
    this.goTo(index);
  }

  get zoom(): number {
    return this.#zoom;
  }

  /** The leaves of which at least half is seen, or that fill half of the view. */
  open(): number[] {
    const [from, to] = this.#window();
    const seen: number[] = [];
    let most = [0, -1] as [number, number];
    for (let i = this.#at(from); i < this.#papers.length && this.#tops[i]! < to; i++) {
      const height = this.#height(i);
      const part = Math.min(to, this.#tops[i]! + height) - Math.max(from, this.#tops[i]!);
      if (part >= height / 2 || part >= (to - from) / 2) seen.push(i);
      if (part > most[1]) most = [i, part];
    }
    return seen.length ? seen : [most[0]];
  }

  goTo(index: number): void {
    this.#area.scrollTop = this.#tops[index]! - GAP;
    this.#seen();
  }

  /** Moves a place of a leaf, as shares of its size, into sight. */
  show(index: number, x: number, y: number): void {
    this.#area.scrollTop = this.#tops[index]! + y * this.#height(index) - this.#area.clientHeight / 3;
    this.#area.scrollLeft = this.#column.offsetLeft + x * this.#width - this.#area.clientWidth / 2;
    this.#seen();
  }

  turn(step: 1 | -1): void {
    // A last strip of the page before does not count.
    const line = this.#area.scrollTop + GAP + this.#area.clientHeight / 10;
    const next = this.#at(line) + step;
    const { scrollTop, clientHeight, scrollHeight } = this.#area;
    // The last page may be too short to reach the top.
    if (step > 0 && (next === this.#papers.length || scrollTop + clientHeight >= scrollHeight - 1)) this.#desk.beyond();
    this.goTo(clamp(next, 0, this.#papers.length - 1));
  }

  /** For the keys: the browser scrolls only what has the focus. */
  move(x: number, y: number): void {
    this.#area.scrollBy(x, y);
  }

  /** The height of the view, less a little that stays seen. */
  get step(): number {
    return this.#area.clientHeight * 0.9;
  }

  resize(): void {
    this.#keeping(this.#area.clientWidth / 2, 0, () => this.#layout());
  }

  /** Zooms while the point (x, y) of the view stays where it is. */
  zoomAt(zoom: number, x = this.#area.clientWidth / 2, y = this.#area.clientHeight / 2): void {
    const next = clamp(zoom, 1, MOST_ZOOM);
    if (next === this.#zoom) return;
    this.#keeping(x, y, () => { this.#zoom = next; this.#layout(); });
    this.#desk.zoomed();
  }

  destroy(): void {
    cancelAnimationFrame(this.#frame);
    this.#shelf.close();
    this.#area.remove();
  }

  #keeping(x: number, y: number, change: () => void): void {
    const area = this.#area;
    const line = area.scrollTop + y;
    const index = this.#at(line);
    const down = (line - this.#tops[index]!) / this.#height(index);
    const across = (area.scrollLeft + x - this.#column.offsetLeft) / this.#width;
    change();
    // Beyond the end of a page there is a gap, which does not grow.
    area.scrollTop = this.#tops[index]! + down * this.#height(index) - y;
    area.scrollLeft = this.#column.offsetLeft + across * this.#width - x;
    this.#seen();
  }

  #layout(): void {
    this.#width = Math.max(1, Math.floor(Math.min(this.#area.clientWidth - 2 * GAP, WIDEST) * this.#zoom));
    this.#column.style.width = `${this.#width}px`;
    let top = GAP;
    this.#tops = [];
    this.#papers.forEach((paper, i) => {
      this.#tops.push(top);
      const height = this.#height(i);
      paper.style.top = `${top}px`;
      paper.style.height = `${height}px`;
      top += height + GAP;
    });
    this.#tops.push(top);
    this.#column.style.height = `${top}px`;
  }

  #height(index: number): number {
    const leaf = this.#desk.leaves[index]!;
    return Math.round(this.#width * leaf.height / leaf.width);
  }

  #window(): [number, number] {
    return [this.#area.scrollTop, this.#area.scrollTop + this.#area.clientHeight];
  }

  /** The leaf at this height, or the last one above it. */
  #at(line: number): number {
    let low = 0;
    let high = this.#papers.length - 1;
    while (low < high) {
      const middle = Math.ceil((low + high) / 2);
      if (this.#tops[middle]! <= line) low = middle; else high = middle - 1;
    }
    return low;
  }

  #seen(): void {
    this.#frame = 0;
    const [from, to] = this.#window();
    const first = this.#at(from);
    const last = this.#at(to);
    const wanted = this.open();
    for (let i = first; i <= last; i++) if (!wanted.includes(i)) wanted.push(i);
    wanted.push(last + 1, first - 1, last + 2);
    this.#shelf.show(wanted, () => this.#width);
    this.#desk.turned();
  }
}
