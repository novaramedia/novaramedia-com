import test, { beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import {
  getLocalStorageItem,
  setLocalStorageItem,
  removeLocalStorageItem,
  hasLocalStorageItem,
  clearLocalStorage,
} from './localStorage.js';

const DAY = 24 * 60 * 60 * 1000;

// Minimal in-memory stand-in for the browser's localStorage.
const createStorage = () => {
  const items = new Map();

  return {
    getItem: (key) => (items.has(key) ? items.get(key) : null),
    setItem: (key, value) => items.set(key, String(value)),
    removeItem: (key) => items.delete(key),
    clear: () => items.clear(),
  };
};

const useStorage = (storage) => {
  Object.defineProperty(globalThis, 'localStorage', {
    value: storage,
    configurable: true,
    writable: true,
  });
};

beforeEach(() => {
  useStorage(createStorage());
});

test('a missing key reads as null', () => {
  assert.equal(getLocalStorageItem('missing'), null);
  assert.equal(hasLocalStorageItem('missing'), false);
});

test('values without an expiry round-trip', () => {
  setLocalStorageItem('plain', { closed: true, count: 2 });

  assert.deepEqual(getLocalStorageItem('plain'), { closed: true, count: 2 });
  assert.equal(hasLocalStorageItem('plain'), true);
});

test('a value with an expiry is returned without its expiry wrapper', (t) => {
  t.mock.timers.enable({ apis: ['Date'], now: 1_000_000 });

  setLocalStorageItem('timed', 'value', 7);

  assert.deepEqual(JSON.parse(localStorage.getItem('timed')), {
    value: 'value',
    expiresAt: 1_000_000 + 7 * DAY,
  });
  assert.equal(getLocalStorageItem('timed'), 'value');
});

test('a value is kept up to its expiry time and removed after it', (t) => {
  t.mock.timers.enable({ apis: ['Date'], now: 0 });

  setLocalStorageItem('timed', 'value', 1);

  t.mock.timers.setTime(DAY);
  assert.equal(getLocalStorageItem('timed'), 'value');

  t.mock.timers.setTime(DAY + 1);
  assert.equal(getLocalStorageItem('timed'), null);
  assert.equal(localStorage.getItem('timed'), null);
  assert.equal(hasLocalStorageItem('timed'), false);
});

test('primitive values without an expiry round-trip', () => {
  setLocalStorageItem('number', 2);
  setLocalStorageItem('string', 'text');
  setLocalStorageItem('boolean', false);

  assert.equal(getLocalStorageItem('number'), 2);
  assert.equal(getLocalStorageItem('string'), 'text');
  assert.equal(getLocalStorageItem('boolean'), false);
});

test('remove and clear delete stored values', () => {
  setLocalStorageItem('a', 1);
  setLocalStorageItem('b', 2);

  removeLocalStorageItem('a');
  assert.equal(getLocalStorageItem('a'), null);
  assert.equal(getLocalStorageItem('b'), 2);

  clearLocalStorage();
  assert.equal(getLocalStorageItem('b'), null);
});

test('a stored value that is not JSON reads as null', (t) => {
  t.mock.method(console, 'warn', () => {});
  localStorage.setItem('broken', '{not json');

  assert.equal(getLocalStorageItem('broken'), null);
});

test('storage that throws (blocked or full) never throws to the caller', (t) => {
  const warn = t.mock.method(console, 'warn', () => {});
  const fail = () => {
    throw new Error('storage unavailable');
  };

  useStorage({ getItem: fail, setItem: fail, removeItem: fail, clear: fail });

  assert.equal(getLocalStorageItem('key'), null);
  assert.equal(hasLocalStorageItem('key'), false);
  assert.doesNotThrow(() => setLocalStorageItem('key', 'value'));
  assert.doesNotThrow(() => removeLocalStorageItem('key'));
  assert.doesNotThrow(() => clearLocalStorage());
  assert.equal(warn.mock.callCount(), 5);
});
