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

/**
 * Notes every failed line a reader could have seen, however briefly, and
 * every part that called itself failed; the returned function reads the notes.
 * Turbo ends "busy" before it puts an answer in place: that moment is no
 * failure.
 */
async function failuresSeen(page: Page): Promise<() => Promise<string[]>> {
  await page.addInitScript(() => {
    const seen: string[] = [];
    (window as unknown as { failuresSeen: string[] }).failuresSeen = seen;
    document.addEventListener('live-frame:failed', () => seen.push('a part called itself failed'));
    new MutationObserver(() => {
      document.querySelectorAll('.failed-line:not([hidden])').forEach((line) => seen.push((line.textContent ?? '').replace(/\s+/g, ' ').trim()));
    }).observe(document, { subtree: true, childList: true, attributes: true, attributeFilter: ['hidden'] });
  });

  return () => page.evaluate(() => (window as unknown as { failuresSeen: string[] }).failuresSeen);
}

const openCaptainTeam = async (page: Page): Promise<void> => {
  await page.goto('/teams');
  await page.getByRole('link', { name: 'Captain Team', exact: true }).first().click();
  await page.waitForURL(/\/teams\/\d+\/show/);
};

test.describe('Your team on the home page', () => {
  // The user, 2026-12-26: on phones and tablets the block is short and its
  // room is kept, with a team (captain1) or without one (referee1).
  const pages: [string, string, number[]][] = [
    ['captain1', 'daylight', [320, 375, 390]],
    ['captain1', 'daylight', [412, 768, 1000]],
    ['referee1', 'daylight', [320, 390, 768]],
    ...['dark', 'simple-orange', 'skyblue', 'fabulous'].map((theme): [string, string, number[]] => ['captain1', theme, [390]]),
  ];
  for (const [persona, theme, widths] of pages) {
    test(`"Latest results" stays in place while it loads (${persona}, ${theme}, ${widths.join(', ')} px)`, async ({ page }) => {
      await page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);
      await loginAs(page, persona);
      const release = await answer(page, '**/home/your-team', widths.map(() => 'held-pass'));

      for (const width of widths) {
        await page.setViewportSize({ width, height: 844 });
        await page.goto('/');
        await page.evaluate(() => document.fonts.ready);
        await expect(page.locator('.home-your-team .loading-line')).toBeVisible();
        // Every frame counts: "Loading…" goes just before the answer is in place.
        await page.evaluate(() => {
          const tops = new Set<number>();
          (window as unknown as { tops: Set<number> }).tops = tops;
          const note = () => {
            tops.add(Math.round(document.querySelector('.home-results')!.getBoundingClientRect().top + window.scrollY));
            requestAnimationFrame(note);
          };
          note();
        });
        release();
        await expect(page.locator('.your-team__name, .your-team__none')).toBeVisible();
        await page.evaluate(() => new Promise((resolve) => { requestAnimationFrame(() => requestAnimationFrame(resolve)); }));
        const tops = await page.evaluate(() => [...(window as unknown as { tops: Set<number> }).tops]);
        expect(tops, `at ${width} px`).toHaveLength(1);
      }
    });
  }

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

  test('a load that succeeds shows no failed line on the way', async ({ page }) => {
    const failures = await failuresSeen(page);
    await loginAs(page, 'captain1');

    const part = page.locator('.home-your-team');
    await part.scrollIntoViewIfNeeded();
    await expect(part.locator('.your-team__name')).toHaveText('Captain Team');
    expect(await failures()).toEqual([]);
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

  test('say how long ago and how long still, and a time never wraps', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 900 });
    await loginAs(page, 'captain1');
    await openCaptainTeam(page);

    const meta = page.locator('#team-invitations-section .team-invitations__meta').first();
    // The text arrives a moment before its section shows, and hidden text has no lines.
    await expect(meta).toBeVisible();
    await expect(meta).toHaveText(/^\s*invited by \S+ (\d+ (min|h|days|months?|years?) ago|yesterday|just now); expires (in \d+ (min|h|days|months?|years?)|tomorrow)\s*$/);
    for (const time of await meta.locator('time').all()) {
      const lines = await time.evaluate((element) => element.getClientRects().length);
      expect(lines, await time.innerText()).toBe(1);
    }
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

// "Online now" on the player list loads after the page (design/daylight
// README "Online now: while it loads", "… when it could not load", "…
// without a connection").
test.describe('Online now on the player list', () => {
  const section = (page: Page) => page.locator('section.online-players');
  const dot = (page: Page) => section(page).locator('.online-players__dot').evaluate((el) => getComputedStyle(el).backgroundColor);

  test('loads its list after the page, the dot green beside it', async ({ page }) => {
    const release = await answer(page, '**/users/online', ['held-pass']);
    await loginAs(page, 'player2');
    await page.goto('/users');

    await expect(section(page).locator('.loading-line')).toHaveText('Loading who is online…');
    const grey = await dot(page);
    release();
    // player2's own heartbeat makes at least one player online.
    await expect(section(page).locator('.online-player__name').first()).toBeVisible();
    await expect(section(page).locator('.loading-line')).toHaveCount(0);
    expect(await dot(page)).not.toBe(grey);
  });

  test('a failed load says so; Try again puts focus on the heading and loads again', async ({ page }) => {
    await answer(page, '**/users/online', ['server']);
    await page.goto('/users');

    const line = section(page).locator('turbo-frame .failed-line');
    await expect(line).toHaveText(/^Could not load who is online\. Try again$/);
    await expect(section(page).locator('.spinner')).toHaveCount(0);
    await line.getByRole('button', { name: 'Try again: who is online' }).click();
    await expect(page.locator('#online-players-title')).toBeFocused();
    await expect(section(page).locator('.online-players__list, .online-players__empty')).toBeVisible();
  });

  test('a member finds the server tracker under the failed line', async ({ page }) => {
    await answer(page, '**/users/online', ['server']);
    await loginAs(page, 'player2');
    await page.goto('/users');

    await expect(section(page).locator('turbo-frame .failed-line')).toBeVisible();
    await section(page).getByRole('link', { name: 'Server Tracker' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(/Server/);
  });

  test('a failed retry says which part still failed', async ({ page }) => {
    await answer(page, '**/users/online', ['server', 'server']);
    await page.goto('/users');
    await section(page).getByRole('button', { name: 'Try again: who is online' }).click();
    await expect(section(page).getByRole('status')).toHaveText('Still could not load who is online.');
  });

  test('without a connection the line says why, and nothing loads by itself', async ({ page, context }) => {
    await answer(page, '**/users/online', ['network', 'network']);
    await page.goto('/users');
    const line = section(page).locator('turbo-frame .failed-line');
    await expect(line).toHaveText(/^Could not load who is online\. Try again$/);

    await context.setOffline(true);
    await line.getByRole('button', { name: 'Try again: who is online' }).click();
    await expect(line).toHaveText(/^Could not load who is online: no connection\. Try again$/);

    await context.setOffline(false);
    await page.waitForTimeout(300);
    await expect(line).toHaveText(/no connection/);
  });

  // The page is opened without a connection. Firefox shows it from its own
  // store, and answered the list from there too: an old list with a young
  // age. The other browsers show their own error page instead of ours.
  test('a page opened without a connection asks the server for the list, not the browser\'s store', async ({ page, context, browserName }) => {
    test.skip(browserName !== 'firefox', 'only Firefox opens a page from its own store');
    await loginAs(page, 'player2');
    await page.goto('/users');
    await expect(section(page).locator('.online-player__name').first()).toBeVisible();

    await context.setOffline(true);
    await page.reload();
    await expect(section(page).locator('turbo-frame .failed-line')).toHaveText(/^Could not load who is online: no connection\. Try again$/);
    await expect(section(page).locator('.online-player__name')).toHaveCount(0);
    await expect(section(page).locator('.online-players__stale')).toBeHidden();
  });

  // The connection is lost after the list loaded (design/daylight README
  // "Online now: when the connection is lost"): the list stays, one quiet
  // line on top counts how old it is, and only "Try again" loads.
  test('a lost connection keeps the list and says how old it is', async ({ page, context }) => {
    let requests = 0;
    page.on('request', (request) => {
      requests += request.url().endsWith('/users/online') ? 1 : 0;
    });
    await page.clock.install();
    await loginAs(page, 'player2');
    await page.goto('/users');
    const list = section(page).locator('.online-player__name').first();
    await expect(list).toBeVisible();
    const green = await dot(page);
    const line = section(page).locator('.online-players__stale');
    await expect(line).toBeHidden();
    // With a game server in the database the list is as old as the last look at
    // that server. Here it counts from now, whatever the database has.
    await expect(section(page)).toHaveAttribute('data-updated-at', /^\d+$/);
    await section(page).evaluate((el) => { el.dataset.updatedAt = el.dataset.loadedAt; });

    await context.setOffline(true);
    await expect(line).toHaveText(/^\s*Not updated for 1 min: no connection\.\s*Try again\s*$/, { useInnerText: true });
    await expect(line.locator('time:visible')).toHaveAttribute('datetime', /^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00$/);
    await expect(list).toBeVisible();
    // The button keeps its distance from the cards below.
    const below = (await section(page).locator('turbo-frame').boundingBox())!;
    const pressed = (await line.getByRole('button').boundingBox())!;
    expect(below.y - (pressed.y + pressed.height)).toBeGreaterThanOrEqual(8);
    await expect(section(page).locator('.online-players__note')).toBeHidden();
    expect(await dot(page)).not.toBe(green);
    for (const [forward, age] of [['07:30', '8 min|7 min'], ['02:00:00', '2 h'], ['23:00:00', '1 day']]) {
      await page.clock.fastForward(forward);
      await expect(line).toHaveText(new RegExp(`Not updated for (${age}): no connection\\.`), { useInnerText: true });
    }

    // Still offline: the line and the list stay, the status says it once.
    const button = line.getByRole('button', { name: 'Try again: who is online' });
    await button.click();
    await expect(page.locator('#online-players-title')).toBeFocused();
    await page.clock.runFor(200);
    await expect(section(page).getByRole('status')).toHaveText('Still could not load who is online.');
    // The age counts on: a browser without a connection may answer from its
    // own store (Firefox does), and that old list is not a new one.
    await expect(line).toHaveText(/Not updated for 1 day: no connection\./, { useInnerText: true });
    await expect(list).toBeVisible();

    // Back online: nothing loads by itself.
    const before = requests;
    await context.setOffline(false);
    await page.clock.runFor(5_000);
    await expect(line).toBeVisible();
    expect(requests).toBe(before);

    await button.click();
    await expect(line).toBeHidden();
    await expect(list).toBeVisible();
    expect(await dot(page)).toBe(green);
    expect(requests).toBe(before + 1);
  });

  test('the age counts from when the servers answered; a server error is not called a lost connection', async ({ page, context }) => {
    let failing = false;
    await page.route('**/users/online', (route) => (failing ? route.fulfill({ status: 500, body: 'error' }) : route.fulfill({
      contentType: 'text/html',
      body: '<turbo-frame id="online-now"><p>The list</p><p class="online-players__note" data-updated-minutes="4">Updated 4 min ago</p></turbo-frame>',
    })));
    await page.goto('/users');
    await expect(section(page).getByText('The list')).toBeVisible();
    await context.setOffline(true);
    const line = section(page).locator('.online-players__stale');
    await expect(line).toHaveText(/Not updated for 4 min: no connection\./, { useInnerText: true });

    await context.setOffline(false);
    failing = true;
    await line.getByRole('button').click();
    await expect(line).toHaveText(/^\s*Not updated for 4 min\.\s*Try again\s*$/, { useInnerText: true });
    await expect(section(page).getByText('The list')).toBeVisible();
    await expect(section(page).getByRole('status')).toHaveText('Still could not load who is online.');
  });

  test('a lost connection before the list loaded shows no age', async ({ page, context }) => {
    await answer(page, '**/users/online', ['server']);
    await page.goto('/users');
    await expect(section(page).locator('turbo-frame .failed-line')).toBeVisible();
    await context.setOffline(true);
    await expect(section(page).locator('.online-players__stale')).toBeHidden();
  });

  // The list refreshes by itself every 5 minutes, only in a visible tab (the
  // user, 2026-12-11).
  const cards = (names: string[]): string => names.map((name) => `<li class="online-player"><a class="online-player__name" href="#${name}">${name}</a></li>`).join('');
  const group = (id: string, names: string[], closed: boolean): string => `<section class="online-group" aria-labelledby="${id}"><h3 class="online-group__title" id="${id}">`
    + (closed ? `<button class="online-group__toggle" type="button" aria-expanded="false" aria-controls="${id}-people" data-action="online-marks#toggle"><span class="online-group__text">${id}</span></button></h3>`
      + `<div class="online-group__people" id="${id}-people" hidden="until-found"><ul class="online-players__list">${cards(names)}</ul></div>`
      : `${id}</h3><ul class="online-players__list">${cards(names)}</ul>`) + '</section>';
  const fragment = (groups: string, minutes = 0): { contentType: string; body: string } => ({
    contentType: 'text/html',
    body: `<turbo-frame id="online-now">${groups}<p class="online-players__note" data-updated-minutes="${minutes}">`
      + `<span data-live-frame-updated="Updated {minutes} min ago">Updated ${minutes} min ago</span></p></turbo-frame>`,
  });
  const setHidden = (page: Page, hidden: boolean): Promise<void> => page.evaluate((value) => {
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => value });
    document.dispatchEvent(new Event('visibilitychange'));
  }, hidden);

  test('refreshes every 5 minutes, only while the tab is visible', async ({ page }) => {
    let requests = 0;
    await page.route('**/users/online', (route) => {
      requests += 1;
      return route.fulfill(fragment(group('website', [`player-${requests}`], false), 2));
    });
    await page.clock.install();
    await page.goto('/users');
    await expect(section(page).getByRole('link', { name: 'player-1' })).toBeVisible();

    // Between two loads the age under the list goes on.
    await page.clock.runFor('02:00');
    await expect(section(page).locator('.online-players__note')).toHaveText('Updated 4 min ago');
    expect(requests).toBe(1);
    await page.clock.runFor('03:00');
    await expect(section(page).getByRole('link', { name: 'player-2' })).toBeVisible();
    await expect(section(page).locator('.online-players__note')).toHaveText('Updated 2 min ago');
    await page.clock.runFor('05:00');
    await expect(section(page).getByRole('link', { name: 'player-3' })).toBeVisible();

    await setHidden(page, true);
    await page.clock.runFor('20:00');
    expect(requests).toBe(3);
    await setHidden(page, false);
    await expect(section(page).getByRole('link', { name: 'player-4' })).toBeVisible();
    // Shown again after a moment: nothing to load yet.
    await setHidden(page, true);
    await setHidden(page, false);
    await page.clock.runFor(1_000);
    expect(requests).toBe(4);
  });

  // Turbo ends "busy" when the answer arrives and puts it in place a few
  // frames later; the paused clock keeps that moment open.
  test('a tab shown again while the answer is being put in place loads nothing more', async ({ page }) => {
    let requests = 0;
    await page.route('**/users/online', (route) => {
      requests += 1;
      return route.fulfill(fragment(group('website', [`player-${requests}`], false)));
    });
    await page.clock.install();
    await page.goto('/users');
    await expect(section(page).getByRole('link', { name: 'player-1' })).toBeVisible();
    await setHidden(page, true);
    await page.clock.runFor('20:00');
    await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1_000));

    await setHidden(page, false);
    await expect.poll(() => requests).toBe(2);
    await expect(section(page).locator('turbo-frame')).not.toHaveAttribute('busy');
    await expect(section(page).getByRole('link', { name: 'player-1' })).toBeVisible();
    await setHidden(page, true);
    await setHidden(page, false);

    await page.clock.runFor(1_000);
    await expect(section(page).getByRole('link', { name: 'player-2' })).toBeVisible();
    expect(requests).toBe(2);
  });

  test('a load and a refresh that succeed show neither the failed line nor the age line on the way', async ({ page }) => {
    const failures = await failuresSeen(page);
    let requests = 0;
    await page.route('**/users/online', (route) => {
      requests += 1;
      return route.fulfill(fragment(group('website', [`player-${requests}`], false)));
    });
    await page.clock.install();
    await page.goto('/users');
    await expect(section(page).getByRole('link', { name: 'player-1' })).toBeVisible();
    await page.clock.runFor('05:00');
    await expect(section(page).getByRole('link', { name: 'player-2' })).toBeVisible();
    expect(await failures()).toEqual([]);
  });

  test('a failed refresh keeps the list, says how old it is, and waits for "Try again"', async ({ page }) => {
    let failing = false;
    let requests = 0;
    await page.route('**/users/online', (route) => {
      requests += 1;
      return route.fulfill(failing ? { status: 500, contentType: 'text/html', body: '<p>Server error</p>' } : fragment(group('website', ['owlet'], false)));
    });
    await page.clock.install();
    await page.goto('/users');
    await expect(section(page).getByRole('link', { name: 'owlet' })).toBeVisible();

    failing = true;
    await page.clock.runFor('05:00');
    const line = section(page).locator('.online-players__stale');
    await expect(line).toHaveText(/^\s*Not updated for 5 min\.\s*Try again\s*$/, { useInnerText: true });
    await expect(section(page).getByRole('link', { name: 'owlet' })).toBeVisible();
    // Nobody asked for this load, so nothing is announced.
    await page.clock.runFor(1_000);
    await expect(section(page).getByRole('status')).toHaveText('');
    await page.clock.runFor('10:00');
    await expect(line).toHaveText(/Not updated for 15 min\./, { useInnerText: true });
    expect(requests).toBe(2);

    failing = false;
    await line.getByRole('button').click();
    await expect(line).toBeHidden();
    await page.clock.runFor('05:00');
    await expect.poll(() => requests).toBe(4);
  });

  test('a refresh closes nothing the reader has open and keeps the focus', async ({ page }) => {
    let closed = false;
    let names = ['owlet', 'grimbold'];
    // Names the answer, to wait until it stands on the page.
    let requests = 0;
    await page.route('**/users/online', (route) => {
      requests += 1;
      return route.fulfill(fragment(group('server', names, closed) + group('website', [`load-${requests}`], closed)));
    });
    await page.clock.install();
    await page.goto('/users');
    await section(page).getByRole('link', { name: 'grimbold' }).focus();

    // The evening gets busy: the answer closes every group; what was open stays open.
    closed = true;
    await page.clock.runFor('05:00');
    await expect(page.locator('#server button')).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('#server-people')).toBeVisible();
    await expect(section(page).getByRole('link', { name: 'grimbold' })).toBeFocused();

    // A group the reader closed stays closed, an opened one open.
    await page.locator('#website button').click();
    await expect(page.locator('#website-people')).toBeHidden();
    await page.clock.runFor('05:00');
    await expect(page.locator('#website-people a')).toHaveText('load-3');
    await expect(page.locator('#server-people')).toBeVisible();
    await expect(page.locator('#website-people')).toBeHidden();
    await expect(page.locator('#website button')).toBeFocused();

    // The player with the focus has gone: the focus goes to the heading, not to the top of the page.
    await section(page).getByRole('link', { name: 'grimbold' }).focus();
    names = ['owlet'];
    await page.clock.runFor('05:00');
    await expect(section(page).getByRole('link', { name: 'grimbold' })).toHaveCount(0);
    await expect(page.locator('#online-players-title')).toBeFocused();
  });
});
