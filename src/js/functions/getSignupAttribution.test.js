import test from 'node:test';
import assert from 'node:assert/strict';
import getSignupAttribution from './getSignupAttribution.js';

// Stand-ins for the two browser globals the function reads. The anchor
// mimics the browser's hostname parsing closely enough for a referrer URL.
const setPage = ({ pathname = '/', search = '', referrer = '' } = {}) => {
  globalThis.window = { location: { pathname, search } };
  globalThis.document = {
    referrer,
    createElement: () => ({
      set href(value) {
        this.hostname = URL.canParse(value) ? new URL(value).hostname : '';
      },
    }),
  };
};

test('a page with no query string or referrer yields only the page path', () => {
  setPage({ pathname: '/support/' });

  assert.deepEqual(getSignupAttribution(), { nm_page: '/support/' });
});

test('the referrer is reduced to its hostname', () => {
  setPage({ referrer: 'https://news.example.com/some/article?id=1#top' });

  assert.equal(getSignupAttribution().nm_ref, 'news.example.com');
});

test('utm parameters and the Mailchimp campaign ID are collected under nm_ names', () => {
  setPage({
    pathname: '/newsletters/',
    search:
      '?utm_source=mailchimp&utm_medium=email&utm_campaign=winter&utm_content=footer&mc_cid=abc123',
  });

  assert.deepEqual(getSignupAttribution(), {
    nm_page: '/newsletters/',
    nm_utm_source: 'mailchimp',
    nm_utm_medium: 'email',
    nm_utm_campaign: 'winter',
    nm_utm_content: 'footer',
    nm_mc_cid: 'abc123',
  });
});

test('the Mailchimp subscriber ID and unrelated parameters are never collected', () => {
  setPage({ search: '?mc_eid=person123&utm_term=keyword&fbclid=xyz&s=search' });

  assert.deepEqual(getSignupAttribution(), { nm_page: '/' });
});

test('empty and whitespace-only values are dropped', () => {
  setPage({ search: '?utm_source=&utm_medium=%20%20&utm_campaign=real' });

  assert.deepEqual(getSignupAttribution(), {
    nm_page: '/',
    nm_utm_campaign: 'real',
  });
});

test('values are trimmed and capped at 255 characters', () => {
  setPage({
    search: `?utm_source=%20padded%20&utm_campaign=${'x'.repeat(300)}`,
  });

  const fields = getSignupAttribution();

  assert.equal(fields.nm_utm_source, 'padded');
  assert.equal(fields.nm_utm_campaign.length, 255);
});
