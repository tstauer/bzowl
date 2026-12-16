import { test, expect, type BrowserContext, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The unread count at the envelope stays in place from page to page
// (design/daylight/README.md "Header unread count: remembered between pages").
// Every answer is held back here, so a page that waits for one shows a gap that
// no test machine is fast enough to hide. The tests look at what each painted
// frame shows, not at how the browser remembers the count.
//
// The numbers are made up in the answers, so the players only read and the spec
// runs in three browsers at once. The server's own numbers, and how reading a
// message lowers them, are checked in header_inbox.spec.ts.

const MINUTE = 60 * 1000;
const ANSWER_TAKES = 600;
const UNREAD = '**/messages/unread';

type Frame = { path: string; player: string | null; badge: string | null; name: string | null };
type WatchedWindow = Window & { frames: Frame[] };

// Notes what the header shows in every frame from the first one on, also
// across the pages Turbo puts in place. A frame like the one before is left out.
async function watchFrames(page: Page): Promise<void> {
  await page.addInitScript(() => {
    const frames: Frame[] = [];
    (window as unknown as WatchedWindow).frames = frames;
    const look = () => {
      const link = document.querySelector('a.site-header__inbox');
      const badge = link?.querySelector<HTMLElement>('.site-header__count');
      const frame = {
        path: location.pathname,
        player: document.querySelector('.account__name')?.textContent ?? null,
        badge: badge && badge.getClientRects().length > 0 ? badge.textContent : null,
        name: link?.getAttribute('aria-label') ?? null,
      };
      // The header is not there yet while the first page is still arriving.
      if (document.querySelector('.site-footer') && JSON.stringify(frame) !== JSON.stringify(frames.at(-1))) {
        frames.push(frame);
      }
      requestAnimationFrame(look);
    };
    requestAnimationFrame(look);
  });
}

const frames = (page: Page) => page.evaluate(() => (window as unknown as WatchedWindow).frames);
const forgetFrames = (page: Page) => page.evaluate(() => { (window as unknown as WatchedWindow).frames.length = 0; });

// Answers with the given count per player, late; returns how often it was asked.
async function countsAre(context: BrowserContext, counts: () => number): Promise<() => number> {
  let asked = 0;
  await context.route(UNREAD, async (route) => {
    asked += 1;
    const response = await route.fetch();
    const answer = response.ok() ? { ...(await response.json()), count: counts() } : null;
    await new Promise((resolve) => { setTimeout(resolve, ANSWER_TAKES); });
    // The page may be gone by now.
    await route.fulfill(answer ? { response, json: answer } : { response }).catch(() => {});
  });
  return () => asked;
}

const inbox = (page: Page) => page.locator('a.site-header__inbox');
const badge = (page: Page) => inbox(page).locator('.site-header__count');
// Every theme shows this one; the header's own button is for some themes.
const loginLink = (page: Page) => page.locator('#main-navigation-menu .nav__user--login');
const heading = (page: Page) => page.locator('main h1');

async function follow(page: Page, path: string): Promise<void> {
  await page.locator(`#main-navigation-menu a[href="${path}"]`).click();
  await expect(page).toHaveURL(new RegExp(`${path}$`));
  await expect(page.locator(`#main-navigation-menu a[href="${path}"]`)).toHaveAttribute('aria-current', 'page');
}

async function logOut(page: Page): Promise<void> {
  await page.locator('.account__user').click();
  await page.getByRole('link', { name: 'Log out' }).click();
  await expect(loginLink(page)).toBeVisible();
}

// An answer still held back when a test ends has nobody to go to.
test.afterEach(({ context }) => context.unrouteAll({ behavior: 'ignoreErrors' }));

async function setHidden(page: Page, hidden: boolean): Promise<void> {
  await page.evaluate((value) => {
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => value });
    Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => (value ? 'hidden' : 'visible') });
    document.dispatchEvent(new Event('visibilitychange'));
  }, hidden);
}

