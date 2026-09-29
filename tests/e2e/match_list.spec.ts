import { test, expect } from '@playwright/test';
import { describePaginatedList, pagerOf, type PaginatedList } from './helpers/pagination';

// The match list shows one page at a time (50 matches, newest first) with a
// page navigation below the table. The demo fixtures hold a league-sized
// history (DemoDataStory::MATCH_COUNT), so the list always spans many pages.

const MATCH_LIST: PaginatedList = {
  name: 'match list',
  path: '/matches',
  pagerLabel: 'Match pages',
  perPage: 50,
  itemLinks: 'table tbody tr td[data-label="Date"] a',
};

describePaginatedList(MATCH_LIST);

test('The match list stays newest first across the page boundary', async ({ page }) => {
  await page.goto(MATCH_LIST.path);
  const firstPageOldest = (await page.locator(MATCH_LIST.itemLinks).last().locator('time').getAttribute('datetime')) ?? '';

  await pagerOf(page, MATCH_LIST).getByRole('link', { name: 'Next' }).click();
  await expect(page).toHaveURL(/[?&]page=2\b/);

  // The machine-readable instants are all UTC with the same offset, so string
  // order is chronological order.
  const secondPageNewest = (await page.locator(MATCH_LIST.itemLinks).first().locator('time').getAttribute('datetime')) ?? '';
  expect(secondPageNewest <= firstPageOldest).toBe(true);
});
