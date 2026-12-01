/**
 * Homepage Tests
 *
 * Tests for the main landing page (front-page.php)
 * Verifies that the homepage loads successfully and displays key content
 */

const { test, expect } = require('./helpers/fixtures');
const checkImages = require('./helpers/checkImages');
const gotoFresh = require('./helpers/gotoFresh');
const testResponsive = require('./helpers/testResponsive');
const verifyCriticalPageStructure = require('./helpers/verifyCriticalPageStructure');

// Swiper keeps its instance on the container element.
const carouselAutoplayRunning = (carousel) =>
  carousel.evaluate((element) => Boolean(element.swiper?.autoplay?.running));

test.describe('Homepage', () => {
  // One page load, checks as steps: see "One load per page" in
  // docs/testing/testing.md.
  test('renders the homepage', async ({ page, consoleErrors }) => {
    await gotoFresh(page, '/');

    await test.step('loads successfully', async () => {
      expect(new URL(page.url()).pathname).toBe('/');
      await expect(page).toHaveTitle(/Novara Media/);
    });

    await test.step('displays critical page elements', async () => {
      await verifyCriticalPageStructure(page);
      await expect(page.getByTestId('site-nav')).toBeVisible();
    });

    await test.step('displays post content', async () => {
      await expect(page.getByTestId('post-list').first()).toBeAttached();

      const firstPostTitle = page.getByTestId('post-title').first();
      await expect(firstPostTitle).toBeVisible();
      await expect(firstPostTitle).not.toHaveText('');
    });

    await test.step('has no broken images in critical content', async () => {
      await checkImages(page, {
        scope: page.getByTestId('main-content'),
        limit: 5,
      });
    });

    await test.step('has meta tags for SEO', async () => {
      await expect(
        page.locator('head meta[name="description"]').first()
      ).toBeAttached();
      await expect(
        page.locator('head meta[property="og:title"]').first()
      ).toBeAttached();
    });

    await test.step('has working navigation links', async () => {
      await page
        .getByTestId('site-nav')
        .locator('.site-header__nav-toggle')
        .click();

      await expect(page.getByTestId('site-nav-panel')).toBeVisible();
      await expect(
        page.getByTestId('site-nav-panel').locator('a').first()
      ).toHaveAttribute('href', /.+/);
    });

    await test.step('header toggles work from the keyboard', async () => {
      const navToggle = page
        .getByTestId('site-nav')
        .locator('.site-header__nav-toggle');
      const searchToggle = page
        .getByTestId('site-nav')
        .locator('.site-header__search-toggle');

      // Nav was opened by the previous step; Enter closes it again.
      await navToggle.focus();
      await page.keyboard.press('Enter');
      await expect(page.getByTestId('site-nav-panel')).toBeHidden();
      await expect(navToggle).toHaveAttribute('aria-expanded', 'false');

      await searchToggle.focus();
      await page.keyboard.press('Space');
      await expect(page.locator('#header-search')).toBeVisible();
      await expect(searchToggle).toHaveAttribute('aria-expanded', 'true');
    });

    await test.step('has a skip link past the header and products bar', async () => {
      await expect(page.getByTestId('skip-link')).toHaveAttribute(
        'href',
        '#above-the-fold'
      );
      await expect(page.locator('#above-the-fold')).toBeAttached();
    });

    await test.step('pauses products carousel autoplay while it holds focus', async (step) => {
      const carousel = page.locator('.front-page__products-bar .swiper');

      // The products bar is optional: it renders only when links are saved.
      step.skip((await carousel.count()) === 0, 'no products bar');

      await expect.poll(() => carouselAutoplayRunning(carousel)).toBe(true);

      await carousel.locator('a').first().focus();
      await expect.poll(() => carouselAutoplayRunning(carousel)).toBe(false);

      await page.getByTestId('skip-link').focus();
      await expect.poll(() => carouselAutoplayRunning(carousel)).toBe(true);
    });

    await test.step('is responsive at different viewports', async () => {
      await testResponsive(page);
    });

    await test.step('loads without console errors', async () => {
      expect(consoleErrors).toEqual([]);
    });
  });

  // A second load: the carousel reads the preference once, when it starts.
  test('holds motion still for readers who prefer reduced motion', async ({
    page,
  }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await gotoFresh(page, '/');

    await test.step('products carousel does not autoplay or animate slides', async (step) => {
      const carousel = page.locator('.front-page__products-bar .swiper');

      step.skip((await carousel.count()) === 0, 'no products bar');

      // Wait for Swiper to start before reading its state.
      await expect(carousel).toHaveClass(/swiper-initialized/);
      expect(await carouselAutoplayRunning(carousel)).toBe(false);
      expect(
        await carousel.evaluate((element) => element.swiper.params.speed)
      ).toBe(0);
    });

    await test.step('ticker does not scroll', async (step) => {
      const ticker = page.locator('.ui-ticker__inner').first();

      // The ticker belongs to the Novara Live block, which is optional.
      step.skip((await ticker.count()) === 0, 'no ticker on the page');

      await expect(ticker).toHaveCSS('animation-name', 'none');
    });
  });
});
