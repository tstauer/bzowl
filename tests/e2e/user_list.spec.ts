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
