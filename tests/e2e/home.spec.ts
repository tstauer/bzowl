import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The home page's "Your team" is a lazy Turbo frame (/home/your-team) with its
// own states (assets/controllers/live_frame_controller.js). captain1 owns
// "Captain Team", which the fixtures put into "Latest results" with a late
// entry (src/Story/DemoDataStory.php).
const FRAGMENT = '**/home/your-team';

async function failNextFragment(page: Page, how: 'server' | 'network'): Promise<() => void> {
  let failing = true;
  await page.route(FRAGMENT, async (route) => {
    if (!failing) {
      await route.continue();
      return;
    }
    if (how === 'server') {
      // A server error page: no <turbo-frame id="home-your-team"> in it.
      await route.fulfill({ status: 500, contentType: 'text/html', body: '<!doctype html><title>Error</title><p>Server error</p>' });
    } else {
      await route.abort('internetdisconnected');
    }
  });

  return () => {
    failing = false;
  };
}

// The newest news entry shows in full with its Markdown formatting: the
// fixture "New season starting soon" is a paragraph and a two-item list.
test('Home page: the newest news shows its paragraph and list', async ({ page }) => {
  await page.goto('/');
  const first = page.locator('.news-feed .news-entry').first();
  await expect(first.locator('.news-entry__title')).toHaveText('New season starting soon');
  await expect(first.locator('.news-entry__text p').first()).toHaveText('The new season starts next week.');
  await expect(first.locator('.news-entry__text ul li')).toHaveText(['Register your team', 'Schedule your matches']);
});

test.describe('Home page: Your team', () => {
  test('loads lazily and marks the team in Latest results', async ({ page }) => {
    await loginAs(page, 'captain1');

    const frame = page.locator('turbo-frame#home-your-team');
    // The frame loads lazily, when it comes into view: below the news on most screens.
    await frame.scrollIntoViewIfNeeded();
    await expect(frame.locator('.your-team__name')).toHaveText('Captain Team');
    await expect(frame.locator('.stats')).toContainText('Official matches');

    const teamId = await frame.locator('[data-your-team-id]').getAttribute('data-your-team-id');
    expect(teamId).toBeTruthy();
    const rows = page.locator(`.home-results tr[data-team-id="${teamId}"]`);
    await expect(rows.first()).toHaveClass(/is-your-team/);
    await expect(rows.first().locator('.your-team-label')).toHaveText('Your team');
    await expect(page.locator('.home-results tr.is-your-team')).toHaveCount(await rows.count());
  });

  test('a server error shows the error state, and Try again loads the team', async ({ page }) => {
    const recover = await failNextFragment(page, 'server');
    await loginAs(page, 'captain1');

    const frame = page.locator('turbo-frame#home-your-team');
    // The frame loads lazily, when it comes into view: below the news on most screens.
    await frame.scrollIntoViewIfNeeded();
    await expect(frame.locator('.live-state--error')).toContainText('Could not load your team.');
    // The rest of the page stays: Turbo did not replace it with the error page.
    await expect(page).toHaveURL(/\/$/);
    await expect(page.locator('.home-results')).toBeVisible();

    recover();
    await frame.getByRole('button', { name: 'Try again' }).click();
    await expect(frame.locator('.your-team__name')).toHaveText('Captain Team');
    await expect(page.locator('.home-results tr.is-your-team').first()).toBeVisible();
  });

  test('a network failure shows the offline state', async ({ page }) => {
    const recover = await failNextFragment(page, 'network');
    await loginAs(page, 'captain1');

    const frame = page.locator('turbo-frame#home-your-team');
    // The frame loads lazily, when it comes into view: below the news on most screens.
    await frame.scrollIntoViewIfNeeded();
    await expect(frame.locator('.live-state--offline')).toContainText('No connection.');
    await expect(page.locator('.home-results')).toBeVisible();

    recover();
    await frame.getByRole('button', { name: 'Try again' }).click();
    await expect(frame.locator('.your-team__name')).toHaveText('Captain Team');
  });

  test('visitors get no Your team block', async ({ page }) => {
    await page.goto('/');

    await expect(page.locator('.home-results')).toBeVisible();
    await expect(page.locator('turbo-frame#home-your-team')).toHaveCount(0);
  });
});

test.describe('Home page without JavaScript', () => {
  test.use({ javaScriptEnabled: false });

  test('Your team points to the team page instead of loading forever', async ({ page }) => {
    // Without JavaScript the test login cannot check the greeting the same
    // way, so it follows the redirect directly.
    await page.goto('/login/test/captain1');
    await page.goto('/');

    const frame = page.locator('turbo-frame#home-your-team');
    await expect(frame.locator('.live-state--loading')).toBeHidden();
    await expect(frame.locator('.live-state--nojs')).toContainText('Your team’s numbers load with JavaScript.');
    await expect(frame.getByRole('link', { name: 'Open your team’s page' })).toHaveAttribute('href', /\/teams\/\d+\/show$/);
  });
});
