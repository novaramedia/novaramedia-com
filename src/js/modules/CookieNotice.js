import {
  ACCEPTED,
  REJECTED,
  COOKIE_CHOICE_EVENT,
  getCookieChoice,
  setCookieChoice,
} from '../functions/cookieChoice.js';

/**
 * Cookie notice in the bottom bar: shown until the visitor accepts or rejects,
 * and reopened from the footer's "Cookie settings" button.
 */
export class CookieNotice {
  constructor() {
    this.notice = document.getElementById('cookie-notice');
  }

  onReady() {
    if (!this.notice) {
      return;
    }

    this.bind();
    this.notice.hidden = getCookieChoice() !== null;
  }

  bind() {
    this.notice
      .querySelector('.cookie-notice__accept')
      .addEventListener('click', () => setCookieChoice(ACCEPTED));

    this.notice
      .querySelector('.cookie-notice__reject')
      .addEventListener('click', () => setCookieChoice(REJECTED));

    // Also fires when all cookies are allowed from an embed.
    document.addEventListener(COOKIE_CHOICE_EVENT, () => {
      this.notice.hidden = true;
    });

    document.querySelectorAll('.js-cookie-settings').forEach((button) => {
      button.addEventListener('click', () => {
        this.notice.hidden = false;
        this.notice.querySelector('.cookie-notice__reject').focus();
      });
    });
  }
}
