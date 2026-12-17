import {
  ACCEPTED,
  COOKIE_CHOICE_EVENT,
  getCookieChoice,
  setCookieChoice,
} from '../functions/cookieChoice.js';

/**
 * Loads third-party embeds that nm_consent_gate_wrap() (PHP) holds back.
 *
 * Every gate loads when the visitor has accepted cookies. Otherwise each gate
 * offers two options: load that embed alone, which stores nothing, or allow all
 * cookies, which is the same as Accept on the cookie notice.
 */
export class EmbedConsent {
  constructor() {}

  onReady() {
    if (getCookieChoice() === ACCEPTED) {
      this.hydrateAllGates();
      return;
    }

    this.bind();
  }

  bind() {
    document.querySelectorAll('.embed-consent-gate').forEach((gate) => {
      gate
        .querySelector('.embed-consent-gate__load')
        .addEventListener('click', () => this.loadOne(gate));

      gate
        .querySelector('.embed-consent-gate__allow-all')
        .addEventListener('click', () => setCookieChoice(ACCEPTED));
    });

    document.addEventListener(COOKIE_CHOICE_EVENT, (event) => {
      if (event.detail.choice === ACCEPTED) {
        this.hydrateAllGates();
      }
    });
  }

  loadOne(gate) {
    this.hydrateGate(gate);
    this.announceHydrated();

    // The pressed button is gone, so keep keyboard focus in the same place.
    gate.setAttribute('tabindex', '-1');
    gate.focus({ preventScroll: true });
  }

  hydrateAllGates() {
    const gates = document.querySelectorAll('.embed-consent-gate');

    gates.forEach((gate) => this.hydrateGate(gate));

    if (gates.length > 0) {
      this.announceHydrated();
    }
  }

  announceHydrated() {
    document.dispatchEvent(new CustomEvent('embed-consent-hydrated'));
  }

  hydrateGate(gate) {
    const template = gate.querySelector(
      'template.embed-consent-gate__template'
    );

    if (!template) {
      return;
    }

    // Clone the inert template content (already browser-parsed, no string→HTML step).
    // Scripts inside <template> don't auto-execute when cloned — recreate them as live elements.
    const frag = template.content.cloneNode(true);

    frag.querySelectorAll('script').forEach((oldScript) => {
      const newScript = document.createElement('script');

      Array.from(oldScript.attributes).forEach((attr) =>
        newScript.setAttribute(attr.name, attr.value)
      );
      newScript.textContent = oldScript.textContent;
      oldScript.replaceWith(newScript);
    });

    // Keep the gate wrapper (preserves margin-top/bottom from embed-consent.styl).
    gate.replaceChildren(frag);

    // Instagram's script only scans the page the first time it runs, so posts
    // loaded after another one have to be picked up by hand.
    if (window.instgrm && window.instgrm.Embeds) {
      window.instgrm.Embeds.process();
    }
  }
}
