import assert from 'node:assert/strict';
import { test } from 'node:test';
import jsqr from 'jsqr';
import { networks } from '../src/networks/index.ts';
import { qrCode } from '../src/qr.ts';

/** What a phone would read, from a picture with four pixels for each square. */
function scan(text: string): string | undefined {
  const rows = qrCode(text);
  const side = (rows.length + 8) * 4;
  const pixels = new Uint8ClampedArray(side * side * 4).fill(255);
  for (let y = 0; y < side; y++) {
    for (let x = 0; x < side; x++) {
      if (rows[(y >> 2) - 4]?.[(x >> 2) - 4]) pixels.fill(0, (y * side + x) * 4, (y * side + x) * 4 + 3);
    }
  }
  return ((jsqr as unknown as { default?: typeof jsqr }).default ?? jsqr)(pixels, side, side)?.data;
}

test('QR codes hold short, long and Arabic links', () => {
  for (const link of ['https://example.com/s/abc2345', `https://example.com/read/${encodeURIComponent('العدد-الأول-من-المجلة')}?page=12`, `https://example.com/${'long'.repeat(150)}`]) {
    assert.equal(scan(link), link);
  }
});

test('the links to other sites hold the whole address and text', () => {
  const url = 'https://example.com/read/a?page=5&b=1#c';
  const text = 'Tea & "milk" = الشاي';
  for (const [name, { address }] of Object.entries(networks)) {
    const made = new URL(address(url, text));
    assert.ok(['https:', 'mailto:'].includes(made.protocol), name);
    const values = [...made.searchParams.values()];
    assert.ok(values.some((value) => value === url || value.endsWith(`\n${url}`)), name);
    if (!['facebook', 'linkedin'].includes(name)) assert.ok(values.some((value) => value.startsWith(text)), name);
  }
});
