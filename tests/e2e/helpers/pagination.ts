import { test, expect, type Locator, type Page } from '@playwright/test';

/**
 * Describes one paginated list (App\Service\ListPaginator rendered through
 * templates/components/pagination.html.twig).
 */
export interface PaginatedList {
  /** Human-readable name used in the test titles, e.g. "match list". */
  name: string;
  /** Path of the list, e.g. "/matches". */
  path: string;
  /** Accessible name of the page navigation, e.g. "Match pages". */
  pagerLabel: string;
  perPage: number;
  /** Selector matching exactly one link per listed item (its detail page). */
  itemLinks: string;
}

export const pagerOf = (page: Page, list: PaginatedList): Locator =>
  page.getByRole('navigation', { name: list.pagerLabel });

export async function expectCurrentPage(pager: Locator, pageNumber: number): Promise<void> {
  await expect(pager.getByRole('link', { name: `Page ${pageNumber}`, exact: true })).toHaveAttribute('aria-current', 'page');
}

/**
 * Registers the shared pagination contract for a list: paging forward and
 * back, jumping to the last page, and 404 for pages outside the list. The
 * fixtures must fill at least three pages. List-specific checks (order,
 * extra blocks) stay in the list's own spec.
 */
export function describePaginatedList(list: PaginatedList): void {
  const items = (page: Page) => page.locator(list.itemLinks);

  test.describe(`${list.name} pagination`, () => {
    test('pages forward and back', async ({ page }) => {
      await page.goto(list.path);

      const pager = pagerOf(page, list);
      await expect(pager).toBeVisible();
      await expect(items(page)).toHaveCount(list.perPage);
      await expectCurrentPage(pager, 1);
      // In words: a screen reader read "1–20" as one number.
      await expect(pager).toContainText(`1 to ${list.perPage} of`);
      await expect(pager.getByRole('link', { name: 'Previous' })).toHaveCount(0);

      const firstHref = await items(page).first().getAttribute('href');

      await pager.getByRole('link', { name: 'Next' }).click();
      await expect(page).toHaveURL(/[?&]page=2\b/);
      await expectCurrentPage(pager, 2);
      await expect(pager).toContainText(`${list.perPage + 1} to ${2 * list.perPage} of`);
      await expect(items(page)).toHaveCount(list.perPage);

      await pager.getByRole('link', { name: 'Previous' }).click();
      await expect(page).toHaveURL(/[?&]page=1\b/);
      await expectCurrentPage(pager, 1);
      // By link, not position: a parallel spec may add a newer item meanwhile.
      await expect(page.locator(`${list.itemLinks}[href="${firstHref}"]`)).toHaveCount(1);
    });

    test('jumps to the last page and stops there', async ({ page }) => {
      await page.goto(list.path);

      const pager = pagerOf(page, list);
      // The last page number is the final numbered link in the navigation.
      const lastLink = pager.locator('a.pagination__link:not([rel])').last();
      const lastPage = Number((await lastLink.textContent())?.trim());
      expect(lastPage).toBeGreaterThan(2);

      await lastLink.click();
      await expect(page).toHaveURL(new RegExp(`[?&]page=${lastPage}\\b`));
      await expectCurrentPage(pager, lastPage);
      await expect(pager.getByRole('link', { name: 'Next' })).toHaveCount(0);
      await expect(pager.getByRole('link', { name: 'Previous' })).toBeVisible();

      const count = await items(page).count();
      expect(count).toBeGreaterThan(0);
      expect(count).toBeLessThanOrEqual(list.perPage);
    });

    test('answers 404 for a page that does not exist', async ({ page }) => {
      const response = await page.goto(`${list.path}?page=9999`);
      expect(response?.status()).toBe(404);
    });
  });
}
