/** Arabic, Hebrew and their neighbours, also as joined shapes. */
const RIGHT_TO_LEFT = /[\u0590-\u08FF\uFB1D-\uFDFF\uFE70-\uFEFC]/;
const SHAPES = /[\uFB1D-\uFDFF\uFE70-\uFEFC]+/g;

/** A run of text, as PDF.js gives it. */
export interface Run { str: string; dir: string; transform: number[]; width: number; fontName: string; hasEOL: boolean }
interface Content { items: (Run | { type?: string })[]; styles: Record<string, { ascent?: number; descent?: number }> }
interface Box { left: number; top: number; right: number; bottom: number }
interface Found extends Box { text: string; gone?: Found }

/** Text, left, top, right and bottom. */
export type Placed = [string, number, number, number, number];

/**
 * The words of a page and their boxes, in points from the top left corner of
 * the page as it is seen. PDF.js gives runs of text, which hold several words
 * or half a one.
 *
 * @param viewport of the page, at scale 1
 * @param unit userUnit of the page
 */
export function wordsOf({ items, styles }: Content, viewport: { transform: number[] }, unit = 1): Placed[] {
  const words: Found[] = [];
  let before: Found[] = [];
  for (const item of items) {
    if (!('str' in item)) continue;
    // A run of nothing but spaces ends the word before it.
    if (!item.str.trim()) {
      if (item.str) before = [];
      continue;
    }
    const found = split(item, styles[item.fontName] ?? {}, viewport.transform, unit);
    join(before, found);
    words.push(...found.filter((word) => !word.gone));
    before = item.hasEOL ? [] : found.map((word) => word.gone ?? word);
  }
  const short = (value: number): number => Math.round(value * 100) / 100;
  return words.map(({ text, left, top, right, bottom }) => [text, short(left), short(top), short(right), short(bottom)]);
}

function split(item: Run, { ascent = 0.8, descent = -0.2 }: { ascent?: number; descent?: number }, view: number[], unit: number): Found[] {
  const [a, b, c, d, e, f] = item.transform as [number, number, number, number, number, number];
  const turn = (x: number, y: number): [number, number] => [view[0]! * x + view[2]! * y, view[1]! * x + view[3]! * y];
  const along = turn(a, b);
  const up = turn(c, d);
  const [x, y] = turn(e, f).map((n, i) => n + view[4 + i]!) as [number, number];
  const size = Math.hypot(...along) || 1;
  const length = item.width * unit / size;
  const rtl = item.dir === 'rtl' || RIGHT_TO_LEFT.test(item.str);
  const letters = item.str.length;
  return [...item.str.matchAll(/\S+/g)].map((match) => {
    // How wide each letter is drawn is not known, so all count the same.
    let from = match.index / letters;
    let to = (match.index + match[0].length) / letters;
    if (rtl) [from, to] = [1 - to, 1 - from];
    const corners = [from, to].flatMap((part) => [ascent || 0.8, descent || -0.2].map((h): [number, number] => [
      x + along[0] * length * part + up[0] * h, y + along[1] * length * part + up[1] * h,
    ]));
    const [xs, ys] = [0, 1].map((i) => corners.map((corner) => corner[i]!)) as [number[], number[]];
    return {
      text: match[0].replace(SHAPES, (shapes) => shapes.normalize('NFKC').replace(/\s/g, '')),
      left: Math.min(...xs), right: Math.max(...xs), top: Math.min(...ys), bottom: Math.max(...ys),
    };
  });
}

/** Puts words together that were cut in two, for example where the font changes. */
function join(before: Found[], found: Found[]): void {
  for (const word of found) {
    const other = before.find((one) => {
      const height = Math.min(one.bottom - one.top, word.bottom - word.top);
      const gap = Math.max(one.left, word.left) - Math.min(one.right, word.right);
      return Math.abs(one.top + one.bottom - word.top - word.bottom) < height * 0.7 && gap < height * 0.08 && gap > height * -0.3;
    });
    if (!other) continue;
    const first = other.left <= word.left !== RIGHT_TO_LEFT.test(other.text + word.text);
    other.text = first ? other.text + word.text : word.text + other.text;
    for (const side of ['left', 'top'] as const) other[side] = Math.min(other[side], word[side]);
    for (const side of ['right', 'bottom'] as const) other[side] = Math.max(other[side], word[side]);
    word.gone = other;
  }
}
