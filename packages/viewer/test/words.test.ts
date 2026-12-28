// Words and their boxes, from runs of text as PDF.js gives them.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { wordsOf, type Run } from '../src/words.ts';

/** A page 800 points high, seen as it is. */
const upright = { transform: [1, 0, 0, -1, 0, 800] };
const styles = { f: { ascent: 0.8, descent: -0.2 } };
const run = (str: string, x: number, width: number, more: Partial<Run> = {}): Run => ({ str, dir: 'ltr', transform: [10, 0, 0, 10, x, 700], width, fontName: 'f', hasEOL: false, ...more });
const space = { str: ' ', dir: 'ltr', transform: [10, 0, 0, 10, 0, 700], width: 3, fontName: 'f', hasEOL: false };
const words = (...items: (Run | { type: string })[]) => wordsOf({ items, styles }, upright);

test('a run is cut into words, with their places from the top left', () => {
  assert.deepEqual(words(run('ab  cde', 100, 70)), [['ab', 100, 92, 120, 102], ['cde', 140, 92, 170, 102]]);
});

test('Arabic runs begin at the right', () => {
  assert.deepEqual(words(run('كتاب جديد', 100, 90, { dir: 'rtl' })), [['كتاب', 150, 92, 190, 102], ['جديد', 100, 92, 140, 102]]);
});

test('words that were cut in two are put together, in the order in which they are read', () => {
  assert.deepEqual(words(run('Hel', 100, 30), run('lo you', 130, 60)), [['Hello', 100, 92, 150, 102], ['you', 160, 92, 190, 102]]);
  // Drawn from the left and from the right.
  assert.deepEqual(words(run('اب', 100, 20), run('كت', 120, 20)), [['كتاب', 100, 92, 140, 102]]);
  assert.deepEqual(words(run('كت', 120, 20), run('اب', 100, 20)), [['كتاب', 100, 92, 140, 102]]);
  assert.deepEqual(words(run('a', 100, 10), run('b', 110, 10), run('c', 120, 10)), [['abc', 100, 92, 130, 102]]);
});

test('other words stay apart', () => {
  assert.equal(words(run('one', 100, 30), space, run('two', 130, 30)).length, 2, 'a space between them');
  assert.equal(words(run('one', 100, 30, { hasEOL: true }), run('two', 130, 30)).length, 2, 'the end of a line');
  assert.equal(words(run('one', 100, 30), run('two', 133, 30)).length, 2, 'a gap');
  assert.equal(words(run('one', 100, 30), run('two', 130, 30, { transform: [10, 0, 0, 10, 130, 690] })).length, 2, 'the next line');
});

test('joined shapes become plain letters', () => {
  assert.equal(words(run('\uFEDB\uFE98\uFE8E\uFE8F', 100, 40))[0]![0], 'كتاب');
});

test('pages that are shown turned, and larger units', () => {
  // A quarter turn clockwise: the text runs down.
  const turned = { transform: [0, 1, 1, 0, 0, 0] };
  assert.deepEqual(wordsOf({ items: [run('ab', 100, 20)], styles }, turned), [['ab', 698, 100, 708, 120]]);
  assert.deepEqual(wordsOf({ items: [run('ab', 100, 20)], styles }, { transform: [2, 0, 0, -2, 0, 1600] }, 2), [['ab', 200, 184, 240, 204]]);
});

test('marks and empty runs are left out', () => {
  assert.deepEqual(words({ type: 'beginMarkedContent' }, run('', 0, 0), run('a', 100, 10)).length, 1);
});