test('The number stays in every frame while pages change, without asking again', async ({ page, context }) => {
  const asked = await countsAre(context, () => 7);
  await watchFrames(page);
  await loginAs(page, 'player1');
  await expect(badge(page)).toHaveText('7');
  expect(asked()).toBe(1);
  await forgetFrames(page);

  await follow(page, '/news');
  await follow(page, '/users');
  await follow(page, '/news');
  await page.goBack();
  await expect(page).toHaveURL(/\/users$/);
  await expect(heading(page)).toBeVisible();

  const seen = await frames(page);
  expect([...new Set(seen.map((frame) => frame.path))]).toEqual(expect.arrayContaining(['/news', '/users']));
  expect([...new Set(seen.map((frame) => `${frame.badge} | ${frame.name}`))]).toEqual(['7 | Messages, 7 unread']);
  expect(asked()).toBe(1);
});

test('A reload shows the number without waiting for an answer', async ({ page, context }) => {
  const asked = await countsAre(context, () => 7);
  await loginAs(page, 'player1');
  await expect(badge(page)).toHaveText('7');

  await page.reload();
  await expect(badge(page)).toHaveText('7');
  expect(asked()).toBe(1);
});

test('When the number is 5 minutes old, the next page keeps it until the new one is there', async ({ page, context }) => {
  await page.clock.install();
  let count = 7;
  await countsAre(context, () => count);
  await watchFrames(page);
  await loginAs(page, 'player1');
  await expect(badge(page)).toHaveText('7');

  // A hidden tab does not ask by itself.
  await setHidden(page, true);
  await page.clock.fastForward(6 * MINUTE);
  count = 8;
  await forgetFrames(page);
  await page.evaluate(() => { Object.defineProperty(document, 'hidden', { configurable: true, get: () => false }); });
  await follow(page, '/news');
  await expect(badge(page)).toHaveText('8');

  const badges = (await frames(page)).map((frame) => frame.badge);
  expect(badges.filter((text, i) => text !== badges[i - 1])).toEqual(['7', '8']);
});

test('A number older than a login may last is not shown again', async ({ page, context }) => {
  await page.clock.install();
  let count = 7;
  await countsAre(context, () => count);
  await watchFrames(page);
  await loginAs(page, 'player1');
  await expect(badge(page)).toHaveText('7');

  await setHidden(page, true);
  await page.clock.fastForward(21 * MINUTE);
  count = 8;
  // Nobody sees the hidden tab, so what counts starts when it is shown again.
  await page.evaluate(() => {
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => false });
    document.dispatchEvent(new Event('visibilitychange'));
    (window as unknown as WatchedWindow).frames.length = 0;
  });
  await expect(badge(page)).toHaveText('8');

  expect((await frames(page)).map((frame) => frame.badge)).not.toContain('7');
});

for (const [count, text] of [[99, '99'], [100, '99+'], [120, '99+']] as const) {
  test(`${count} unread messages show as "${text}", and the name keeps the count`, async ({ page, context }) => {
    await countsAre(context, () => count);
    await loginAs(page, 'player1');
    await expect(badge(page)).toHaveText(text);
    await expect(inbox(page)).toHaveAttribute('aria-label', `Messages, ${count} unread`);
  });
}

test('Nothing unread shows no number', async ({ page, context }) => {
  const asked = await countsAre(context, () => 0);
  await watchFrames(page);
  await loginAs(page, 'player1');
  await expect.poll(asked).toBe(1);
  await page.waitForTimeout(2 * ANSWER_TAKES);
  await follow(page, '/news');

  expect([...new Set((await frames(page)).map((frame) => `${frame.badge} | ${frame.name}`))]).toEqual(['null | Messages']);
  expect(asked()).toBe(1);
});

