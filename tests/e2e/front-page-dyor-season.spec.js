/**
 * Do Your Own Research front-page block (current season)
 *
 * Optional block: skipped when it isn't in the front-page layout. Structural
 * checks only — the season, episode and copy change with every release of the
 * show. Episode titles and thumbnails link to their own episode; the map
 * button and "See All" go to the archive. Checks for optional parts of the
 * block (season label, map button, the more-episodes row) skip just their own
 * step when that part is absent.
 */

const { test, expect } = require('./helpers/fixtures');
const checkImages = require('./helpers/checkImages');
const gotoFresh = require('./helpers/gotoFresh');
const testResponsive = require('./helpers/testResponsive');

// The category URL, optionally with a season anchor.
const ARCHIVE_URL_PATTERN = /\/do-your-own-research\/(#season-\d+)?$/;

test.describe('Do Your Own Research front-page block', () => {
  // One page load, checks as steps: see "One load per page" in
  // docs/testing/testing.md.
  test('renders the front-page block', async ({ page }) => {
    await gotoFresh(page, '/');

    const present =
      (await page.getByTestId('front-page-dyor-season').count()) > 0;
    test.skip(
      !present,
      'The DYOR season block is not in the front-page layout'
    );

    const block = page.getByTestId('front-page-dyor-season');

    await test.step('shows the hero and the newest episode', async () => {
      await expect(
        block.getByRole('img', { name: 'Do Your Own Research' })
      ).toBeVisible();
      await expect(
        block.getByRole('heading', { level: 3 }).first()
      ).not.toHaveText('');
      await checkImages(page, { scope: block });
    });

    await test.step('labels the newest episode with its season', async (step) => {
      const label = block.getByTestId('episode-label');

      // The label is optional; the block falls back to dyor.php without a season.
      step.skip((await label.count()) === 0, 'newest episode has no label');

      await expect(label).toHaveText(/^Season \d+/);
    });

    await test.step('links the newest episode to its own page', async () => {
      const featured = block.getByTestId('dyor-featured-episode');

      await expect(featured.getByRole('heading', { level: 3 })).not.toHaveText(
        ''
      );
      await expect(featured).not.toHaveAttribute('href', ARCHIVE_URL_PATTERN);
    });

    await test.step('links to the archive outside the episodes', async (step) => {
      // Both archive links are optional: the map button needs a Figma map and
      // the "More from" row needs five episodes. With neither, there is none.
      const mapButton = block.getByRole('link', {
        name: /^Explore the Season \d+ map$/,
      });
      const moreHeading = block.getByRole('heading', {
        level: 4,
        name: /^More from /,
      });
      const expectsArchiveLink =
        (await mapButton.count()) > 0 || (await moreHeading.count()) > 0;

      const hrefs = await block.locator('a[href]').evaluateAll((links) =>
        links
          .filter(
            (link) =>
              !link.closest('[data-testid="dyor-episode-card"]') &&
              link.dataset.testid !== 'dyor-featured-episode' &&
              // The newest episode's thumbnail, shown when it has no video.
              link.dataset.testid !== 'dyor-featured-thumbnail'
          )
          .map((link) => link.getAttribute('href'))
      );

      for (const href of hrefs) {
        expect(href).toMatch(ARCHIVE_URL_PATTERN);
      }

      step.skip(
        !expectsArchiveLink,
        'season has no map and under five episodes'
      );

      expect(hrefs.length).toBeGreaterThan(0);
    });

    await test.step('points the map button at its own season', async (step) => {
      const button = block.getByRole('link', {
        name: /^Explore the Season \d+ map$/,
      });

      // Only shown when the season has a Figma map.
      step.skip((await button.count()) === 0, 'season has no map');

      const season = (await button.textContent()).match(/Season (\d+)/)[1];
      await expect(button).toHaveAttribute(
        'href',
        new RegExp(`#season-${season}$`)
      );
    });

    await test.step('shows four more episodes only as a full row', async (step) => {
      const moreHeading = block.getByRole('heading', {
        level: 4,
        name: /^More from /,
      });

      // The row needs five episodes in the season; until then, the newest only.
      step.skip(
        (await moreHeading.count()) === 0,
        'season has under five episodes'
      );

      const cards = block.getByTestId('dyor-episode-card');
      await expect(cards).toHaveCount(4);

      // Same shape as the other front-page video cards: the thumbnail and
      // the title each link to the episode, and the tag sits outside both.
      const hrefs = [];
      for (const card of await cards.all()) {
        const thumbnailLink = card.locator('a:has(img)');
        const titleLink = card.locator('a:has(h4)');
        await expect(thumbnailLink).toHaveCount(1);
        await expect(titleLink).toHaveCount(1);
        await expect(
          titleLink.getByRole('heading', { level: 4 })
        ).not.toHaveText('');

        const href = await titleLink.getAttribute('href');
        expect(href).not.toMatch(ARCHIVE_URL_PATTERN);
        expect(await thumbnailLink.getAttribute('href')).toBe(href);
        hrefs.push(href);
      }
      expect(new Set(hrefs).size).toBe(4);
    });

    await test.step('stays visible across viewports', async () => {
      await testResponsive(page, async () => {
        await expect(page.getByTestId('front-page-dyor-season')).toBeVisible();
      });
    });
  });
});
