import { test, expect } from '@playwright/test';
import { describePaginatedList } from './helpers/pagination';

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
