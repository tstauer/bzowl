import { test, expect, type Locator, type Page } from '@playwright/test';

// The player page's match list (design/daylight README "Player page: many
// matches, pages of 10"): the team page's list (components/match_list.html.twig)
// seen from the player, paged by 10, sorted in its own frame.

// The most active player of the demo league has more than ten matches.
const openBusyPlayer = async (page: Page): Promise<void> => {
    await page.goto('/users');
    const players = await page.locator('table tbody th.col-player a').evaluateAll((links) => links.map((link) => link.getAttribute('href')!));
    for (const href of players) {
        await page.goto(href);
        if (await page.getByRole('navigation', { name: 'Pages of matches' }).count() > 0) {
            return;
        }
    }
    throw new Error('Fixture: no player on the first list page has more than ten matches.');
};

const frame = (page: Page): Locator => page.locator('turbo-frame#player-matches');
const numbers = (page: Page): Promise<number[]> =>
    frame(page).locator('tbody td.team-matches__no').allTextContents().then((texts) => texts.map((text) => Number(text.trim().slice(1))));

test('pages by ten and sorts inside its own frame, each row for the player’s side', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await openBusyPlayer(page);
    const url = page.url();

    const first = await numbers(page);
    expect(first).toHaveLength(10);
    expect([...first].sort((a, b) => b - a)).toEqual(first);
    await expect(frame(page).locator('tbody th').first()).toContainText(/ for /);

    await frame(page).getByRole('link', { name: 'Next' }).click();
    await expect(page).toHaveURL(/page=2/);
    await expect.poll(() => numbers(page).then((list) => list[0])).toBeLessThan(first[first.length - 1]);

    await frame(page).locator('th[data-column="no"]').getByRole('link').click();
    await expect(page).toHaveURL(/sort=no-asc/);
    await expect.poll(() => numbers(page).then((list) => list[0])).toBeLessThan(first[first.length - 1]);
    expect(page.url().startsWith(url.split('?')[0])).toBe(true);
});
