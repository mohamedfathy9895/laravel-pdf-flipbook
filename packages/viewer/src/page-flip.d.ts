/** The part of page-flip 2.0.7 that book.ts uses, including inner parts. */
declare module 'page-flip' {
  export interface Point { x: number; y: number }
  export interface FlipPage { newTemporaryCopy(): FlipPage; getElement(): HTMLElement }
  export interface Render {
    timer: number;
    animation: object | null;
    start(): void;
    update(): void;
    render(timer: number): void;
    startAnimation(frames: (() => void)[], duration: number, onEnd: () => void): void;
    finishAnimation(): void;
  }
  export interface FlipController {
    calc: { getPosition(): Point; getCorner(): 'top' | 'bottom' } | null;
    fold(point: Point): void;
    showCorner(point: Point): void;
    stopMove(): void;
    animateFlippingTo(from: Point, to: Point, turned: boolean): void;
  }
  export class PageFlip {
    constructor(block: HTMLElement, settings: Record<string, unknown>);
    render: Render;
    loadFromHTML(items: HTMLElement[]): void;
    on(event: 'flip' | 'changeState', listener: (event: { data: unknown }) => void): PageFlip;
    flipNext(): void;
    flipPrev(): void;
    turnToPage(index: number): void;
    update(): void;
    getState(): 'user_fold' | 'fold_corner' | 'flipping' | 'read';
    getCurrentPageIndex(): number;
    getSettings(): { minWidth: number };
    getBoundsRect(): { pageWidth: number; height: number };
    getFlipController(): FlipController;
    getPageCollection(): { getPages(): FlipPage[] };
    getUI(): { onResize: () => void; update: () => void };
  }
}
