import { test, expect, type Locator, type Page } from '@playwright/test';

// A flag is drawn on whatever surface the row has, and many flags carry that
// surface's colour themselves (white stripes on a white table, a dark field on
// a dark one). Without an edge of its own such a flag bleeds into the row and
// reads as a fragment. Every theme must therefore outline the flag, in a
// colour that stands out from its own surfaces: `--flag-border-color`.
//
// Keep the theme list in sync with src/Enum/ThemeEnum.php.
const themes = ['skyblue', 'snow', 'white', 'eggshell', 'cream', 'simple-orange', 'fabulous', 'blossom', 'daylight', 'dark', '42', '6x7'];

// A hairline is decoration, not text, so it does not need a text contrast
// ratio; below this it is no longer told apart from the surface at a glance.
const minimumEdgeContrast = 1.5;

const useTheme = (page: Page, theme: string): Promise<void> =>
    page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);

const firstFlag = async (page: Page): Promise<Locator> => {
    await page.goto('/users');
    const flag = page.locator('img.country-flag').first();
    await expect(flag).toBeVisible();

    return flag;
};

// Contrast ratio (WCAG relative luminance) between the flag's edge and the
// surface behind the flag. Both are painted onto a canvas, layer by layer from
// the page down to the flag, so translucent colours blend as they do on screen.
const edgeContrast = (flag: Locator): Promise<number> =>
    flag.evaluate((el) => {
        const paint = (colors: string[]): number[] => {
            const canvas = document.createElement('canvas');
            canvas.width = 1;
            canvas.height = 1;
            const context = canvas.getContext('2d')!;
            for (const color of ['white', ...colors]) {
                context.fillStyle = color;
                context.fillRect(0, 0, 1, 1);
            }

            return [...context.getImageData(0, 0, 1, 1).data].slice(0, 3);
        };
        const luminance = (rgb: number[]): number => {
            const [r, g, b] = rgb.map((channel) => {
                const value = channel / 255;

                return value <= 0.03928 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
            });

            return 0.2126 * r + 0.7152 * g + 0.0722 * b;
        };

        const surfaces: string[] = [];
        for (let node = el.parentElement; node; node = node.parentElement) {
            surfaces.unshift(window.getComputedStyle(node).backgroundColor);
        }

        const surface = luminance(paint(surfaces));
        const edge = luminance(paint([...surfaces, window.getComputedStyle(el).outlineColor]));

        return (Math.max(surface, edge) + 0.05) / (Math.min(surface, edge) + 0.05);
    });

for (const theme of themes) {
    test(`theme ${theme} outlines country flags against its surface`, async ({ page }) => {
        await useTheme(page, theme);
        const flag = await firstFlag(page);

        const outline = await flag.evaluate((el) => {
            const style = window.getComputedStyle(el);

            return { style: style.outlineStyle, width: parseFloat(style.outlineWidth) };
        });

        expect(outline.style).toBe('solid');
        expect(outline.width).toBeGreaterThanOrEqual(1);
        expect(await edgeContrast(flag)).toBeGreaterThanOrEqual(minimumEdgeContrast);
    });
}

test('a theme sets the flag edge through --flag-border-color', async ({ page }) => {
    const flag = await firstFlag(page);

    await page.evaluate(() => document.documentElement.style.setProperty('--flag-border-color', 'rgb(1, 2, 3)'));

    expect(await flag.evaluate((el) => window.getComputedStyle(el).outlineColor)).toBe('rgb(1, 2, 3)');
});

test('the dark theme draws the flag edge lighter than its dividers', async ({ page }) => {
    await useTheme(page, 'dark');
    const flag = await firstFlag(page);

    // Dividers in the dark theme sit close to the surface on purpose; a flag
    // with a black field needs a clearly lighter line to stay a rectangle.
    expect(await edgeContrast(flag)).toBeGreaterThanOrEqual(2.5);
});

// A flag that does not load keeps its box, so nothing beside it moves; the
// browser shows its own sign there and no script hides it (docs/design/
// daylight.md "Flags"): 28 x 21 beside a callsign, 20 x 15 beside the
// country name in the roster.
const flagBoxes = (page: Page) =>
    page.locator('img.country-flag').evaluateAll((flags) => flags.map((flag) => {
        const r = flag.getBoundingClientRect();
        const next = (flag.nextSibling as Node | null);
        const range = document.createRange();
        if (next) range.selectNode(next);
        const after = next ? range.getBoundingClientRect() : null;

        return `${Math.round(r.width)}x${Math.round(r.height)} at ${Math.round(r.left)},${Math.round(r.top)}${after ? ` next at ${Math.round(after.left)}` : ''}`;
    }));

// Whether each flag's picture arrived, and whether it is still shown at all.
const flagStates = (page: Page) =>
    page.locator('img.country-flag').evaluateAll((flags) => flags.map((flag) => {
        const img = flag as HTMLImageElement;
        const style = window.getComputedStyle(img);

        return { loaded: img.complete && img.naturalWidth > 0, shown: style.visibility === 'visible' && style.opacity === '1' };
    }));

test('a flag that does not load keeps its size and place', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/users');
    const row = page.locator('tbody tr', { has: page.locator('img.country-flag') }).first();
    const player = (await row.locator('td').first().locator('a').getAttribute('href'))!;
    const team = await page.locator('tbody tr', { has: page.locator('img.country-flag') })
        .locator('a[href^="/teams/"]').first().getAttribute('href');
    expect(team).not.toBeNull();

    for (const [path, size] of [['/users', '28x21'], [player, '28x21'], [team!, '20x15']] as const) {
        await page.unrouteAll({ behavior: 'ignoreErrors' });
        const first = (await page.goto(path))!;
        const html = await first.text();
        const headers = {
            'content-type': first.headers()['content-type'],
            'content-security-policy': first.headers()['content-security-policy'],
        };
        await page.evaluate(() => document.fonts.ready);
        const loaded = await flagBoxes(page);
        expect(loaded.length, path).toBeGreaterThan(0);
        for (const box of loaded) expect(box.startsWith(size), `${path}: ${box}`).toBe(true);
        for (const state of await flagStates(page)) expect(state, path).toEqual({ loaded: true, shown: true });

        // Specs running in parallel change these pages between the two loads
        // (a player comes online, a team or a last login changes), so the
        // second load gets the first one's HTML and only the flags differ.
        // Everything else passes through the route as well: Chrome blocks a
        // fulfilled page from loading its styles straight from a local server.
        await page.route('**/*', async (route) => {
            if (new URL(route.request().url()).pathname === path) {
                return route.fulfill({ status: first.status(), headers, body: html });
            }

            return route.fulfill({ response: await route.fetch() });
        });
        await page.route('**/flags/**', (route) => route.abort());
        await page.goto(path);
        await page.evaluate(() => document.fonts.ready);
        expect(await flagBoxes(page), path).toEqual(loaded);
        for (const state of await flagStates(page)) expect(state, path).toEqual({ loaded: false, shown: true });
    }
    await page.unrouteAll({ behavior: 'ignoreErrors' });
});
