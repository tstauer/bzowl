import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The deactivate page as the reference's team-deactivate: one column of 48rem
// at most, the numbers in the table right-aligned, and the reason below the
// list in the muted colour, apart from the list. Opening the page saves nothing.

const openLeagueTeamDeactivate = async (page: Page): Promise<void> => {
    await loginAs(page, 'admin1');
    await page.goto('/teams');
    await page.getByRole('link', { name: 'League Team', exact: true }).first().click();
    await page.waitForURL(/\/teams\/\d+\/show$/);
    await page.goto(page.url().replace(/\/show$/, '/deactivate'));
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Deactivate League Team?');
};

test('The deactivate page is one column with the numbers on the right', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await openLeagueTeamDeactivate(page);

    for (const box of [page.locator('main table'), page.locator('section[aria-labelledby="what-happens"]')]) {
        expect((await box.boundingBox())!.width).toBeLessThanOrEqual(48 * 16 + 1);
    }
    // The table and the box are as far apart as the reference's (1.5rem).
    const tableBottom = await page.locator('main .table-wrapper').evaluate((w) => w.getBoundingClientRect().bottom);
    const boxTop = await page.locator('section[aria-labelledby="what-happens"]').evaluate((s) => s.getBoundingClientRect().top);
    expect(boxTop - tableBottom).toBeCloseTo(24, 0);
    for (const cell of await page.locator('main table .col-num').all()) {
        await expect(cell).toHaveCSS('text-align', 'end');
    }

    const why = page.locator('.confirm__why');
    const list = page.locator('.confirm__list');
    expect((await why.boundingBox())!.y - ((await list.boundingBox())!.y + (await list.boundingBox())!.height)).toBeGreaterThanOrEqual(12);
    expect(await why.evaluate((p) => getComputedStyle(p).color)).not.toBe(await list.evaluate((ul) => getComputedStyle(ul).color));
});

test('At 320 px the page does not scroll sideways', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await openLeagueTeamDeactivate(page);

    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
});
