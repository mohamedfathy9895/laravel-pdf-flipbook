import type { Direction, Leaf } from './leaves.ts';
import type { Shelf } from './shelf.ts';

export type ViewName = 'book' | 'single' | 'scroll';

/** What each way of reading gets to work with. */
export interface Desk {
  /** Fills the viewer. Each way of reading puts its own element inside. */
  root: HTMLElement;
  leaves: Leaf[];
  direction: Direction;
  shelf(holders: HTMLElement[]): Shelf;
  /** To be called whenever other leaves are seen. */
  turned(): void;
  zoomed(): void;
  /** To be called when the reader wants to go on after the last leaf. */
  beyond(): void;
}

/** One way of reading. Leaves are given by their place in reading order. */
export interface View {
  readonly name: ViewName;
  /** The leaves that are seen, in reading order. */
  open(): number[];
  goTo(index: number): void;
  /** One step on (1) or back (-1). */
  turn(step: 1 | -1): void;
  resize(): void;
  destroy(): void;
}

export function element(name: string, ...children: Node[]): HTMLDivElement {
  const div = document.createElement('div');
  div.className = name;
  div.append(...children);
  return div;
}

/** The place of a leaf, which its drawing fills. */
export function paperOf({ page, half }: Leaf): HTMLDivElement {
  const paper = element('fbk-paper');
  paper.dataset.page = String(page);
  if (half) paper.dataset.half = half;
  return paper;
}

export const clamp = (value: number, low: number, high: number): number => Math.max(low, Math.min(high, value));

/** The place left inside the padding. */
export function room(root: HTMLElement): { width: number; height: number } {
  const style = getComputedStyle(root);
  return {
    width: Math.max(1, root.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight)),
    height: Math.max(1, root.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom)),
  };
}

export const calm = (): boolean => matchMedia('(prefers-reduced-motion: reduce)').matches;
