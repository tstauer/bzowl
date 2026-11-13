import { test, expect, type Page } from '@playwright/test';

// The rank image is its file's SVG written into the page (design/daylight/
// README.md "Rank image written into the page"): nothing is loaded, so a
// blocked file changes nothing; the theme fills the path, and forced colours
// draw it in CanvasText.

const useTheme = (page: Page, theme: string): Promise<void> =>
    page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);

// Each rank image on the team list: its box and the fill of its path, next to
// the colour the theme asks for (--color-rank, else the text colour).
const ranks = (page: Page) =>
    page.locator('.rank').evaluateAll((spans) => spans.map((span) => {
        const r = span.getBoundingClientRect();
        const path = span.querySelector('svg path');
        const probe = document.createElement('span');
        probe.style.color = 'var(--color-rank, currentColor)';
        span.append(probe);
        const wanted = getComputedStyle(probe).color;
        probe.remove();

        return {
            box: `${Math.round(r.width)}x${Math.round(r.height)} at ${Math.round(r.left)},${Math.round(r.top)}`,
            fill: path ? getComputedStyle(path).fill : null,
            wanted,
        };
    }));

for (const theme of ['daylight', 'dark']) {
    test(`${theme}: the theme fills every rank image, and a blocked file changes nothing`, async ({ page }) => {
        await useTheme(page, theme);
        await page.goto('/teams');
        const loaded = await ranks(page);
        expect(loaded.length).toBeGreaterThan(0);
        for (const rank of loaded) expect(rank.fill).toBe(rank.wanted);

        await page.route('**/images/ranks/**', (route) => route.abort());
        await page.goto('/teams');
        expect(await ranks(page)).toEqual(loaded);
    });
}

test('forced colours draw the rank images in CanvasText', async ({ browser }) => {
    const context = await browser.newContext({ forcedColors: 'active' });
    const page = await context.newPage();
    await page.goto('/teams');
    const fills = await page.locator('.rank svg path').evaluateAll((paths) => {
        const probe = document.createElement('span');
        probe.style.color = 'CanvasText';
        document.body.append(probe);
        const canvasText = getComputedStyle(probe).color;
        probe.remove();

        return paths.map((path) => getComputedStyle(path).fill === canvasText);
    });
    expect(fills.length).toBeGreaterThan(0);
    expect(fills.every(Boolean)).toBe(true);
    await context.close();
});