test('The next player in the same tab never sees the number of the one before', async ({ page, context }) => {
  let count = 7;
  await countsAre(context, () => count);
  await watchFrames(page);
  await loginAs(page, 'player1');
  await expect(badge(page)).toHaveText('7');

  // Straight to the next login, without a page for visitors in between.
  count = 3;
  await loginAs(page, 'player2');
  await expect(badge(page)).toHaveText('3');

  const seen = await frames(page);
  expect(seen.every((frame) => frame.player === 'player2')).toBe(true);
  expect(seen.map((frame) => frame.badge)).not.toContain('7');
});

test('A page left open shows no number of a player who logged in meanwhile in another tab', async ({ page, context }) => {
  await page.clock.install();
  let count = 7;
  const asked = await countsAre(context, () => count);
  await watchFrames(page);
  await loginAs(page, 'player1');
  await expect(badge(page)).toHaveText('7');

  count = 3;
  const other = await context.newPage();
  await loginAs(other, 'player2');
  await expect(badge(other)).toHaveText('3');
  await other.close();

  const before = asked();
  await page.clock.fastForward(5 * MINUTE);
  await expect.poll(asked).toBe(before + 1);
  await expect(badge(page)).toBeHidden();
  await expect(inbox(page)).toHaveAttribute('aria-label', 'Messages');

  // The next page is the other player's, with their number from its first frame on.
  await forgetFrames(page);
  await follow(page, '/news');
  await expect(badge(page)).toHaveText('3');
  const seen = await frames(page);
  expect(seen.filter((frame) => frame.player === 'player1' && frame.badge !== null)).toEqual([]);
  expect(seen.filter((frame) => frame.player === 'player2' && frame.badge !== '3')).toEqual([]);
});

test('When the login has ended, the number goes, and no "?" stands in for it', async ({ page, context }) => {
  await page.clock.install();
  await countsAre(context, () => 7);
  await watchFrames(page);
  await loginAs(page, 'player1');
  await expect(badge(page)).toHaveText('7');

  await context.clearCookies();
  await page.clock.fastForward(5 * MINUTE);
  await expect(badge(page)).toBeHidden();
  await expect(inbox(page)).toHaveAttribute('aria-label', 'Messages');
  expect((await frames(page)).map((frame) => frame.badge)).not.toContain('?');
});

test('After logging out, neither Back nor a link shows a page or the number of the player', async ({ page, context }) => {
  await countsAre(context, () => 7);
  await watchFrames(page);
  await loginAs(page, 'player1');
  await expect(badge(page)).toHaveText('7');
  await follow(page, '/news');
  await follow(page, '/users');

  await logOut(page);
  await forgetFrames(page);

  // The page the player left last, the one before it, and a link to a page
  // that Turbo would first show from its memory.
  await page.goBack();
  await expect(page).toHaveURL(/\/users$/);
  await expect(loginLink(page)).toBeVisible();
  await page.goBack();
  await expect(page).toHaveURL(/\/news$/);
  await expect(loginLink(page)).toBeVisible();
  await follow(page, '/users');
  await expect(loginLink(page)).toBeVisible();

  expect((await frames(page)).filter((frame) => frame.player !== null || frame.name !== null)).toEqual([]);
});

test('After the login has ended, Back shows no page of the player either', async ({ page, context }) => {
  await countsAre(context, () => 7);
  await watchFrames(page);
  await loginAs(page, 'player1');
  await expect(badge(page)).toHaveText('7');
  await follow(page, '/news');

  await context.clearCookies();
  await follow(page, '/users');
  await expect(loginLink(page)).toBeVisible();
  await forgetFrames(page);

  await page.goBack();
  await expect(page).toHaveURL(/\/news$/);
  await expect(loginLink(page)).toBeVisible();
  expect((await frames(page)).filter((frame) => frame.player !== null || frame.name !== null)).toEqual([]);
});

test('Nothing about the player stays in the browser tab after logging out', async ({ page, context }) => {
  await countsAre(context, () => 7);
  await loginAs(page, 'player1');
  await expect(badge(page)).toHaveText('7');

  await logOut(page);
  expect(await page.evaluate(() => Object.keys(sessionStorage).length + Object.keys(localStorage).length)).toBe(0);
});
