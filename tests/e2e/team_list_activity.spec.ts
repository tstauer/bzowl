import { test, expect } from '@playwright/test';

// The Active tab explains "Activity" only where its column shows: the
// sentence and the column hide on phones together (README "Teams: Activity
// explained"; .wide-only and .col-wide measure the same container).

const sentence = 'Activity counts the match minutes of the last 45 days';

test('on a wide screen the lede explains the Activity column', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/teams');
    await expect(page.getByRole('columnheader', { name: 'Activity' })).toBeVisible();
    await expect(page.locator('p.tab-lede .wide-only')).toBeVisible();
    await expect(page.locator('p.tab-lede')).toContainText(sentence);
});

test('on a phone neither the column nor the sentence shows', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto('/teams');
    await expect(page.getByRole('columnheader', { name: 'Activity' })).toBeHidden();
    await expect(page.locator('p.tab-lede .wide-only')).toBeHidden();
});
