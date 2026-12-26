import { test, expect, type Locator, type Page } from '@playwright/test';

// The search on top of the player list (design/daylight README "Players: the
// search"). What it finds is PlayerSearchTest's and UserListSearchPageTest's.

const form = (page: Page): Locator => page.getByRole('search');
const field = (page: Page): Locator => form(page).getByLabel('Callsign, team or BZID');
const title = (page: Page): Locator => page.locator('#all-players-title');
const callsigns = (page: Page): Promise<string[]> => page.locator('#player-list tbody th a').allInnerTexts();
// The search waits folded behind one line until it is used.
const unfold = async (page: Page): Promise<void> => {
    if (!(await field(page).isVisible())) {
        await page.locator('summary', { hasText: 'Search players' }).click();
    }
};

for (const [label, width] of [['phone', 320], ['desktop', 1280]] as const) {
    test(`on a ${label}, Enter shows the players found and puts the reader there`, async ({ page }) => {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto('/users');
        await expect(field(page), 'folded').toBeHidden();
        await page.locator('summary', { hasText: 'Search players' }).click();
        await expect(field(page)).toBeVisible();
        const boxes = await Promise.all([form(page).getByLabel('Show'), form(page).getByRole('button', { name: 'Search' })].map((control) => control.boundingBox()));
        expect(boxes[0]!.y, 'the choice and the button share a line').toBeCloseTo(boxes[1]!.y, 0);
        expect(boxes[0]!.height).toBeGreaterThanOrEqual(44);

        await field(page).fill('FEREE1');
        await field(page).press('Enter');

        await expect(title(page)).toHaveText('Players matching “FEREE1”');
        await expect(title(page)).toBeFocused();
        await expect(title(page)).toBeInViewport();
        expect(await callsigns(page)).toContain('referee1');
        await expect(field(page)).toHaveValue('FEREE1');
        await expect(page.locator('turbo-frame#online-now')).toHaveCount(0);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);

        // The button is free again, also on the page Back shows.
        await page.goBack();
        await expect(title(page)).toHaveText('All players');
        // Browsers keep what was typed for the way back.
        await unfold(page);
        await field(page).clear();
        await form(page).getByLabel('Show').selectOption('No team');
        await form(page).getByRole('button', { name: 'Search' }).click();
        await expect(title(page)).toHaveText('Players without a team');
        await page.getByRole('link', { name: 'Show all players' }).click();
        await expect(page).toHaveURL(/\/users$/);
    });
}

test('sorting stays within the search', async ({ page }) => {
    await page.goto('/users?show=without');

    await page.locator('#player-list').getByRole('columnheader', { name: 'Callsign' }).getByRole('link').click();

    // The heading shows the order at the tap, the address changes with the answer,
    // and the rows come last. Under load WebKit takes most of a second for them.
    await expect(page.locator('#player-list table')).toHaveAttribute('data-order', 'callsign-asc', { timeout: 20_000 });
    await expect(page).toHaveURL(/\/users\?show=without&sort=callsign-asc$/);
    await expect(page.locator('#player-list th[data-column="callsign"]')).toHaveAttribute('aria-sort', 'ascending');
    const names = await callsigns(page);
    // Not their number: other tests found and join teams at the same time.
    expect(names.length).toBeGreaterThan(0);
    await expect(page.locator('#player-list td.col-team a')).toHaveCount(0);
    expect(names).toEqual([...names].sort(new Intl.Collator('en', { numeric: true }).compare));
    await expect(title(page)).toHaveText('Players without a team');
});

test('a long word searched for wraps', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto(`/users?q=${'W'.repeat(120)}`);

    await expect(title(page)).toContainText('No player matches');
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(320);
});

test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('the search works too', async ({ page }) => {
        await page.goto('/users');
        await unfold(page);
        await field(page).fill('referee1');
        await field(page).press('Enter');

        await expect(page).toHaveURL(/\/users\?q=referee1&show=all$/);
        await expect(title(page)).toHaveText('Players matching “referee1”');
    });
});
