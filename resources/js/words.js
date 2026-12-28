/** Arabic, Hebrew and their neighbours, also as joined shapes. */
const RIGHT_TO_LEFT = /[\u0590-\u08FF\uFB1D-\uFDFF\uFE70-\uFEFC]/;
const SHAPES = /[\uFB1D-\uFDFF\uFE70-\uFEFC]+/g;

/**
 * The words of a page and their boxes, from what PDF.js read: lists of text,
 * left, top, right and bottom, in points from the top left corner of the page as
 * it is seen. PDF.js gives runs of text, which hold several words or half a one.
 *
 * @param {{ items: object[], styles: object }} content of page.getTextContent()
 * @param {{ transform: number[], scale: number }} viewport of the page, at scale 1
 * @param {number} [unit] userUnit of the page
 */
export function wordsOf({ items, styles }, viewport, unit = 1) {
  const words = [];
  let before = [];
  for (const item of items) {
    if (typeof item.str !== 'string') continue;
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
  return words.map(({ text, left, top, right, bottom }) => [text, ...[left, top, right, bottom].map((n) => Math.round(n * 100) / 100)]);
}

function split(item, { ascent = 0.8, descent = -0.2 }, view, unit) {
  const [a, b, c, d, e, f] = item.transform;
  const turn = (x, y) => [view[0] * x + view[2] * y, view[1] * x + view[3] * y];
  const along = turn(a, b);
  const up = turn(c, d);
  const [x, y] = turn(e, f).map((n, i) => n + view[4 + i]);
  const size = Math.hypot(...along) || 1;
  const length = item.width * unit / size;
  const rtl = item.dir === 'rtl' || RIGHT_TO_LEFT.test(item.str);
  const letters = item.str.length;
  return [...item.str.matchAll(/\S+/g)].map((match) => {
    // How wide each letter is drawn is not known, so all count the same.
    let from = match.index / letters;
    let to = (match.index + match[0].length) / letters;
    if (rtl) [from, to] = [1 - to, 1 - from];
    const corners = [from, to].flatMap((part) => [ascent || 0.8, descent || -0.2].map((h) => [
      x + along[0] * length * part + up[0] * h, y + along[1] * length * part + up[1] * h,
    ]));
    const [xs, ys] = [0, 1].map((i) => corners.map((corner) => corner[i]));
    return {
      text: match[0].replace(SHAPES, (shapes) => shapes.normalize('NFKC').replace(/\s/g, '')),
      left: Math.min(...xs), right: Math.max(...xs), top: Math.min(...ys), bottom: Math.max(...ys),
    };
  });
}

/** Puts words together that were cut in two, for example where the font changes. */
function join(before, found) {
  for (const word of found) {
    const other = before.find((one) => {
      const height = Math.min(one.bottom - one.top, word.bottom - word.top);
      const gap = Math.max(one.left, word.left) - Math.min(one.right, word.right);
      return Math.abs(one.top + one.bottom - word.top - word.bottom) < height * 0.7 && gap < height * 0.08 && gap > height * -0.3;
    });
    if (!other) continue;
    const first = other.left <= word.left !== RIGHT_TO_LEFT.test(other.text + word.text);
    other.text = first ? other.text + word.text : word.text + other.text;
    for (const side of ['left', 'top']) other[side] = Math.min(other[side], word[side]);
    for (const side of ['right', 'bottom']) other[side] = Math.max(other[side], word[side]);
    word.gone = other;
  }
}
