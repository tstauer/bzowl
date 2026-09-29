import { test, expect } from '@playwright/test';
import { describePaginatedList } from './helpers/pagination';

test('Country flag is displayed to the right of the player name on the user list', async ({ page }) => {
  await page.goto('/users');

  // Find the first user row that has a flag image
  const firstUserRow = page.locator('table caption:has-text("Active players")').locator('..').locator('tbody tr').filter({ has: page.locator('img') }).first();

  // Wait for the row to be visible
  await expect(firstUserRow).toBeVisible();

  const nameLink = firstUserRow.locator('td[data-label="Name"] a');
  const flagImg = firstUserRow.locator('td[data-label="Name"] img');

  const linkBox = await nameLink.boundingBox();
  const imgBox = await flagImg.boundingBox();

  expect(linkBox).not.toBeNull();
  expect(imgBox).not.toBeNull();

  if (linkBox && imgBox) {
    // The image should be strictly to the right of the link (allowing a small overlap in subpixels if any, but logically to the right)
    expect(imgBox.x).toBeGreaterThan(linkBox.x + linkBox.width - 2);

    // The image should be on the same horizontal line, so its Y coordinate should be close to the link's Y
    // specifically, the image should not be fully below the link.
    expect(imgBox.y).toBeLessThan(linkBox.y + linkBox.height);
  }
});

// The player list shows one page at a time (50 players) with a page
// navigation below the table; the demo teams bring enough members for
// several pages.
describePaginatedList({
  name: 'player list',
  path: '/users',
  pagerLabel: 'Player pages',
  perPage: 50,
  itemLinks: 'table tbody tr td[data-label="Name"] a',
});
