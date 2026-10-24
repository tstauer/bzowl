import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// A captain sees the roster's extra column with the remove links. Its header
// holds text for screen readers only, which once sat outside the roster's
// scroll box and made the whole page scroll sideways on phones.

const openTeam = async (page: Page, name: string): Promise<void> => {
    await page.goto('/teams');
    await page.getByRole('link', { name, exact: true }).first().click();
    await page.waitForURL(/\/teams\/\d+\/show/);
    // The column shows once the page's script knows who is looking.
    await expect(page.locator('th.roster__action')).toBeVisible();
};

const fitsViewport = (page: Page): Promise<boolean> =>
    page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

for (const width of [320, 375]) {
    test.describe(`on a ${width} px phone`, () => {
        test.use({ viewport: { width, height: 812 } });

        test('the page fits for the captain', async ({ page }) => {
            await loginAs(page, 'captain1');
            await openTeam(page, 'Captain Team');

            expect(await fitsViewport(page)).toBe(true);
        });
    });
}
