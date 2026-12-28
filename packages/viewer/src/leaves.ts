/** The size of a page, in any unit. */
export interface Size { width: number; height: number }

/** One side of a sheet: a page of the PDF, or half of a page that holds two. */
export interface Leaf extends Size {
  /** Page of the PDF, from 1. */
  page: number;
  /** Which half of a double page, or null for a whole page. */
  half: 'left' | 'right' | null;
}

export type Direction = 'ltr' | 'rtl';

/**
 * What to do with pages that are wider than high: "auto" splits those that are
 * as large as two ordinary pages of the same PDF, "split" all, "keep" none.
 */
export type DoublePages = 'auto' | 'split' | 'keep';

const WIDE = 1.2;

/** The leaves in reading order. */
export function toLeaves(pages: Size[], direction: Direction, double: DoublePages = 'auto'): Leaf[] {
  const narrow = pages.filter(({ width, height }) => width <= height * WIDE).map(({ width, height }) => width / height);
  const holdsTwo = ({ width, height }: Size): boolean => {
    if (double === 'keep' || width <= height * WIDE) return false;
    const half = width / 2 / height;
    return double === 'split' || narrow.some((ratio) => Math.abs(half - ratio) < ratio * 0.1);
  };

  return pages.flatMap((size, i): Leaf[] => {
    const page = i + 1;
    if (!holdsTwo(size)) return [{ ...size, page, half: null }];
    const half = { width: size.width / 2, height: size.height, page };
    const halves: Leaf[] = [{ ...half, half: 'left' }, { ...half, half: 'right' }];
    return direction === 'rtl' ? halves.reverse() : halves;
  });
}

/** The leaves that lie open together with leaf `index`: the cover is alone, then pairs. */
export function openWith(index: number, count: number, pairs: boolean): number[] {
  if (!pairs || index === 0) return [index];
  const first = index % 2 ? index : index - 1;
  return first + 1 < count ? [first, first + 1] : [first];
}

/** The shape that most leaves have: width divided by height. */
export function usualRatio(leaves: Leaf[]): number {
  const counts = new Map<string, number>();
  let best = '1';
  for (const { width, height } of leaves) {
    const key = (width / height).toFixed(2);
    counts.set(key, (counts.get(key) ?? 0) + 1);
    if (counts.get(key)! > (counts.get(best) ?? 0)) best = key;
  }
  const leaf = leaves.find(({ width, height }) => (width / height).toFixed(2) === best);
  return leaf ? leaf.width / leaf.height : 1;
}

/** The pages of the PDF on some leaves, each once, in order. */
export function pagesOf(leaves: Leaf[], indexes: number[]): number[] {
  return [...new Set(indexes.map((i) => leaves[i]!.page))].sort((a, b) => a - b);
}
