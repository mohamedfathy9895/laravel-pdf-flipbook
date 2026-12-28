import assert from 'node:assert/strict';
import { readdirSync } from 'node:fs';
import { test } from 'node:test';
import { placeOn, safeAddress } from '../src/links.ts';
import { localeFor, locales } from '../src/locales/index.ts';
import { firstNumber, pageList } from '../src/numbers.ts';

test('reads page numbers as people type them', () => {
  assert.equal(firstNumber(' 12-13 '), 12);
  assert.equal(firstNumber('صفحة ٤٢'), 42);
  assert.equal(firstNumber('۷'), 7);
  assert.equal(firstNumber('cover'), null);
  assert.deepEqual(pageList('1-3, 8', 10), [1, 2, 3, 8]);
  assert.deepEqual(pageList('٨، ١–٣، 2,', 10), [1, 2, 3, 8]);
  assert.deepEqual(pageList('5-4', 10), [4, 5]);
  for (const wrong of ['', 'all', '0', '3-11', '1-', '1.5', '1 2', '9999999999999999999']) assert.equal(pageList(wrong, 10), null, wrong);
});

test('only safe addresses are opened', () => {
  assert.equal(safeAddress('https://example.com/a?b=c'), 'https://example.com/a?b=c');
  assert.equal(safeAddress('mailto:me@example.com'), 'mailto:me@example.com');
  assert.equal(safeAddress('tel:+20123'), 'tel:+20123');
  for (const bad of ['javascript:alert(1)', ' JavaScript:alert(1)', 'java\nscript:alert(1)', 'data:text/html,x', 'file:///etc/passwd', 'ftp://example.com/', 'vbscript:x', 'blob:https://example.com/1', '/here', '', undefined, 7]) {
    assert.equal(safeAddress(bad), null, String(bad));
  }
});

test('places links on whole and half pages', () => {
  assert.deepEqual(placeOn(null, [100, 700, 300, 600], 1000, 1000), { left: 0.1, top: 0.6, width: 0.3 - 0.1, height: 0.7 - 0.6 });
  assert.deepEqual(placeOn('left', [250, 0, 750, 500], 1000, 1000), { left: 0.5, top: 0, width: 0.5, height: 0.5 });
  assert.deepEqual(placeOn('right', [250, 0, 750, 500], 1000, 1000), { left: 0, top: 0, width: 0.5, height: 0.5 });
  assert.equal(placeOn('right', [100, 0, 400, 500], 1000, 1000), null);
  assert.equal(placeOn(null, [100, 100, 100, 500], 1000, 1000), null);
});

test('every language is listed, and complete', () => {
  const files = readdirSync(new URL('../src/locales/', import.meta.url)).map((file) => file.replace('.ts', '')).filter((name) => !['index', 'strings'].includes(name));
  assert.deepEqual(Object.keys(locales).sort(), files.sort());
  for (const [name, strings] of Object.entries(locales)) {
    assert.deepEqual(Object.keys(strings).sort(), Object.keys(locales.en!).sort(), name);
    assert.ok(strings.nowPages([2, 3], 9).includes('3') && strings.nowPages([2], 9).includes('2'), name);
  }
  assert.equal(localeFor('ar-EG').name, 'ar');
  assert.equal(localeFor('xx').name, 'en');
  assert.equal(localeFor('').name, 'en');
});
