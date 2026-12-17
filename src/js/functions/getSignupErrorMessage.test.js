import test from 'node:test';
import assert from 'node:assert/strict';
import getSignupErrorMessage from './getSignupErrorMessage.js';

const NO_RESPONSE =
  "Couldn't send. If you've tried a few times, wait a few minutes and try again";

test('status 0 (network failure or a hidden rate-limit response) gets the retry message', () => {
  assert.equal(
    getSignupErrorMessage({ status: 0, responseText: '' }),
    NO_RESPONSE
  );
});

test('a readable 429 gets the retry message, whatever its body says', () => {
  const jqXHR = {
    status: 429,
    responseText: JSON.stringify({ message: 'Too many requests' }),
  };

  assert.equal(getSignupErrorMessage(jqXHR), NO_RESPONSE);
});

test("the service's own message is shown for other errors", () => {
  const jqXHR = {
    status: 400,
    responseText: JSON.stringify({ message: 'Invalid email address' }),
  };

  assert.equal(getSignupErrorMessage(jqXHR), 'Invalid email address');
});

test('a response without a usable message falls back to the general error', () => {
  const bodies = [{}, { message: '' }, { message: 42 }, { message: null }];

  bodies.forEach((body) => {
    const jqXHR = { status: 500, responseText: JSON.stringify(body) };

    assert.equal(getSignupErrorMessage(jqXHR), 'General error');
  });
});

test('a body that is not JSON falls back to the general error', (t) => {
  // The function logs the parse failure; keep that out of the test output.
  t.mock.method(console, 'error', () => {});

  assert.equal(
    getSignupErrorMessage({
      status: 502,
      responseText: '<html>Bad gateway</html>',
    }),
    'General error'
  );
  assert.equal(getSignupErrorMessage({ status: 500 }), 'General error');
});
