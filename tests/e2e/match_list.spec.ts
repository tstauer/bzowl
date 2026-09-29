import { test, expect } from '@playwright/test';

// The match list shows one page at a time (50 matches, newest first) with a
// page navigation below the table. The demo fixtures hold a league-sized
// history (DemoDataStory::MATCH_COUNT), so the list always spans many pages.

const matchRows = (page: import('@playwright/test').Page) =>
  page.locator('table tbody tr td[data-label="Date"] a');

test('The match list pages forward and back through the matches', async ({ page }) => {
  await page.goto('/matches');

  const pager = page.getByRole('navigation', { name: 'Match pages' });
  await expect(pager).toBeVisible();
  await expect(matchRows(page)).toHaveCount(50);
  await expect(pager.getByRole('link', { name: '1', exact: true })).toHaveAttribute('aria-current', 'page');
  await expect(pager).toContainText('1–50 of');
  await expect(pager.getByRole('link', { name: 'Previous' })).toHaveCount(0);

  const firstPageNewestHref = await matchRows(page).first().getAttribute('href');
  const firstPageOldest = await matchRows(page).last().textContent();

  await pager.getByRole('link', { name: 'Next' }).click();
  await expect(page).toHaveURL(/[?&]page=2\b/);
  await expect(pager.getByRole('link', { name: '2', exact: true })).toHaveAttribute('aria-current', 'page');
  await expect(pager).toContainText('51–100 of');
  await expect(matchRows(page)).toHaveCount(50);

  // Newest first across the page boundary: page 2 continues where page 1 ended.
  const secondPageNewest = (await matchRows(page).first().textContent()) ?? '';
  expect(secondPageNewest <= (firstPageOldest ?? '')).toBe(true);

  await pager.getByRole('link', { name: 'Previous' }).click();
  await expect(page).toHaveURL(/[?&]page=1\b/);
  await expect(pager.getByRole('link', { name: '1', exact: true })).toHaveAttribute('aria-current', 'page');
  // By link, not position: match_create.spec.ts may add a newer match meanwhile.
  await expect(page.locator(`table tbody a[href="${firstPageNewestHref}"]`)).toHaveCount(1);
});

test('The match list jumps to the last page and stops there', async ({ page }) => {
  await page.goto('/matches');

  const pager = page.getByRole('navigation', { name: 'Match pages' });
  // The last page number is the final numbered link in the navigation.
  const lastLink = pager.locator('a.pagination__link:not([rel])').last();
  const lastPage = (await lastLink.textContent())?.trim() ?? '';
  expect(Number(lastPage)).toBeGreaterThan(2);

  await lastLink.click();
  await expect(page).toHaveURL(new RegExp(`[?&]page=${lastPage}\\b`));
  await expect(pager.getByRole('link', { name: lastPage, exact: true })).toHaveAttribute('aria-current', 'page');
  await expect(pager.getByRole('link', { name: 'Next' })).toHaveCount(0);
  await expect(pager.getByRole('link', { name: 'Previous' })).toBeVisible();

  const count = await matchRows(page).count();
  expect(count).toBeGreaterThan(0);
  expect(count).toBeLessThanOrEqual(50);
});

test('A match list page that does not exist answers 404', async ({ page }) => {
  const response = await page.goto('/matches?page=9999');
  expect(response?.status()).toBe(404);
});
