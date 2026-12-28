import type { Shelf } from './shelf.ts';
import { MOST_ZOOM } from './scroll.ts';
import { clamp, element, paperOf, room, type Desk } from './view.ts';

/** A view that can be looked at more closely. */
export interface Zoomable {
  open(): number[];
  canvas(index: number): HTMLCanvasElement | undefined;
  /** Where the open leaves are on the screen. */
  box(): DOMRect;
}

/**
 * Lies over the book and shows its open pages larger. They are laid out at the
 * size that fits, then moved and enlarged; when a movement ends, they are drawn
 * again, sharp.
 */
export class Zoom {
  readonly #desk: Desk;
  readonly #layer: HTMLElement;
  readonly #stage: HTMLElement;
  readonly #shelf: Shelf;
  readonly #boxes: HTMLElement[] = [];
  #view: Zoomable | null = null;
  #indexes: number[] = [];
  #scale = 1;
  #x = 0;
  #y = 0;
  #width = 1;
  #height = 1;
  #timer: ReturnType<typeof setTimeout> | undefined;

  constructor(desk: Desk) {
    this.#desk = desk;
    this.#stage = element('fbk-stage');
    this.#stage.dir = desk.direction;
    this.#layer = element('fbk-zoom', this.#stage);
    this.#layer.hidden = true;
    desk.root.append(this.#layer);
    this.#shelf = desk.shelf(this.#boxes);
  }

  get isOpen(): boolean {
    return this.#view !== null;
  }

  get scale(): number {
    return this.#scale;
  }

  /** Opens over a view, with the point of the page at (x, y) of the window staying there. */
  start(view: Zoomable, scale: number, x?: number, y?: number): void {
    this.#view = view;
    const from = view.box();
    this.#layer.hidden = false;
    this.#desk.root.classList.add('fbk-zoomed');
    this.#cover(true);
    const layer = this.#layer.getBoundingClientRect();
    this.#show();
    this.#scale = clamp(scale, 1, MOST_ZOOM);
    const [left, top] = [(x ?? from.x + from.width / 2) - layer.x, (y ?? from.y + from.height / 2) - layer.y];
    const across = clamp((left + layer.x - from.x) / from.width, 0, 1);
    const down = clamp((top + layer.y - from.y) / from.height, 0, 1);
    this.#x = left - across * this.#width * this.#scale;
    this.#y = top - down * this.#height * this.#scale;
    this.#place();
    this.#desk.zoomed();
  }

  /** The view has turned to other pages: shows where they begin. */
  turned(): void {
    if (!this.#view || this.#view.open().join() === this.#indexes.join()) return;
    this.#show();
    this.#x = this.#desk.direction === 'rtl' ? -Infinity : 0;
    this.#y = 0;
    this.#place();
  }

  /** Zooms while the point (x, y) of the window stays where it is. */
  to(scale: number, x?: number, y?: number): void {
    const box = this.#layer.getBoundingClientRect();
    const [left, top] = [x === undefined ? box.width / 2 : x - box.x, y === undefined ? box.height / 2 : y - box.y];
    const next = clamp(scale, 1, MOST_ZOOM);
    this.#x = left - (left - this.#x) * next / this.#scale;
    this.#y = top - (top - this.#y) * next / this.#scale;
    const changed = next !== this.#scale;
    this.#scale = next;
    this.#place();
    if (changed) this.#desk.zoomed();
  }

  move(x: number, y: number): void {
    this.#x += x;
    this.#y += y;
    this.#place();
  }

  /** Moves a place of a leaf, as shares of its size, to the middle. */
  show(index: number, x: number, y: number): void {
    const box = this.#boxes[index];
    if (!this.#indexes.includes(index) || !box) return;
    this.#x = this.#layer.clientWidth / 2 - (box.offsetLeft + x * box.offsetWidth) * this.#scale;
    this.#y = this.#layer.clientHeight / 2 - y * box.offsetHeight * this.#scale;
    this.#place();
  }

  resize(): void {
    if (!this.#view) return;
    this.#show();
    this.#place();
  }

  close(): void {
    if (!this.#view) return;
    clearTimeout(this.#timer);
    this.#view = null;
    this.#indexes = [];
    this.#scale = 1;
    this.#shelf.show([], () => 0);
    this.#stage.replaceChildren();
    this.#layer.hidden = true;
    this.#desk.root.classList.remove('fbk-zoomed');
    this.#cover(false);
    this.#desk.zoomed();
  }

  destroy(): void {
    clearTimeout(this.#timer);
    this.#shelf.close();
    this.#layer.remove();
  }

  /** The links of the pages below cannot be seen, so the Tab key must not find them. */
  #cover(covered: boolean): void {
    const { root } = this.#desk;
    const within = root.contains(document.activeElement) && document.activeElement !== root;
    for (const other of root.children) if (other !== this.#layer) (other as HTMLElement).inert = covered;
    if (within) root.focus({ preventScroll: true });
  }

  #show(): void {
    const view = this.#view!;
    this.#shelf.show([], () => 0);
    this.#indexes = view.open();
    const leaves = this.#indexes.map((i) => this.#desk.leaves[i]!);
    const ratio = leaves.reduce((sum, leaf) => sum + leaf.width / leaf.height, 0);
    const { width, height } = room(this.#desk.root);
    this.#height = Math.min(height, width / ratio);
    this.#width = this.#height * ratio;
    this.#stage.style.width = `${this.#width}px`;
    this.#stage.style.height = `${this.#height}px`;
    this.#stage.replaceChildren(...this.#indexes.map((index, k) => {
      const box = paperOf(leaves[k]!);
      box.style.width = `${this.#boxWidth(index)}px`;
      const drawn = view.canvas(index);
      if (drawn) {
        // Something to see until the sharp drawing is there.
        const copy = document.createElement('canvas');
        copy.width = drawn.width;
        copy.height = drawn.height;
        copy.getContext('2d')!.drawImage(drawn, 0, 0);
        box.append(copy);
      }
      this.#boxes[index] = box;
      return box;
    }));
  }

  #boxWidth(index: number): number {
    const leaf = this.#desk.leaves[index]!;
    return this.#height * leaf.width / leaf.height;
  }

  /** Centred while smaller than the view, without a gap at the edges when larger. */
  #place(): void {
    const { clientWidth, clientHeight } = this.#layer;
    const within = (at: number, size: number, space: number): number => (
      size <= space ? (space - size) / 2 : clamp(at, space - size, 0));
    this.#x = within(this.#x, this.#width * this.#scale, clientWidth);
    this.#y = within(this.#y, this.#height * this.#scale, clientHeight);
    this.#stage.style.transform = `translate(${this.#x}px, ${this.#y}px) scale(${this.#scale})`;
    clearTimeout(this.#timer);
    this.#timer = setTimeout(() => this.#shelf.show(this.#indexes, (i) => this.#boxWidth(i) * this.#scale), 150);
  }
}
