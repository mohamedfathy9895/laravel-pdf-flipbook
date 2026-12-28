import { randomBytes } from 'node:crypto';

const LEVELS = [30, 90, 150, 210];

/** The colour that marks a page, and with `right` the right half of a double page. */
export const colour = (page: number, right = false): number[] => {
  const code = page + (right ? 32 : 0);
  return [code % 4, Math.floor(code / 4) % 4, Math.floor(code / 16) % 4].map((digit) => LEVELS[digit]!);
};

export interface Made {
  width?: number;
  height?: number;
  /** Two pages on one. */
  double?: boolean;
  text?: string;
  /** Areas in PDF units from the bottom left, and what they do, as written in a PDF. @3 stands for page 3. */
  links?: { rect: number[]; does: string }[];
}

/**
 * A PDF whose pages are filled with their own colour, with a white square at
 * the top left, which shows whether a page is mirrored. "weight" adds bytes to
 * every page that must be downloaded to draw it.
 */
export function makePdf(pages: Made[], weight = 0, outline: { title: string; page: number }[] = []): Buffer {
  const objects: Buffer[] = [Buffer.alloc(0), Buffer.alloc(0)];
  const add = (body: string | Buffer): number => objects.push(Buffer.from(body));
  const stream = (data: Buffer): Buffer => Buffer.concat([Buffer.from(`<< /Length ${data.length} >>\nstream\n`), data, Buffer.from('\nendstream')]);
  const kids = pages.map(({ width = 600, height = 800, double = false, text = '' }, i) => {
    const fill = (right: boolean, x: number, w: number): string => (
      `${colour(i + 1, right).map((c) => c / 255).join(' ')} rg ${x} 0 ${w} ${height} re f 1 1 1 rg ${x} ${height - 160} 120 160 re f\n`);
    // A comment is read, and drawn as nothing.
    const ballast = weight ? `%${randomBytes(weight / 2).toString('hex')}\n` : '';
    const content = add(stream(Buffer.from(ballast + (double ? fill(false, 0, width / 2) + fill(true, width / 2, width / 2) : fill(false, 0, width))
      + (text ? `0 0 0 rg BT /F 24 Tf 50 300 Td (${text}) Tj ET\n` : ''))));
    return add(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${width} ${height}] /Contents ${content} 0 R /Resources << /Font << /F << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> >> >> @links >>`);
  });
  const refer = (text: string): string => text.replace(/@(\d+)/g, (_, page) => `${kids[Number(page) - 1]} 0 R`);
  pages.forEach(({ links = [] }, i) => {
    const all = links.map(({ rect, does }) => `<< /Type /Annot /Subtype /Link /Rect [${rect.join(' ')}] ${refer(does)} >>`).join(' ');
    const at = kids[i]! - 1;
    objects[at] = Buffer.from(objects[at]!.toString().replace('@links', all ? `/Annots [${all}]` : ''));
  });
  const root = objects.length + 1;
  const list = outline.map(({ title, page }, i) => add(`<< /Title (${title}) /Parent ${root} 0 R /Dest [${kids[page - 1]} 0 R /Fit] ${i + 1 < outline.length ? `/Next ${root + i + 2} 0 R` : ''} ${i ? `/Prev ${root + i} 0 R` : ''} >>`));
  // Reserved below: the first line is object root + 1.
  if (list.length) objects.splice(root - 1, 0, Buffer.from(`<< /Type /Outlines /First ${root + 1} 0 R /Last ${root + list.length} 0 R /Count ${list.length} >>`));
  objects[0] = Buffer.from(`<< /Type /Catalog /Pages 2 0 R /Lang (en) ${list.length ? `/Outlines ${root} 0 R` : ''} /Dests << /last [${kids.at(-1)} 0 R /Fit] >> >>`);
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
