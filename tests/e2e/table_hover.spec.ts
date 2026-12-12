import { test, expect } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';

// Guards the mobile-first table behavior in assets/styles/components/_tables.scss:
// zebra striping and row hover are classic-layout enhancements and must not
// leak into the stacked mobile card layout.

const backgroundColor = (row: Locator): Promise<string> =>
  row.evaluate((el) => window.getComputedStyle(el).backgroundColor);

const settleTransition = (row: Locator): Promise<unknown> =>
  row.evaluate((node) => Promise.all(node.getAnimations().map((animation) => animation.finished)));

// The player list is a striped table. The one table that stacks into cards on
// a phone, the server list, is empty in the demo data, so the stacked tests
// give the striped player list the same class: whether the stripes and the
// hover leak into the cards is a matter of components/_tables.scss alone.
const listRows = (page: Page): Locator => page.locator('.table--striped tbody tr');
const cardRows = (page: Page): Locator => page.locator('.table--responsive tbody tr');
// "Online now" loads after the page and may move the table: a row that moves
// away from under the pointer loses its tint.
const onlineNowLoaded = (page: Page): Promise<void> => expect(page.locator('turbo-frame#online-now')).toHaveAttribute('complete', '');

const openStackedList = async (page: Page): Promise<void> => {
  await page.goto('/users');
  await onlineNowLoaded(page);
  await page.locator('table.table--striped').evaluate((table) => table.classList.add('table--responsive'));
  await expect(cardRows(page).nth(1)).toBeVisible();
  await expect(cardRows(page).first()).toHaveCSS('display', 'block');
  // The switch itself starts the rows' background transition.
  await cardRows(page).evaluateAll((rows) => Promise.all(rows.flatMap((row) => row.getAnimations().map((a) => a.finished))));
};

test('Desktop tints odd and even rows alike on hover', async ({ page }) => {
  await page.goto('/users');
  await onlineNowLoaded(page);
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
    await openStackedList(page);
    const rows = cardRows(page);
    expect(await backgroundColor(rows.nth(0))).toBe(await backgroundColor(rows.nth(1)));
  });

  test('mouse hover does not tint stacked cards', async ({ page }) => {
    await openStackedList(page);
    const row = cardRows(page).nth(0);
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
      await openStackedList(page);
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
