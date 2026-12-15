import { test, expect, type Page } from '@playwright/test';

// The page links of every list (design/daylight README "Page links: numbers
// on phones, the line in words"), on the match list: phones show the first,
// the current and the last page with arrows; wider screens the neighbours and
// the words. What each list pages is helpers/pagination.ts's.

const pager = (page: Page) => page.getByRole('navigation', { name: 'Match pages' });

// The links a reader can reach, by their accessible names, in order.
const reachable = async (page: Page): Promise<string[]> => {
    const links = pager(page).getByRole('link');
    const names: string[] = [];
    for (const link of await links.all()) {
        if (await link.isVisible()) {
            names.push((await link.getAttribute('aria-label')) ?? (await link.innerText()).trim());
        }
    }
    return names;
};

for (const width of [320, 375]) {
    test(`at ${width} px the first, the current and the last page, with arrows`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/matches?page=5');
        const last = await pager(page).locator('.pagination__item--wide a').last().innerText();

        expect(await reachable(page)).toEqual(['Previous', 'Page 1', 'Page 5', `Page ${last}`, 'Next']);
        await expect(pager(page).getByRole('link', { name: 'Previous' })).toBeVisible();
        const boxes = await pager(page).locator('a.pagination__link:visible').evaluateAll((links) => links.map((a) => a.getBoundingClientRect()).map((b) => [b.width, b.height, Math.round(b.top)]));
        for (const [w, h] of boxes) {
            expect(Math.min(w, h), 'a finger finds it').toBeGreaterThanOrEqual(44);
        }
        expect(new Set(boxes.map(([, , top]) => top)).size, 'one line').toBe(1);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);
        await expect(pager(page).locator('.pagination__status')).toHaveText(/^Matches 201 to 250 of \d+$/);

        await pager(page).getByRole('link', { name: `Page ${last}` }).click();
        await expect(page).toHaveURL(new RegExp(`page=${last}$`));
        expect(await reachable(page)).toEqual(['Previous', 'Page 1', `Page ${last}`]);
    });
}

test('a wide screen shows the neighbours and the words', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/matches?page=5');
    const last = await pager(page).locator('.pagination__item--wide a').last().innerText();

    expect(await reachable(page)).toEqual(['Previous', 'Page 1', 'Page 4', 'Page 5', 'Page 6', `Page ${last}`, 'Next']);
    await expect(pager(page).locator('.pagination__word').first()).toBeVisible();
});
