import type { Leaf } from './leaves.ts';
import { placeOn } from './links.ts';
import { element } from './view.ts';

/** A coloured place, in shares of the page from its top left corner. */
export interface Mark { page: number; x: number; y: number; width: number; height: number }

/** The places that are coloured: words that were found, and words that are being chosen. */
export class Marks {
  found: Mark[] = [];
  chosen: Mark[] = [];

  on(leaf: Leaf): HTMLElement[] {
    return [...this.#draw(this.found, leaf, 'fbk-mark'), ...this.#draw(this.chosen, leaf, 'fbk-mark fbk-chosen')];
  }

  #draw(marks: Mark[], leaf: Leaf, name: string): HTMLElement[] {
    return marks.flatMap(({ page, x, y, width, height }) => {
      const place = page === leaf.page ? placeOn(leaf.half, [x, y, x + width, y + height], 1, 1) : null;
      if (!place) return [];
      const made = element(name);
      for (const [side, share] of Object.entries(place)) made.style.setProperty(side, `${share * 100}%`);
      return [made];
    });
  }
}
