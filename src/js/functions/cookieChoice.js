import Cookies from 'js-cookie';

const COOKIE_NAME = 'cookie-choice';
const COOKIE_DAYS = 182; // about six months, after which the notice asks again

export const ACCEPTED = 'accepted';
export const REJECTED = 'rejected';
export const COOKIE_CHOICE_EVENT = 'cookie-choice-made';

/**
 * Domain to store the choice on, so novaramedia.com and
 * donate.novaramedia.com share it. Other hosts (local, staging) keep their own.
 *
 * @param {string} hostname
 * @returns {string|undefined}
 */
export const getCookieDomain = (hostname) =>
  hostname === 'novaramedia.com' || hostname.endsWith('.novaramedia.com')
    ? '.novaramedia.com'
    : undefined;

/**
 * @returns {string|null} ACCEPTED, REJECTED, or null when no choice is stored
 */
export const getCookieChoice = () => {
  const choice = Cookies.get(COOKIE_NAME);

  return choice === ACCEPTED || choice === REJECTED ? choice : null;
};

/**
 * Store the visitor's choice, apply it to Google tags and tell the page.
 *
 * gtag and nmClearAnalyticsCookies come from partials/header/cookie-consent.php.
 *
 * @param {string} choice ACCEPTED or REJECTED
 */
export const setCookieChoice = (choice) => {
  Cookies.set(COOKIE_NAME, choice, {
    expires: COOKIE_DAYS,
    domain: getCookieDomain(window.location.hostname),
    sameSite: 'Lax',
    secure: window.location.protocol === 'https:',
  });

  if (window.gtag) {
    window.gtag('consent', 'update', {
      analytics_storage: choice === ACCEPTED ? 'granted' : 'denied',
    });
  }

  if (choice !== ACCEPTED && window.nmClearAnalyticsCookies) {
    window.nmClearAnalyticsCookies();
  }

  document.dispatchEvent(
    new CustomEvent(COOKIE_CHOICE_EVENT, { detail: { choice } })
  );
};
