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
