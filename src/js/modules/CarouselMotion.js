/* jshint esversion: 6, browser: true, devel: true, indent: 2, curly: true, eqeqeq: true, futurehostile: true, latedef: true, undef: true, unused: true */

/**
 * Motion rules shared by the Swiper carousels. See "Motion" in
 * docs/accessibility.md.
 */

/**
 * Whether the reader has asked their system for reduced motion. Read once,
 * when a carousel starts.
 *
 * @returns {boolean}
 */
export const prefersReducedMotion = () =>
  typeof window.matchMedia === 'function' &&
  window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/**
 * Stop autoplay while focus is inside the carousel, so a slide never moves
 * away from under a keyboard user, and start it again once focus leaves.
 * Autoplay that was already stopped (by an interaction, or because it is
 * off) stays stopped.
 *
 * @param {Element} container - Element wrapping the slides and controls.
 * @param {object} swiper - Swiper instance with the Autoplay module.
 */
export const pauseAutoplayOnFocus = (container, swiper) => {
  if (!swiper.autoplay) {
    return;
  }

  let resumeOnBlur = false;

  container.addEventListener('focusin', () => {
    if (swiper.autoplay.running) {
      resumeOnBlur = true;
      swiper.autoplay.stop();
    }
  });

  container.addEventListener('focusout', (event) => {
    // Focus moving between elements inside the carousel is not leaving it.
    if (container.contains(event.relatedTarget)) {
      return;
    }

    if (resumeOnBlur) {
      resumeOnBlur = false;
      swiper.autoplay.start();
    }
  });
};
