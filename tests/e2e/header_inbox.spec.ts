import { test, expect, type Browser, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';
import { pick } from './helpers/picker';

// The unread count at the envelope in the header (docs/design/daylight.md
// "Mobile"): the page carries the envelope without a number, the browser loads
// the count, refreshes it every 5 minutes while the tab is visible, and shows a
// grey "?" when a load fails (the user, 2026-11-12). The envelope shows in
// Daylight on phones.

const FIVE_MINUTES = 5 * 60 * 1000;

// Other specs may send player1 messages meanwhile: the checks compare the
// name with the number shown, and a load is proven by a changed name.
test.describe.configure({ mode: 'serial' });

async function onPhone(page: Page): Promise<void> {
  await page.context().addCookies([{ name: 'theme', value: 'daylight', url: 'http://nginx', sameSite: 'Lax' }]);
  await page.setViewportSize({ width: 393, height: 852 });
}

const inbox = (page: Page) => page.locator('a.site-header__inbox');
const count = (page: Page) => inbox(page).locator('.site-header__count');

// The count the server gives player1 right now.
async function unread(page: Page): Promise<number> {
  const html = await (await page.request.get('/messages/inbox-link')).text();
  const match = html.match(/aria-label="Messages, (\d+) unread"/);
  return match ? Number(match[1]) : 0;
}

// The count in the link's name, 0 for "Messages".
async function named(page: Page): Promise<number> {
  const name = (await inbox(page).getAttribute('aria-label')) ?? '';
  const match = name.match(/^Messages, (\d+) unread$/);
  return match ? Number(match[1]) : 0;
}

function shown(n: number): string {
  return n > 99 ? '99+' : String(n);
}

// player2 sends player1 a message from a browser of its own.
async function sendToPlayer1(browser: Browser): Promise<void> {
  const context = await browser.newContext();
  const page = await context.newPage();
  await loginAs(page, 'player2');
  await page.goto('/messages/create');
  await page.fill('#message_edit_subject', `E2E header count ${Date.now()}`);
  await page.fill('#message_edit_content', 'Written by the Playwright E2E suite.');
  await pick(page, 'To', 'player1');
  await page.getByRole('button', { name: 'Send' }).click();
  await expect(page.locator('.message-view__subject')).toBeVisible();
  await context.close();
}

async function setHidden(page: Page, hidden: boolean): Promise<void> {
  await page.evaluate((value) => {
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => value });
    Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => (value ? 'hidden' : 'visible') });
    document.dispatchEvent(new Event('visibilitychange'));
  }, hidden);
}

test('The count appears after the page, with the exact count in the name', async ({ page, browser }) => {
  await onPhone(page);
  await loginAs(page, 'player1');
  await sendToPlayer1(browser);
  const n = await unread(page);
  expect(n).toBeGreaterThan(0);

  await page.goto('/news');
  await expect(count(page)).toBeVisible();
  const x = await named(page);
  expect(x).toBeGreaterThanOrEqual(n);
  await expect(count(page)).toHaveText(shown(x));
  await expect(count(page)).toHaveAttribute('aria-hidden', 'true');
});

for (const [label, fail] of [
  ['the server answers 500', (route: import('@playwright/test').Route) => route.fulfill({ status: 500, contentType: 'text/html', body: '<p>error</p>' })],
  ['the network fails', (route: import('@playwright/test').Route) => route.abort()],
] as const) {
  test(`When ${label}, a grey "?" says so and the page stays`, async ({ page }) => {
    await onPhone(page);
    await loginAs(page, 'player1');
    await page.route('**/messages/inbox-link', fail);

    await page.goto('/news');
    await expect(count(page)).toHaveText('?');
    await expect(count(page)).toHaveClass(/site-header__count--unknown/);
    await expect(inbox(page)).toHaveAttribute('aria-label', 'Messages, could not check for new ones');
    await expect(page).toHaveURL(/\/news$/);
    await expect(page.locator('h1')).toBeVisible();
  });
}

test('Every 5 minutes the count is loaded again; a failure shows "?", the next success the count', async ({ page, browser }) => {
  await onPhone(page);
  await page.clock.install();
  await loginAs(page, 'player1');
  const n = await unread(page);

  await page.goto('/news');
  const first = n ? `Messages, ${n} unread` : 'Messages';
  await expect(inbox(page)).toHaveAttribute('aria-label', first);

  await sendToPlayer1(browser);
  await page.clock.runFor(FIVE_MINUTES - 1000);
  await expect(inbox(page)).toHaveAttribute('aria-label', first);
  await page.clock.runFor(1000);
  await expect(inbox(page)).not.toHaveAttribute('aria-label', first);
  const x = await named(page);
  expect(x).toBeGreaterThan(n);
  await expect(count(page)).toHaveText(shown(x));

  await page.route('**/messages/inbox-link', (route) => route.abort());
  await page.clock.runFor(FIVE_MINUTES);
  await expect(count(page)).toHaveText('?');

  await page.unroute('**/messages/inbox-link');
  await page.clock.runFor(FIVE_MINUTES);
  await expect(count(page)).not.toHaveText('?');
  await expect(count(page)).toHaveText(shown(await named(page)));
});

test('A hidden tab does not load; shown again after 5 minutes, it loads at once', async ({ page, browser }) => {
  await onPhone(page);
  await page.clock.install();
  await loginAs(page, 'player1');
  const n = await unread(page);

  await page.goto('/news');
  const first = n ? `Messages, ${n} unread` : 'Messages';
  await expect(inbox(page)).toHaveAttribute('aria-label', first);

  let loads = 0;
  await page.route('**/messages/inbox-link', (route) => {
    loads += 1;
    return route.continue();
  });
  await setHidden(page, true);
  await sendToPlayer1(browser);
  await page.clock.runFor(3 * FIVE_MINUTES);
  expect(loads).toBe(0);

  await setHidden(page, false);
  await expect(inbox(page)).not.toHaveAttribute('aria-label', first);
  expect(await named(page)).toBeGreaterThan(n);
  expect(loads).toBe(1);
});
