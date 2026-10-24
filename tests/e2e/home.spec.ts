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

// On a 320 px phone the last matches must fit the box: no column cut off and
// no word split across two lines ("agains t"). Breaks at a hyphen are fine.
test.describe('Home page: Your team on a narrow phone', () => {
  test.use({ viewport: { width: 320, height: 800 } });

  test('the last matches fit the box without splitting words', async ({ page }) => {
    await loginAs(page, 'captain1');

    const frame = page.locator('turbo-frame#home-your-team');
    await frame.scrollIntoViewIfNeeded();
    const wrapper = frame.locator('.your-team__matches');
    await expect(wrapper.locator('table tbody tr')).toHaveCount(3);

    const fit = await wrapper.evaluate((box) => {
      const overflowing = [...box.querySelectorAll('th, td')]
        .filter((cell) => cell.scrollWidth > cell.clientWidth + 1)
        .map((cell) => cell.textContent?.trim());
      const split: string[] = [];
      const walker = document.createTreeWalker(box.querySelector('table')!, NodeFilter.SHOW_TEXT);
      for (let node = walker.nextNode(); node; node = walker.nextNode()) {
        for (const word of (node as Text).data.matchAll(/[^\s-]+/g)) {
          const range = document.createRange();
          range.setStart(node, word.index!);
          range.setEnd(node, word.index! + word[0].length);
          const lines = new Set([...range.getClientRects()].filter((r) => r.width > 0).map((r) => Math.round(r.top)));
          if (lines.size > 1) split.push(word[0]);
        }
      }
      return { box: box.clientWidth, table: box.scrollWidth, overflowing, split };
    });

    expect(fit.table, 'table wider than its box').toBeLessThanOrEqual(fit.box);
    expect(fit.overflowing, 'cells whose content overflows').toEqual([]);
    expect(fit.split, 'words split across lines').toEqual([]);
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
