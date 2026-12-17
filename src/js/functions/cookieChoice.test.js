import test, { beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import {
  ACCEPTED,
  REJECTED,
  COOKIE_CHOICE_EVENT,
  getCookieChoice,
  getCookieDomain,
  setCookieChoice,
} from './cookieChoice.js';

let written;
let gtagCalls;
let cleared;
let events;

beforeEach(() => {
  written = [];
  gtagCalls = [];
  cleared = 0;
  events = [];

  let jar = '';
  globalThis.document = {
    get cookie() {
      return jar;
    },
    set cookie(value) {
      written.push(value);
      jar = value.split(';')[0];
    },
    dispatchEvent: (event) => events.push(event),
  };
  globalThis.window = {
    location: { hostname: 'novaramedia.com', protocol: 'https:' },
    gtag: (...args) => gtagCalls.push(args),
    nmClearAnalyticsCookies: () => (cleared += 1),
  };
});

test('the choice is shared across novaramedia.com hosts only', () => {
  assert.equal(getCookieDomain('novaramedia.com'), '.novaramedia.com');
  assert.equal(getCookieDomain('donate.novaramedia.com'), '.novaramedia.com');
  assert.equal(getCookieDomain('novaramediacom.local'), undefined);
  assert.equal(getCookieDomain('notnovaramedia.com'), undefined);
});

test('no stored choice, or an unknown value, reads as null', () => {
  assert.equal(getCookieChoice(), null);

  document.cookie = 'cookie-choice=true';
  assert.equal(getCookieChoice(), null);
});

test('accepting stores the choice and grants analytics only', () => {
  setCookieChoice(ACCEPTED);

  assert.equal(getCookieChoice(), ACCEPTED);
  assert.match(written[0], /domain=\.novaramedia\.com/);
  assert.deepEqual(gtagCalls, [
    ['consent', 'update', { analytics_storage: 'granted' }],
  ]);
  assert.equal(cleared, 0);
  assert.equal(events[0].type, COOKIE_CHOICE_EVENT);
  assert.deepEqual(events[0].detail, { choice: ACCEPTED });
});

test('rejecting denies analytics and clears its cookies', () => {
  setCookieChoice(REJECTED);

  assert.equal(getCookieChoice(), REJECTED);
  assert.deepEqual(gtagCalls, [
    ['consent', 'update', { analytics_storage: 'denied' }],
  ]);
  assert.equal(cleared, 1);
});

test('the choice still applies when Google tags are blocked', () => {
  delete window.gtag;

  setCookieChoice(ACCEPTED);

  assert.equal(getCookieChoice(), ACCEPTED);
  assert.equal(events.length, 1);
});
