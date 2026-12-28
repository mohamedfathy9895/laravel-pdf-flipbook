import assert from 'node:assert/strict';
import { test } from 'node:test';
import { boxes, pattern, plain, type Line } from '../src/text.ts';

test('the same plain text as on the server', () => {
  // The cases of tests/Unit/PlainTextTest.php.
  for (const [text, expected] of [['Café — “Über” Straße, No. 5!', 'cafe uber strasse no 5'], ['أَوَّلًا، إلى الآنَ', 'اولا الي الان'], ['مـــدرسةٌ ومسؤول', 'مدرسه ومسوول'],
    ['ﻻ ﷲ', 'لا الله'], ['٢٠٢٧ ۱۲', '2027 12'], ['ﬁne\u00ADprint x\u200Fy', 'fineprint xy'], ['日本語 Ελλάδα', '日本語 ελλαδα']] as const) {
    assert.equal(plain(text), expected);
    assert.equal(plain(expected), expected);
  }
});

test('the same words are found as on the server', () => {
  const finds = (query: string, text: string): boolean => plain(text).search(pattern(plain(query).split(' '))) >= 0;
  for (const [query, text, expected] of [['cat', 'a catalogue', true], ['ucation', 'education', false], ['5', '50', false], ['new york', 'New York.', true], ['york new', 'new york', false],
    ['المعلم', 'والمُعلِّمُ', true], ['الكتاب', 'وللكتاب', true], ['قاهرة', 'بالقاهرة', true], ['図書館', '新しい図書館', true], ['لد', 'ولد', false]] as const) {
    assert.equal(finds(query, text), expected, `${query} in ${text}`);
  }
});

test('neighbours in a line get one box', () => {
  const lines: Line[] = [[['a', 0.5, 0.1, 0.1, 0.1], ['b', 0.25, 0.1, 0.125, 0.1]], [['c', 0.5, 0.25, 0.1, 0.1]]];
  assert.deepEqual(boxes(lines, new Set([0, 1, 2])), [[0.25, 0.1, 0.35, 0.1], [0.5, 0.25, 0.1, 0.1]]);
  assert.deepEqual(boxes(lines, new Set([1])), [[0.25, 0.1, 0.125, 0.1]]);
});
