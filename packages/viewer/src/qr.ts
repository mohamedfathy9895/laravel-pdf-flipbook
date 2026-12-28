import { encode } from 'uqr';

const EDGE = 4;

/** The black squares of a QR code, row by row, without its white edge. */
export function qrCode(text: string): boolean[][] {
  return encode(text, { ecc: 'M', border: 0 }).data;
}

/** A QR code as a picture whose sharpness does not depend on its size. Its text is not read out. */
export function qrPicture(text: string): SVGSVGElement {
  const rows = qrCode(text);
  const space = 'http://www.w3.org/2000/svg';
  const side = rows.length + EDGE * 2;
  const svg = document.createElementNS(space, 'svg');
  svg.setAttribute('xmlns', space);
  svg.setAttribute('viewBox', `0 0 ${side} ${side}`);
  svg.setAttribute('shape-rendering', 'crispEdges');
  svg.setAttribute('aria-hidden', 'true');
  const paper = document.createElementNS(space, 'rect');
  for (const [name, value] of Object.entries({ width: side, height: side, fill: '#fff' })) paper.setAttribute(name, String(value));
  const ink = document.createElementNS(space, 'path');
  ink.setAttribute('d', rows.flatMap((row, y) => row.flatMap((black, x) => (black ? [`M${x + EDGE} ${y + EDGE}h1v1h-1z`] : []))).join(''));
  svg.append(paper, ink);
  return svg;
}

/** The same as a PNG for documents and slides, at least 1000 pixels wide. */
export async function qrFile(text: string): Promise<Blob> {
  const rows = qrCode(text);
  const side = rows.length + EDGE * 2;
  const unit = Math.ceil(1000 / side);
  const canvas = Object.assign(document.createElement('canvas'), { width: side * unit, height: side * unit });
  const context = canvas.getContext('2d')!;
  context.fillStyle = '#fff';
  context.fillRect(0, 0, canvas.width, canvas.height);
  context.fillStyle = '#000';
  rows.forEach((row, y) => row.forEach((black, x) => { if (black) context.fillRect((x + EDGE) * unit, (y + EDGE) * unit, unit, unit); }));
  return new Promise((resolve, reject) => { canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('The QR code could not be drawn.')))); });
}

/** Saves it on the device of whoever asked. */
export async function saveQr(text: string, name: string): Promise<void> {
  const href = URL.createObjectURL(await qrFile(text));
  Object.assign(document.createElement('a'), { href, download: `${name.replace(/[\\/:*?"<>|\s]+/g, ' ').trim() || 'qr'}.png` }).click();
  // Not at once: the browser may not have begun to read it.
  setTimeout(() => URL.revokeObjectURL(href), 60_000);
}
