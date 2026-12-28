import { randomBytes } from 'node:crypto';

const LEVELS = [30, 90, 150, 210];

/** The colour that marks a page, and with `right` the right half of a double page. */
export const colour = (page: number, right = false): number[] => {
  const code = page + (right ? 32 : 0);
  return [code % 4, Math.floor(code / 4) % 4, Math.floor(code / 16) % 4].map((digit) => LEVELS[digit]!);
};

export interface Made { width?: number; height?: number; /** Two pages on one. */ double?: boolean }

/**
 * A PDF whose pages are filled with their own colour, with a white square at
 * the top left, which shows whether a page is mirrored. "weight" adds bytes to
 * every page that must be downloaded to draw it.
 */
export function makePdf(pages: Made[], weight = 0): Buffer {
  const objects: Buffer[] = [Buffer.from('<< /Type /Catalog /Pages 2 0 R >>'), Buffer.alloc(0)];
  const add = (body: string | Buffer): number => objects.push(Buffer.from(body));
  const stream = (data: Buffer): Buffer => Buffer.concat([Buffer.from(`<< /Length ${data.length} >>\nstream\n`), data, Buffer.from('\nendstream')]);
  const kids = pages.map(({ width = 600, height = 800, double = false }, i) => {
    const fill = (right: boolean, x: number, w: number): string => (
      `${colour(i + 1, right).map((c) => c / 255).join(' ')} rg ${x} 0 ${w} ${height} re f 1 1 1 rg ${x} ${height - 160} 120 160 re f\n`);
    // A comment is read, and drawn as nothing.
    const ballast = weight ? `%${randomBytes(weight / 2).toString('hex')}\n` : '';
    const content = add(stream(Buffer.from(ballast + (double ? fill(false, 0, width / 2) + fill(true, width / 2, width / 2) : fill(false, 0, width)))));
    return add(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${width} ${height}] /Contents ${content} 0 R /Resources << >> >>`);
  });
  objects[1] = Buffer.from(`<< /Type /Pages /Kids [${kids.map((k) => `${k} 0 R`).join(' ')}] /Count ${kids.length} >>`);

  const pieces = [Buffer.from('%PDF-1.5\n')];
  let length = pieces[0]!.length;
  const offsets = objects.map((body, i) => {
    const at = length;
    const piece = Buffer.concat([Buffer.from(`${i + 1} 0 obj\n`), body, Buffer.from('\nendobj\n')]);
    pieces.push(piece);
    length += piece.length;
    return at;
  });
  pieces.push(Buffer.from(`xref\n0 ${objects.length + 1}\n0000000000 65535 f \n${offsets.map((o) => `${String(o).padStart(10, '0')} 00000 n \n`).join('')}`
    + `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${length}\n%%EOF\n`));
  return Buffer.concat(pieces);
}
