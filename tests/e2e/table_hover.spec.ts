import { test, expect } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';

// Guards the mobile-first table behavior in assets/styles/components/_tables.scss:
// zebra striping and row hover are classic-layout enhancements and must not
// leak into the stacked mobile card layout.

const backgroundColor = (row: Locator): Promise<string> =>
  row.evaluate((el) => window.getComputedStyle(el).backgroundColor);

const settleTransition = (row: Locator): Promise<unknown> =>
  row.evaluate((node) => Promise.all(node.getAnimations().map((animation) => animation.finished)));

// The player list is a striped table; a match's results table stacks into
// cards on a phone (the match list is a table of match groups, the team list a
// ranking: neither stacks).
const listRows = (page: Page): Locator => page.locator('.table--striped tbody tr');
const cardRows = (page: Page): Locator => page.locator('.table--responsive tbody tr');
const openAMatch = async (page: Page): Promise<void> => {
  await page.goto('/matches');
  await page.locator('a[href^="/matches/"][href$="/show"]').first().click();
  await expect(cardRows(page).nth(1)).toBeVisible();
};

test('Desktop tints odd and even rows alike on hover', async ({ page }) => {
  await page.goto('/users');
  const odd = listRows(page).nth(0);
  const even = listRows(page).nth(1);

  // Zebra striping is active in the classic layout.
  const oddBase = await backgroundColor(odd);
  const evenBase = await backgroundColor(even);
  expect(oddBase).not.toBe(evenBase);

  // Hover wins over the stripe on odd rows and matches the even-row tint.
  await odd.hover();
  await settleTransition(odd);
  const oddHover = await backgroundColor(odd);
  expect(oddHover).not.toBe(oddBase);

  await even.hover();
  await settleTransition(even);
  expect(await backgroundColor(even)).toBe(oddHover);
});

test.describe('Stacked mobile layout (390px)', () => {
  test.use({ viewport: { width: 390, height: 844 } });

  test('cards keep a uniform background without zebra striping', async ({ page }) => {
    await openAMatch(page);
    const rows = cardRows(page);
    expect(await backgroundColor(rows.nth(0))).toBe(await backgroundColor(rows.nth(1)));
  });

  test('mouse hover does not tint stacked cards', async ({ page }) => {
    await openAMatch(page);
    const row = cardRows(page).nth(0);
    const baseline = await backgroundColor(row);

    await row.hover();
    await settleTransition(row);
    expect(await backgroundColor(row)).toBe(baseline);
  });

  test.describe('touch devices', () => {
    test.use({ hasTouch: true });

    test('tapping a row does not leave a stuck hover tint', async ({ page }) => {
      await openAMatch(page);
      expect(await page.evaluate(() => window.matchMedia('(hover: hover)').matches)).toBe(false);

      const row = cardRows(page).nth(0);
      const baseline = await backgroundColor(row);

      // Tap the row's label area (no link), then verify no hover tint stuck.
      await row.tap({ position: { x: 5, y: 5 } });
      await page.waitForTimeout(200);
      expect(await backgroundColor(row)).toBe(baseline);
    });
  });
});
