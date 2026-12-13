import { test, expect } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';

// Guards assets/styles/components/_tables.scss: zebra striping and row hover
// belong to the wide layout and must not reach the tall rows on phones.

const backgroundColor = (row: Locator): Promise<string> =>
  row.evaluate((el) => window.getComputedStyle(el).backgroundColor);

const settleTransition = (row: Locator): Promise<unknown> =>
  row.evaluate((node) => Promise.all(node.getAnimations().map((animation) => animation.finished)));

// The player list is a striped table.
const listRows = (page: Page): Locator => page.locator('.table--striped tbody tr');
// "Online now" loads after the page and may move the table: a row that moves
// away from under the pointer loses its tint.
const onlineNowLoaded = (page: Page): Promise<void> => expect(page.locator('turbo-frame#online-now')).toHaveAttribute('complete', '');

const openList = async (page: Page): Promise<void> => {
  await page.goto('/users');
  await onlineNowLoaded(page);
  await expect(listRows(page).nth(1)).toBeVisible();
};

test('Desktop tints odd and even rows alike on hover', async ({ page }) => {
  await openList(page);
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

test.describe('On a phone (390px)', () => {
  test.use({ viewport: { width: 390, height: 844 } });

  test('rows keep a uniform background without zebra striping', async ({ page }) => {
    await openList(page);
    const rows = listRows(page);
    expect(await backgroundColor(rows.nth(0))).toBe(await backgroundColor(rows.nth(1)));
  });

  test('mouse hover does not tint the rows', async ({ page }) => {
    await openList(page);
    const row = listRows(page).nth(0);
    const baseline = await backgroundColor(row);

    await row.hover();
    await settleTransition(row);
    expect(await backgroundColor(row)).toBe(baseline);
  });

  test.describe('touch devices', () => {
    // Tall: the development toolbar loads late, over the foot of the window,
    // and would take the tap.
    test.use({ hasTouch: true, viewport: { width: 390, height: 1600 } });

    test('tapping a row does not leave a stuck hover tint', async ({ page }) => {
      await openList(page);
      expect(await page.evaluate(() => window.matchMedia('(hover: hover)').matches)).toBe(false);

      const row = listRows(page).nth(0);
      const baseline = await backgroundColor(row);

      // Tap the row's label area (no link), then verify no hover tint stuck.
      await row.tap({ position: { x: 5, y: 5 } });
      await page.waitForTimeout(200);
      expect(await backgroundColor(row)).toBe(baseline);
    });
  });
});
