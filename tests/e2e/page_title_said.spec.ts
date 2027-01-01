import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// A browser reads the title of a page it loads. Turbo only swaps the body, so a
// screen reader heard nothing after a link; a hidden line says the title now
// (Daylight, "Page changes", the user, 2027-01-01).

const line = (page: Page) => page.locator('[data-page-title]');

// Every text the line got, one entry per time it was said.
async function listen(page: Page): Promise<() => Promise<string[]>> {
    await page.evaluate(() => {
        const said: string[] = [];
        new MutationObserver((changes) => {
            for (const { target, addedNodes } of changes) {
                if (target instanceof Element && target.matches('[data-page-title]') && addedNodes.length > 0) {
                    said.push(target.textContent ?? '');
                }
            }
        }).observe(document, { childList: true, subtree: true });
        Object.assign(window, { said });
    });

    return () => page.evaluate(() => (window as unknown as { said: string[] }).said);
}

const settled = (page: Page) => page.waitForTimeout(600);

test.beforeEach(async ({ page }) => {
    await loginAs(page, 'player1');
    await page.goto('/teams');
});

test('a link, a page seen before, and Back each say the title once', async ({ page }) => {
    // The browser itself reads the first page.
    await expect(line(page)).toHaveText('');
    await expect(line(page)).toHaveAttribute('role', 'status');
    const said = await listen(page);
    const menu = (path: string) => page.locator(`.nav a[href="${path}"]`).first();

    await menu('/users').click();
    await expect(line(page)).toHaveText('Players · BZOWL');
    // From Turbo's memory first, then from the server: two renders, one line.
    await menu('/teams').click();
    await expect(line(page)).toHaveText('Teams · BZOWL');
    await settled(page);
    await page.goBack();
    await expect(line(page)).toHaveText('Players · BZOWL');
    await settled(page);

    expect(await said()).toEqual(['Players · BZOWL', 'Teams · BZOWL', 'Players · BZOWL']);
});

test('the next page of a list is said although its title is the same', async ({ page }) => {
    await page.goto('/users');
    const said = await listen(page);
    for (const number of [2, 3]) {
        await page.locator('.pagination a[rel="next"]').click();
        await page.waitForURL(new RegExp(`page=${number}$`));
        await expect.poll(said).toHaveLength(number - 1);
    }
    expect(await said()).toEqual(['Players · BZOWL', 'Players · BZOWL']);
});

test('a list sorted in place has its own line, so the title is not said', async ({ page }) => {
    await page.goto('/users');
    const said = await listen(page);
    await page.locator('#player-list th a').first().click();
    await expect(page.locator('[data-sortable-list-target="status"]')).not.toHaveText('');
    await settled(page);
    expect(await said()).toEqual([]);
});

test('a page that puts the focus on its own message does not say the title too', async ({ page }) => {
    await page.goto('/messages/create');
    const said = await listen(page);
    await page.getByRole('button', { name: 'Send' }).click();
    await expect(page.locator('.alert--error')).toBeFocused();
    await settled(page);
    expect(await said()).toEqual([]);
});
