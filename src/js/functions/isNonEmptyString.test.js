import test from 'node:test';
import assert from 'node:assert/strict';
import isNonEmptyString from './isNonEmptyString.js';

test('a string with content is non-empty', () => {
  assert.equal(isNonEmptyString('a'), true);
  assert.equal(isNonEmptyString('  padded  '), true);
});

test('empty and whitespace-only strings are empty', () => {
  assert.equal(isNonEmptyString(''), false);
  assert.equal(isNonEmptyString('   '), false);
  assert.equal(isNonEmptyString('\n\t'), false);
});

test('non-strings are never non-empty strings', () => {
  [undefined, null, 0, 42, true, [], ['a'], {}].forEach((value) => {
    assert.equal(isNonEmptyString(value), false);
  });
});
