import test from 'node:test';
import assert from 'node:assert/strict';
import numberWithCommas from './numberWithCommas.js';

test('numbers under a thousand are unchanged', () => {
  assert.equal(numberWithCommas(0), '0');
  assert.equal(numberWithCommas(999), '999');
});

test('thousands are separated with commas', () => {
  assert.equal(numberWithCommas(1000), '1,000');
  assert.equal(numberWithCommas(12345), '12,345');
  assert.equal(numberWithCommas(1234567), '1,234,567');
});

test('numeric strings are accepted', () => {
  assert.equal(numberWithCommas('25000'), '25,000');
});

test('negative numbers keep their sign', () => {
  assert.equal(numberWithCommas(-1234567), '-1,234,567');
});
