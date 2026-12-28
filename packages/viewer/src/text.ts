import { wordsOf } from './words.ts';

/** A word, then its left, top, width and height as shares of the page. */
export type Located = [string, number, number, number, number];
/** The words of a line, in the order in which they are read. */
export type Line = Located[];

/** Letters that people write in more than one way: the same list as in src/Extraction/PlainText.php. */
const SAME: Record<string, string> = {
  أ: 'ا', إ: 'ا', آ: 'ا', ٱ: 'ا', ى: 'ي', ئ: 'ي', ی: 'ي', ؤ: 'و', ة: 'ه', ک: 'ك',
  ß: 'ss', æ: 'ae', œ: 'oe', ø: 'o', ł: 'l', đ: 'd', ı: 'i',
};
/** Joined to an Arabic word: and, so, with, as, for, the. */
const PREFIX = '(?:[وف]?[بكل]?(?:ال|ل)?)';
const UNSPACED = /[\p{sc=Han}\p{sc=Hiragana}\p{sc=Katakana}\p{sc=Thai}\p{sc=Lao}\p{sc=Khmer}\p{sc=Myanmar}]/u;

/** Text without accents, vowel marks, capitals and signs, for comparing. */
export function plain(text: string): string {
  return text.normalize('NFKD').toLowerCase()
    .replace(/[\p{Mn}\u0640\u00AD\u200B-\u200F\u202A-\u202E\u2060-\u2069\uFEFF]+/gu, '').normalize('NFC')
    .replace(/[أإآٱىئیؤةکßæœøłđı]/g, (letter) => SAME[letter]!)
    .replace(/[٠-٩]/g, (digit) => String(digit.charCodeAt(0) - 0x660)).replace(/[۰-۹]/g, (digit) => String(digit.charCodeAt(0) - 0x6F0))
    .replace(/[^\p{L}\p{N}\p{Mc}]+/gu, ' ').trim();
}

/** Matches words that follow each other. The last one may be the beginning of a longer word. */
export function pattern(words: string[]): RegExp {
  const parts = words.map((word, i) => {
    const arabic = /[\u0621-\u06D3]/.test(word) && word.length >= 3;
    const anywhere = UNSPACED.test(word);
    // Without the Arabic "the", which changes when a letter is joined before it.
    const stem = word.startsWith('ال') && word.length >= 5 ? word.slice(2) : word;
    return `${anywhere ? '[^ ]*' : arabic ? PREFIX : ''}${stem}${anywhere || (i === words.length - 1 && word.length > 1) ? '[^ ]*' : ''}`;
  });
  return new RegExp(`(?<![^ ])${parts.join(' ')}(?![^ ])`, 'gu');
}

/** The lines of a page as PDF.js reads them, in the order in which the PDF holds them. */
export function linesOf(content: Parameters<typeof wordsOf>[0], viewport: { transform: number[]; width: number; height: number }, unit = 1): Line[] {
  const lines: Line[] = [];
  let line: { middle: number; height: number } | null = null;
  for (const [text, left, top, right, bottom] of wordsOf(content, viewport, unit)) {
    const [middle, height] = [(top + bottom) / 2, bottom - top];
    if (!line || Math.abs(middle - line.middle) > Math.min(height, line.height) / 2) {
      lines.push([]);
      line = { middle, height };
    }
    lines.at(-1)!.push([text, left / viewport.width, top / viewport.height, (right - left) / viewport.width, height / viewport.height]);
  }
  return lines;
}

/** Boxes around words that are given by their number: one for the neighbours in a line. */
export function boxes(lines: Line[], numbers: Set<number>): [number, number, number, number][] {
  const found: [number, number, number, number][] = [];
  let number = 0;
  for (const line of lines) {
    let open = false;
    for (const [, x, y, width, height] of line) {
      const wanted = numbers.has(number++);
      const last = found.at(-1);
      if (wanted && open && last) {
        const [left, top] = [Math.min(last[0], x), Math.min(last[1], y)];
        found[found.length - 1] = [left, top, Math.max(last[0] + last[2], x + width) - left, Math.max(last[1] + last[3], y + height) - top];
      } else if (wanted) {
        found.push([x, y, width, height]);
      }
      open = wanted;
    }
  }
  return found;
}
