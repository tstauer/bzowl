import { test, expect, type Locator, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The server list has five columns, six for admins: they need about 930 px.
// Before that the row stays the row of a phone, with owner, address and last
// update in a line under the name (design/daylight README, 2026-12-28).
// No fixture has a server, so the test adds one and deletes it again.
const OWNER = 'baumbach.clemens';
const LONG_OWNER = 'averylongcallsignwithoutbreaks1';

const hidden = (page: Page): Promise<number> =>
    page.locator('main .table-wrapper').evaluate((el) => el.scrollWidth - el.clientWidth);

// The words of the name that stand on more than one line.
const cut = (cell: Locator): Promise<string[]> => cell.evaluate((el) => {
    const text = el.firstChild as Text;
    const tall = (from: number, to: number): number => {
        const range = document.createRange();
        range.setStart(text, from);
        range.setEnd(text, to);
        return range.getBoundingClientRect().height;
    };
    return [...text.data.matchAll(/\S+/g)]
        .filter((word) => tall(word.index, word.index + word[0].length) > 1.5 * tall(word.index, word.index + 1))
        .map((word) => word[0]);
});

test('the server list keeps the row of a phone until its columns fit', async ({ page }) => {
    await page.setViewportSize({ width: 768, height: 900 });
    await loginAs(page, 'admin1');
    const name = `E2E Practice server ${Date.now().toString(36)}`;
    await page.goto('/servers/add');
    await page.fill('#server_edit_name', name);
    await page.fill('#server_edit_owner', OWNER);
    await page.fill('#server_edit_host', 'league.example.org');
    await page.fill('#server_edit_port', String(20000 + Math.floor(Math.random() * 20000)));
    await page.getByRole('button', { name: 'Add server' }).click();
    const row = page.locator('tbody tr').filter({ hasText: name });
    const columns = row.locator('td.col-wide');
    const under = row.locator('.row-meta');
    let stackedOnDelete: boolean;
    let hiddenOnDelete: number;

    try {
        await test.step('on a tablet: owner, address and buttons under the name', async () => {
            await expect(row).toBeVisible();
            await expect.soft(under).toBeVisible();
            await expect.soft(under).toContainText(`${OWNER} · league.example.org:`);
            await expect.soft(row.locator('.row-action').getByRole('link', { name: 'Edit' })).toBeVisible();
            await expect.soft(columns.first()).toBeHidden();
            expect.soft(await hidden(page), 'the table fits its frame').toBeLessThanOrEqual(0);
            expect.soft(await cut(row.locator('th'))).toEqual([]);
        });

        await test.step('at 1024 px: the columns', async () => {
            await page.setViewportSize({ width: 1024, height: 900 });
            await expect.soft(columns.first()).toBeVisible();
            await expect.soft(under).toBeHidden();
        });

        await test.step('beside a long owner the name keeps its words whole', async () => {
            await columns.first().evaluate((cell, owner) => { cell.textContent = owner; }, LONG_OWNER);
            expect.soft(await cut(row.locator('th'))).toEqual([]);
        });
    } finally {
        await page.goto((await row.locator('a[href*="/delete"]').first().getAttribute('href'))!);
        stackedOnDelete = await page.locator('.confirm tbody .row-meta').isVisible();
        hiddenOnDelete = await hidden(page);
        await page.getByRole('button', { name: 'Delete server' }).click();
        await expect(page.locator('tbody tr').filter({ hasText: name })).toHaveCount(0);
    }
    // The box that asks before deleting is narrower than the columns need.
    expect.soft(stackedOnDelete, 'the delete page shows the row of a phone').toBe(true);
    expect.soft(hiddenOnDelete, 'and its table fits its frame').toBeLessThanOrEqual(0);
});
