import { PageFlip, type Point, type Render } from 'page-flip';
import { openWith, usualRatio } from './leaves.ts';
import type { Shelf } from './shelf.ts';
import { calm, clamp, element, room, type Desk, type View } from './view.ts';

const SMALLEST_PAGE = 220;
const AHEAD = 5;
const BEHIND = 4;
const TURN_TIME = 750;

/**
 * Turns the pages of a book, with page-flip. That knows only books read from
 * left to right, so for the others the book is mirrored, and each page is
 * mirrored back. page-flip also reads its mouse and touch events itself and
 * redraws for ever; both are done here instead.
 */
export class Book implements View {
  readonly name = 'book';
  readonly #desk: Desk;
  readonly #block: HTMLElement;
  readonly #outer: HTMLElement;
  readonly #shelf: Shelf;
  readonly #flip: PageFlip;
  readonly #ratio: number;
  readonly #mirrored: boolean;
  #pairs = false;
  #pageWidth = 1;
  #index: number;
  #busy = false;
  #folding = false;
  #frame = 0;
  #awakeUntil = 0;

  constructor(desk: Desk, index: number) {
    this.#desk = desk;
    this.#index = index;
    this.#ratio = usualRatio(desk.leaves);
    this.#mirrored = desk.direction === 'rtl';
    const papers = desk.leaves.map((leaf) => {
      const paper = element('fbk-paper');
      paper.dataset.page = String(leaf.page);
      return paper;
    });
    const items = papers.map((paper) => element('fbk-leaf', paper));
    items[0]!.dataset.density = 'hard';
    items.at(-1)!.dataset.density = 'hard';
    this.#block = element('fbk-book');
    this.#outer = element('fbk-table', this.#block);
    this.#outer.classList.toggle('fbk-mirrored', this.#mirrored);
    desk.root.append(this.#outer);
    this.#shelf = desk.shelf(papers);
    this.#measure();

    this.#flip = new PageFlip(this.#block, {
      width: 1000, height: 1000 / this.#ratio, size: 'stretch', autoSize: false,
      minWidth: this.#pairs ? 1 : 1e6, maxWidth: 1e5, minHeight: 1, maxHeight: 1e5,
      startPage: index, showCover: true, usePortrait: true, useMouseEvents: false,
      flippingTime: TURN_TIME, maxShadowOpacity: 0.4,
    });
    this.#ownFrames();
    this.#flip.loadFromHTML(items);
    // Set by page-flip for its own way of sizing.
    this.#block.style.minWidth = this.#block.style.minHeight = '0';
    removeEventListener('resize', this.#flip.getUI().onResize);
    for (const page of this.#flip.getPageCollection().getPages()) {
      const copy = page.newTemporaryCopy.bind(page);
      // On phones the page that turns is a copy, and a copied canvas is empty.
      page.newTemporaryCopy = () => {
        const copied = copy();
        const from = page.getElement().querySelector('canvas');
        const to = copied.getElement().querySelector('canvas');
        if (from && to && from !== to) to.getContext('2d')!.drawImage(from, 0, 0);
        return copied;
      };
    }
    this.#flip.on('flip', ({ data }) => {
      this.#wake();
      if (this.#busy) return;
      this.#index = data as number;
      this.#draw();
      this.#desk.turned();
    });
    this.#flip.on('changeState', () => this.#wake());
    this.resize();
  }

  open(): number[] {
    return openWith(this.#index, this.#desk.leaves.length, this.#pairs);
  }

  goTo(index: number): void {
    this.#settle();
    this.#flip.turnToPage(index);
  }

  turn(step: 1 | -1): void {
    if (this.#flip.render.animation) this.#settle();
    if (!this.#may(step)) return;
    if (calm()) {
      this.goTo(step > 0 ? this.open().at(-1)! + 1 : this.open()[0]! - 1);
    } else if (step > 0) {
      this.#flip.flipNext();
    } else {
      this.#flip.flipPrev();
    }
  }

  resize(): void {
    this.#settle();
    this.#measure();
    this.#busy = true;
    this.#flip.getSettings().minWidth = this.#pairs ? 1 : 1e6;
    this.#flip.update();
    this.#flip.turnToPage(this.#index);
    this.#busy = false;
    this.#draw();
    this.#desk.turned();
  }

  destroy(): void {
    cancelAnimationFrame(this.#frame);
    this.#frame = -1;
    this.#shelf.close();
    this.#outer.remove();
  }

  /** The page on the side where the book begins leads back. A single page does so at that edge. */
  turnAt(x: number): void {
    const { width } = this.#block.getBoundingClientRect();
    this.turn(this.#point(x, 0).x < width * (this.#pairs ? 0.5 : 0.3) ? -1 : 1);
  }

  /** The mouse is near a corner: lift it. */
  hover(x: number, y: number): void {
    if (this.#folding || calm()) return;
    if (this.#flip.getState() === 'read' || this.#flip.getState() === 'fold_corner') {
      this.#flip.getFlipController().showCorner(this.#point(x, y));
      this.#wake();
    }
  }

  /** The page follows the finger. */
  drag(fromX: number, fromY: number, x: number, y: number): void {
    if (calm()) return;
    const controller = this.#flip.getFlipController();
    const from = this.#point(fromX, fromY);
    const to = this.#point(x, y);
    if (!this.#folding) {
      const step = to.x < from.x ? 1 : -1;
      const width = this.#block.clientWidth;
      // In an open book only a page that is pulled over the middle can follow.
      if (!this.#may(step) || (this.#pairs && (from.x >= width / 2) !== (step > 0))) return;
      this.#settle();
      this.#folding = true;
      controller.fold({ x: step > 0 ? width - 1 : 1, y: from.y });
    }
    controller.fold(to);
    this.#wake();
  }

  /** The finger is lifted. A quick swipe turns the page however short it was. */
  release(fromX: number, x: number, quick: boolean): void {
    const step = this.#mirrored === x > fromX ? 1 : -1;
    if (!this.#folding) {
      if (quick) this.turn(step);
      return;
    }
    this.#folding = false;
    const controller = this.#flip.getFlipController();
    const at = controller.calc?.getPosition();
    if (quick && at) {
      const { pageWidth, height } = this.#flip.getBoundsRect();
      controller.animateFlippingTo(at, { x: -pageWidth, y: controller.calc!.getCorner() === 'bottom' ? height : 0 }, true);
    } else if (at) {
      controller.stopMove();
    }
    this.#wake();
  }

  canvas(index: number): HTMLCanvasElement | undefined {
    return this.#shelf.canvas(index);
  }

  box(): DOMRect {
    const box = this.#block.getBoundingClientRect();
    if (!this.#pairs || this.open().length === 2) return box;
    // The cover lies on the side where the next page will be, a last page on the other.
    const right = (this.#index === 0) !== this.#mirrored;
    return new DOMRect(right ? box.x + box.width / 2 : box.x, box.y, box.width / 2, box.height);
  }

  #may(step: 1 | -1): boolean {
    return step > 0 ? this.open().at(-1)! < this.#desk.leaves.length - 1 : this.open()[0]! > 0;
  }

  /** Ends a turn that is under way, at once. */
  #settle(): void {
    this.#folding = false;
    this.#flip.render.finishAnimation();
    const { calc } = this.#flip.getFlipController();
    if (calc?.getPosition()) {
      this.#flip.getFlipController().stopMove();
      this.#flip.render.finishAnimation();
    }
    this.#wake();
  }

  /** Two pages side by side, unless one alone would be far larger. */
  #measure(): void {
    const { width, height } = room(this.#desk.root);
    const alone = Math.min(width, height * this.#ratio);
    const paired = Math.min(width / 2, height * this.#ratio);
    this.#pairs = this.#desk.leaves.length > 1 && paired >= SMALLEST_PAGE && paired >= alone * 0.6;
    this.#pageWidth = Math.floor(this.#pairs ? paired : alone);
    this.#block.style.width = `${this.#pageWidth * (this.#pairs ? 2 : 1)}px`;
    this.#block.style.height = `${this.#pageWidth / this.#ratio}px`;
  }

  #draw(): void {
    const open = this.open();
    const wanted = [...open];
    for (let i = 1; i <= AHEAD; i++) wanted.push(open.at(-1)! + i);
    for (let i = 1; i <= BEHIND; i++) wanted.push(open[0]! - i);
    this.#shelf.show(wanted, () => this.#pageWidth);
  }

  #point(x: number, y: number): Point {
    const box = this.#block.getBoundingClientRect();
    const left = clamp(x - box.left, 1, box.width - 1);
    return { x: this.#mirrored ? box.width - left : left, y: y - box.top };
  }

  /** page-flip asks for a new frame for ever, also after the book is closed. */
  #ownFrames(): void {
    let render: Render;
    Object.defineProperty(this.#flip, 'render', {
      configurable: true,
      get: () => render,
      set: (made: Render) => {
        render = made;
        const begin = made.startAnimation.bind(made);
        made.start = () => { made.update(); this.#wake(); };
        made.startAnimation = (...animation) => {
          // The clock stood still while nothing moved.
          made.timer = performance.now();
          begin(...animation);
          this.#wake();
        };
      },
    });
  }

  #wake(): void {
    this.#awakeUntil = performance.now() + 100;
    if (this.#frame === 0) this.#frame = requestAnimationFrame(this.#tick);
  }

  readonly #tick = (time: number): void => {
    if (this.#frame === -1) return;
    this.#frame = 0;
    const { render } = this.#flip;
    render.render(Math.max(time, render.timer));
    if (this.#frame === 0 && (render.animation || performance.now() < this.#awakeUntil)) {
      this.#frame = requestAnimationFrame(this.#tick);
    }
  };
}
