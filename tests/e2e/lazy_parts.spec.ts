import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The parts that load after the page ("Your team", the team head's buttons,
// the pending invitations) say only what the page knows (the user,
// 2026-11-27; docs/design/daylight.md "Lazy parts"):
// - a failed load gets one quiet line without a reason, whether the server
//   failed, the request did not get through, or the answer was empty;
// - "Loading…" shows only while a request runs; the team head shows nothing
//   on its first load;
// - after "Try again" the focus is on the part's heading, and a failed retry
//   is said once in a status line; a success says nothing.
// captain1 owns "Captain Team" (DefaultUsersStory).

type Answer = 'pass' | 'server' | 'network' | 'empty' | 'held-pass' | 'held-server';

/**
 * Answers the requests to one part in turn; "held-…" waits for the returned
 * release, which may come before the request does. Requests after the list
 * go through.
 */
async function answer(page: Page, url: string, answers: Answer[]): Promise<() => void> {
  const queue = [...answers];
  let released = 0;
  let waiting: (() => void) | null = null;
  const release = (): void => {
    if (waiting) {
      waiting();
      waiting = null;
    } else {
      released += 1;
    }
  };
  await page.route(url, async (route) => {
    let next = queue.shift() ?? 'pass';
    if (next.startsWith('held-')) {
      if (released > 0) {
        released -= 1;
      } else {
        await new Promise<void>((resolve) => {
          waiting = resolve;
        });
      }
      next = next === 'held-pass' ? 'pass' : 'server';
    }
    if (next === 'server') {
      // A server error page: no frame of that id in it.
      await route.fulfill({ status: 500, contentType: 'text/html', body: '<!doctype html><title>Error</title><p>Server error</p>' });
    } else if (next === 'network') {
      await route.abort('internetdisconnected');
    } else if (next === 'empty') {
      // An answer without HTML: Turbo loads nothing and fires no event.
      await route.fulfill({ status: 204, body: '' });
    } else {
      await route.continue();
    }
  });

  return release;
}

const openCaptainTeam = async (page: Page): Promise<void> => {
  await page.goto('/teams');
  await page.getByRole('link', { name: 'Captain Team', exact: true }).first().click();
  await page.waitForURL(/\/teams\/\d+\/show/);
};

test.describe('Your team on the home page', () => {
  for (const how of ['server', 'network', 'empty'] as const) {
    test(`a failed load (${how}) says only that it failed`, async ({ page }) => {
      await answer(page, '**/home/your-team', [how]);
      await loginAs(page, 'captain1');

      const part = page.locator('.home-your-team');
      await part.scrollIntoViewIfNeeded();
      await expect(part.locator('.failed-line')).toContainText('Could not load your team.');
      await expect(part.getByRole('button', { name: 'Try again: your team', exact: true })).toBeVisible();
      await expect(part).not.toContainText(/connection|online|same numbers/i);
      await expect(part.locator('.loading-line')).toHaveCount(0);
      await expect(part.locator('.live-state')).toHaveCount(0);
      // The first failure is not said: no live region, and the status line stays empty.
      await expect(part.locator('turbo-frame')).not.toHaveAttribute('aria-live');
      await expect(part.locator('[role="status"]')).toHaveText('');
      // The rest of the page stays: Turbo did not replace it with the error page.
      await expect(page).toHaveURL(/\/$/);
      await expect(page.locator('.home-results')).toBeVisible();
    });
  }

  test('"Loading…" shows only while the request runs', async ({ page }) => {
    const release = await answer(page, '**/home/your-team', ['held-pass']);
    await loginAs(page, 'captain1');

    const part = page.locator('.home-your-team');
    await part.scrollIntoViewIfNeeded();
    await expect(part.locator('.loading-line')).toBeVisible();
    await expect(part.locator('.loading-line')).toHaveText('Loading…');

    release();
    await expect(part.locator('.your-team__name')).toHaveText('Captain Team');
    await expect(part.locator('.loading-line')).toHaveCount(0);
  });

  test('Try again: focus on the heading, a second failure said once, then the team', async ({ page }) => {
    const release = await answer(page, '**/home/your-team', ['server', 'held-server', 'pass']);
    await loginAs(page, 'captain1');

    const part = page.locator('.home-your-team');
    const status = part.locator('[role="status"]');
    await part.scrollIntoViewIfNeeded();
    await expect(part.locator('.failed-line')).toBeVisible();

    await part.getByRole('button', { name: 'Try again: your team' }).click();
    await expect(page.locator('#home-your-team-title')).toBeFocused();
    await expect(part.locator('.loading-line')).toHaveText('Loading…');
    await expect(status).toHaveText('');

    release();
    await expect(part.locator('.failed-line')).toContainText('Could not load your team.');
    await expect(status).toHaveText('Still could not load your team.');

    await part.getByRole('button', { name: 'Try again: your team' }).click();
    await expect(part.locator('.your-team__name')).toHaveText('Captain Team');
    await expect(status).toHaveText('');
  });
});

test.describe('The team head', () => {
  test('shows nothing while its buttons load, then the line, and "Loading…" only after Try again', async ({ page }) => {
    const release = await answer(page, '**/teams/*/actions', ['held-server', 'held-pass']);
    await loginAs(page, 'captain1');
    await openCaptainTeam(page);

    const head = page.locator('.team-head__actions');
    await expect(head.locator('turbo-frame')).toHaveAttribute('busy', '');
    await expect(head).toHaveText('', { useInnerText: true });

    release();
    await expect(head.locator('.failed-line')).toContainText('Could not load what you can do here.');
    await expect(head).not.toContainText(/options|complete|connection/i);

    await head.getByRole('button', { name: 'Try again: what you can do here', exact: true }).click();
    await expect(page.locator('h1.team-head__title')).toBeFocused();
    await expect(head.locator('.loading-line')).toHaveText('Loading…');

    release();
    // captain1's own buttons (which ones is not this test's matter).
    await expect(head.locator('.page-actions[data-team-viewer-id]')).toBeAttached();
    await expect(head.locator('.loading-line')).toHaveCount(0);
    await expect(head.locator('[role="status"]')).toHaveText('');
  });
});

test.describe('The pending invitations', () => {
  test('a captain sees their failed load', async ({ page }) => {
    await answer(page, '**/teams/*/invitations', ['server']);
    await loginAs(page, 'captain1');
    await openCaptainTeam(page);

    const section = page.locator('#team-invitations-section');
    await expect(section).toBeVisible();
    await expect(section.locator('.failed-line')).toContainText('Could not load the invitations.');
    await expect(section.getByRole('button', { name: 'Try again: the invitations', exact: true })).toBeVisible();
    await expect(section).not.toContainText(/still works|connection/i);
  });

  test('a viewer who may not see them gets no line', async ({ page }) => {
    await answer(page, '**/teams/*/invitations', ['server']);
    await loginAs(page, 'referee1');
    await openCaptainTeam(page);

    // The actions frame has said who is looking.
    await expect(page.locator('[data-team-viewer-id]')).toHaveAttribute('data-team-can-view-invitations', '0');
    await expect(page.locator('#team-invitations-section')).toBeHidden();
  });
});

test.describe('Without JavaScript', () => {
  test.use({ javaScriptEnabled: false });

  test('Your team and the team head say what is missing, not more', async ({ page }) => {
    // Without JavaScript the test login cannot check the greeting the same
    // way, so it follows the redirect directly.
    await page.goto('/login/test/captain1');
    await page.goto('/');

    const part = page.locator('.home-your-team');
    await expect(part.locator('.loading-line')).toBeHidden();
    await expect(part.locator('.nojs-line')).toContainText('This part needs JavaScript.');
    await expect(part.getByRole('link', { name: 'Open your team’s page' })).toHaveAttribute('href', /\/teams\/\d+\/show$/);

    await part.getByRole('link', { name: 'Open your team’s page' }).click();
    const head = page.locator('.team-head__actions');
    await expect(head.locator('.nojs-line')).toHaveText('Without JavaScript, this page cannot show what you can do here.');
  });
});
