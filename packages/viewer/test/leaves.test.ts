import assert from 'node:assert/strict';
import { test } from 'node:test';
import { openWith, pagesOf, toLeaves, usualRatio } from '../src/leaves.ts';

const page = { width: 600, height: 800 };
const double = { width: 1200, height: 800 };

test('double pages are split where the other pages are half as wide', () => {
  const ltr = toLeaves([page, double, page], 'ltr');
  assert.deepEqual(ltr.map((leaf) => [leaf.page, leaf.half, leaf.width]), [[1, null, 600], [2, 'left', 600], [2, 'right', 600], [3, null, 600]]);
  const rtl = toLeaves([page, double, page], 'rtl');
  assert.deepEqual(rtl.map((leaf) => leaf.half), [null, 'right', 'left', null], 'Arabic is read from the right half on');
});

test('slides and wide tables stay whole, unless asked otherwise', () => {
  assert.equal(toLeaves([double, double], 'ltr').length, 2);
  assert.equal(toLeaves([page, { width: 2000, height: 800 }], 'ltr').length, 2);
  assert.equal(toLeaves([double, double], 'ltr', 'split').length, 4);
  assert.equal(toLeaves([page, double], 'ltr', 'keep').length, 2);
});

test('the cover lies alone, then pages lie in pairs', () => {
  const spreads = (count: number): number[][] => Array.from({ length: count }, (_, i) => openWith(i, count, true));
  assert.deepEqual(spreads(4), [[0], [1, 2], [1, 2], [3]]);
  assert.deepEqual(spreads(5), [[0], [1, 2], [1, 2], [3, 4], [3, 4]]);
  assert.deepEqual(openWith(2, 5, false), [2]);
});

test('a book has the shape of most pages, and names each page once', () => {
  const leaves = toLeaves([{ width: 700, height: 700 }, page, double, page], 'ltr');
  assert.equal(usualRatio(leaves), 0.75);
  assert.deepEqual(pagesOf(leaves, [2, 3]), [3]);
  assert.deepEqual(pagesOf(leaves, [1, 2]), [2, 3]);
});
