/** Numbers as people type them: also with Arabic and Persian digits. */
export const plainDigits = (text: string): string => text
  .replace(/[٠-٩]/g, (digit) => String(digit.charCodeAt(0) - 0x660))
  .replace(/[۰-۹]/g, (digit) => String(digit.charCodeAt(0) - 0x6f0));

/** The first number in a text, or null. */
export function firstNumber(text: string): number | null {
  const found = /\d+/.exec(plainDigits(text));
  return found ? Number(found[0]) : null;
}

/** The pages meant by a text such as "1-3, 8", in order. Null when it cannot be read or names a page that is not there. */
export function pageList(text: string, count: number): number[] | null {
  const pages = new Set<number>();
  for (const part of plainDigits(text).split(/[,،;؛]/)) {
    if (!part.trim()) continue;
    const range = /^\s*(\d+)\s*(?:[-–—]\s*(\d+)\s*)?$/.exec(part);
    if (!range) return null;
    const [one, two] = [Number(range[1]), Number(range[2] ?? range[1])];
    const [from, to] = [Math.min(one, two), Math.max(one, two)];
    if (from < 1 || to > count) return null;
    for (let page = from; page <= to; page++) pages.add(page);
  }
  return pages.size ? [...pages].sort((a, b) => a - b) : null;
}
