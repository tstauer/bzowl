import { test, expect } from '@playwright/test';
import { describePaginatedList } from './helpers/pagination';
import { loginAs } from './helpers/auth';

// The Country column: the flag with the country's name beside it, as in the
// roster (design/daylight README "Players: the country with its flag").
test('the Country column shows the flag beside the country name', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/users');

  const cell = page.locator('table tbody tr td.col-country').filter({ has: page.locator('img.country-flag') }).first();
  await expect(cell).toBeVisible();
  const flag = (await cell.locator('img').boundingBox())!;
  const name = (await cell.evaluate((td) => {
    const range = document.createRange();
    range.selectNodeContents(td.querySelector('span')!.lastChild!);
    const box = range.getBoundingClientRect();
    return { x: box.x, text: range.toString().trim() };
  }));
  expect(name.text).not.toBe('');
  expect(name.x).toBeGreaterThan(flag.x + flag.width - 1);
});

// The own row (design/daylight README "Players: the own row"): the browser
// marks the viewer's row with "You" and the bar; the page is the same HTML
// for everybody (the caching goal).
test('the viewer\'s own row says "You" and carries the bar', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/users');

  const own = page.locator('table tbody tr.is-you');
  await expect(own).toHaveCount(1);
  await expect(own.locator('.col-player a').first()).toHaveText('player1');
  await expect(own.locator('.col-player .your-team-label')).toHaveText('You');
  const bar = await own.locator('th').evaluate((th) => getComputedStyle(th).boxShadow);
  expect(bar).toContain('inset');
  await expect(page.locator('table .your-team-label')).toHaveCount(1);
});

test('a visitor sees no own row', async ({ page }) => {
  await page.goto('/users');
  await expect(page.locator('table tbody tr').first()).toBeVisible();
  await expect(page.locator('table tr.is-you, table .your-team-label')).toHaveCount(0);
});

// The player list shows one page at a time (50 players) with a page
// navigation below the table; the demo teams bring enough members for
// several pages.
describePaginatedList({
  name: 'player list',
  path: '/users',
  pagerLabel: 'Player pages',
  perPage: 50,
  itemLinks: 'table tbody tr th.col-player a',
});

// "You" and "Your team" in "Online now" (design/daylight README "Players:
// 'Online now', each player once", row "You and Your team"): the fragment is
// the same for everybody; the browser marks the viewer's card "You" in place
// of the team, and teammates' cards "Your team" after the team.
test('Online now marks the viewer "You" and a teammate "Your team"', async ({ page, browser }) => {
  await loginAs(page, 'ts');
  // A teammate of ts, whoever the demo data made: another name in their roster.
  const teamPath = await page.locator('#account-menu a:has(.account-menu__team)').getAttribute('href');
  await page.goto(teamPath!);
  const names = await page.locator('.roster .roster__player a').allInnerTexts();
  const teammate = names.map((name) => name.trim()).find((name) => name !== 'ts')!;

  const other = await browser.newContext({ baseURL: 'http://nginx' });
  const teammatePage = await other.newPage();
  // Any page sends the presence heartbeat of a signed-in player.
  const heartbeat = teammatePage.waitForResponse((response) => response.url().endsWith('/presence'));
  await teammatePage.goto(`/login/test/${encodeURIComponent(teammate)}`);
  expect((await heartbeat).status()).toBe(204);

  await page.goto('/users');
  const online = page.locator('section.online-players');
  const you = online.locator('.online-player.is-you');
  await expect(you).toHaveCount(1);
  await expect(you.locator('.online-player__name')).toHaveText('ts');
  await expect(you.locator('.online-player__team')).toHaveText('You');
  const mate = online.locator('.online-player').filter({ has: page.locator('.online-player__name', { hasText: teammate }) });
  await expect(mate.locator('.online-player__team')).toContainText('TS User Team');
  await expect(mate.locator('.your-team-label')).toHaveText('Your team');
  await other.close();
});

test('a visitor sees no "You" in Online now', async ({ page }) => {
  await page.goto('/users');
  await expect(page.locator('#online-now .online-players__list, #online-now .online-players__empty').first()).toBeVisible();
  await expect(page.locator('section.online-players .is-you, section.online-players .your-team-label')).toHaveCount(0);
});
