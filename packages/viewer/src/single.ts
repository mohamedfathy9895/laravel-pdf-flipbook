import type { Shelf } from './shelf.ts';
import { element, room, type Desk, type View } from './view.ts';

/** One page at a time, without movement. */
export class Single implements View {
  readonly name = 'single';
  readonly #desk: Desk;
  readonly #papers: HTMLElement[];
  readonly #table: HTMLElement;
  readonly #shelf: Shelf;
  #index: number;

  constructor(desk: Desk, index: number) {
    this.#desk = desk;
    this.#index = index;
    this.#papers = desk.leaves.map((leaf) => {
      const paper = element('fbk-paper');
      paper.dataset.page = String(leaf.page);
      paper.hidden = true;
      return paper;
    });
    this.#table = element('fbk-table', ...this.#papers);
    desk.root.append(this.#table);
    this.#shelf = desk.shelf(this.#papers);
    this.goTo(index);
  }

  open(): number[] {
    return [this.#index];
  }

  goTo(index: number): void {
    this.#papers[this.#index]!.hidden = true;
    this.#index = index;
    const paper = this.#papers[index]!;
    paper.hidden = false;
    paper.style.width = `${this.#width(index)}px`;
    paper.style.height = `${this.#width(index) * this.#desk.leaves[index]!.height / this.#desk.leaves[index]!.width}px`;
    this.#shelf.show([0, 1, 2, -1, -2].map((step) => index + step), (i) => this.#width(i));
    this.#desk.turned();
  }

  turn(step: 1 | -1): void {
    const next = this.#index + step;
    if (next >= 0 && next < this.#papers.length) this.goTo(next);
  }

  resize(): void {
    this.goTo(this.#index);
  }

  destroy(): void {
    this.#shelf.close();
    this.#table.remove();
  }

  release(fromX: number, x: number, quick: boolean): void {
    if (quick) this.turn((this.#desk.direction === 'rtl') === x > fromX ? 1 : -1);
  }

  turnAt(x: number): void {
    const { left, width } = this.box();
    const share = (x - left) / width;
    this.turn((this.#desk.direction === 'rtl' ? 1 - share : share) < 0.3 ? -1 : 1);
  }

  canvas(index: number): HTMLCanvasElement | undefined {
    return this.#shelf.canvas(index);
  }

  box(): DOMRect {
    return this.#papers[this.#index]!.getBoundingClientRect();
  }

  #width(index: number): number {
    const { width, height } = room(this.#desk.root);
    const leaf = this.#desk.leaves[index]!;
    return Math.floor(Math.min(width, height * leaf.width / leaf.height));
  }
}
