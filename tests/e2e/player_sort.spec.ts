import { test, expect, type Locator, type Page } from '@playwright/test';

// Every column of the player list sorts the whole list (design/daylight README
// "Players: every column sorts"). The tap itself, the spinner, and double taps
// are the team page's, see team_sort.spec.ts: the same controller.

const list = (page: Page): Locator => page.locator('turbo-frame#player-list');
const heading = (page: Page, name: string): Locator => list(page).getByRole('columnheader', { name });
const callsigns = (page: Page): Promise<string[]> => list(page).locator('tbody th a').allInnerTexts();
// Turbo puts the list in over several frames; under load that takes a while.
const arrived = expect.configure({ timeout: 20_000 });

for (const [label, width, shown] of [
    ['phone', 320, ['Callsign', 'Last seen ↓']],
    ['desktop', 1280, ['Callsign', 'Team', 'Country', 'Rating', 'Activity', 'Joined', 'Last seen ↓']],
] as const) {
    test(`on a ${label}, a tap on Callsign sorts the list and keeps the rest of the page`, async ({ page }) => {
        await page.setViewportSize({ width, height: 1600 });
        await page.goto('/users');
        await expect(page.locator('turbo-frame#online-now')).toHaveAttribute('complete', '');
        expect(await list(page).locator('thead th a:visible').allInnerTexts()).toEqual(shown);
        for (const link of await list(page).locator('thead th a:visible').all()) {
            expect((await link.boundingBox())!.height, 'easy to hit').toBeGreaterThanOrEqual(24);
        }
        await expect(list(page).locator('.section-lede'), 'quiet, as under other headings').toHaveCSS('color', 'rgb(78, 84, 112)');
        await page.evaluate(() => document.querySelector('turbo-frame#online-now')!.setAttribute('data-kept', ''));

        await heading(page, 'Callsign').getByRole('link').click();

        await arrived(page.locator('[data-controller~="sortable-list"] > [role="status"]')).toHaveText('Sorted. By callsign, A to Z.');
        await expect(page).toHaveURL(/\/users\?sort=callsign-asc$/);
        await expect(heading(page, 'Callsign')).toHaveAttribute('aria-sort', 'ascending');
        await expect(heading(page, 'Callsign').getByRole('link')).toBeFocused();
        await expect(page.locator('turbo-frame#online-now')).toHaveAttribute('data-kept', '');
        const names = await callsigns(page);
        expect(names).toEqual([...names].sort(new Intl.Collator('en', { numeric: true }).compare));
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);

        // The next page keeps the order.
        await page.locator('.pagination__link[rel="next"]').click();
        await expect(page).toHaveURL(/sort=callsign-asc.*page=2|page=2.*sort=callsign-asc/);
        await expect(heading(page, 'Callsign')).toHaveAttribute('aria-sort', 'ascending');
    });
}

test.describe('without JavaScript', () => {
    // Tall: the development toolbar stays over the foot of the window here.
    test.use({ javaScriptEnabled: false, viewport: { width: 1280, height: 1600 } });

    test('the headings are links that load the sorted list', async ({ page }) => {
        await page.goto('/users');
        await heading(page, 'Rating').getByRole('link').click();

        await expect(page).toHaveURL(/\/users\?sort=rating-desc$/);
        const ratings = (await list(page).locator('tbody .rating__num').allInnerTexts()).map(Number);
        expect(ratings).toEqual([...ratings].sort((a, b) => b - a));
    });
});
