import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The rating line is an SVG whose labels are 14 units; it is drawn in several
// sizes and its box shows the largest that fits, never enlarged, so the
// labels stay readable at every width (docs/design/daylight.md, "Rating line").
// viewer1's "Active Team1" has a line on the home page and the team page.

const WIDTHS = [320, 375, 414, 600, 768, 1024, 1280];

const openHome = async (page: Page): Promise<void> => {
    await page.goto('/');
    // "Your team" is a lazy frame: it loads once it scrolls into view.
    await page.locator('turbo-frame#home-your-team').scrollIntoViewIfNeeded();
    await expect(page.locator('.your-team figure.rline')).toBeVisible();
};

const openTeam = async (page: Page): Promise<void> => {
    await page.goto('/teams');
    await page.getByRole('link', { name: 'Active Team1', exact: true }).first().click();
    await page.waitForURL(/\/teams\/\d+\/show/);
    await expect(page.locator('figure.rline')).toBeVisible();
};

// Rendered size of each label: its font size times the SVG's scale on screen.
const labelSizes = (page: Page): Promise<number[]> =>
    page.locator('figure.rline').evaluate((figure) => {
        const svg = [...figure.querySelectorAll<SVGSVGElement>('svg.rline__svg')].find((s) => s.getBoundingClientRect().width > 0);
        if (!svg) {
            return [];
        }
        return [...svg.querySelectorAll<SVGTextElement>('.rline__label')].map((text) => {
            const matrix = text.getScreenCTM();
            return parseFloat(getComputedStyle(text).fontSize) * (matrix ? matrix.a : 0);
        });
    });

// Browser zoom gives fractional boxes; just under a switch point the
// sub-pixel rounding must not show two sizes at once.
test.describe('box widths at the switch points', () => {
    test.use({ viewport: { width: 1280, height: 900 } });

    test('show exactly one line', async ({ page }) => {
        await loginAs(page, 'viewer1');
        await openTeam(page);
        const figure = page.locator('figure.rline');
        for (const width of [239.984375, 240, 299.984375, 300, 300.015625, 439.984375, 440, 599.984375, 600, 640]) {
            await figure.evaluate((el, w) => el.style.setProperty('width', `${w}px`), width);
            await expect(page.locator('figure.rline svg.rline__svg:visible'), `box ${width} px`).toHaveCount(1);
        }
    });
});

for (const [name, open] of [['home page', openHome], ['team page', openTeam]] as const) {
    for (const width of WIDTHS) {
        test.describe(`${name} at ${width} px`, () => {
            test.use({ viewport: { width, height: 900 } });

            test('shows one line with labels between 12 and 16 px', async ({ page }) => {
                await loginAs(page, 'viewer1');
                await open(page);

                const visible = page.locator('figure.rline svg.rline__svg:visible');
                await expect(visible).toHaveCount(1);
                const sizes = await labelSizes(page);
                expect(sizes.length).toBeGreaterThan(0);
                for (const size of sizes) {
                    expect(size, `label size at ${width} px`).toBeGreaterThanOrEqual(12);
                    expect(size, `label size at ${width} px`).toBeLessThanOrEqual(16);
                }
                expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
            });

            // "1200 / start" stands left of the line (README "Rating line: start
            // on the left"): every label stays inside its graphic, and the lowest
            // number never covers "start".
            test('keeps every label inside the line and clear of "start"', async ({ page }) => {
                await loginAs(page, 'viewer1');
                await open(page);

                const boxes = await page.locator('figure.rline').evaluate((figure) => {
                    const svg = [...figure.querySelectorAll<SVGSVGElement>('svg.rline__svg')].find((s) => s.getBoundingClientRect().width > 0)!;
                    const frame = svg.getBoundingClientRect();
                    const box = (el: Element | null) => (el ? el.getBoundingClientRect() : null);
                    return {
                        frame: { left: frame.left, right: frame.right, top: frame.top, bottom: frame.bottom },
                        labels: [...svg.querySelectorAll('.rline__label')].map((t) => {
                            const r = t.getBoundingClientRect();
                            return { text: t.textContent, left: r.left, right: r.right, top: r.top, bottom: r.bottom };
                        }),
                        start: [...svg.querySelectorAll('.rline__label--start')].map((t) => t.getBoundingClientRect().right),
                        low: box(svg.querySelector('.rline__label--down'))?.left ?? null,
                    };
                });
                for (const label of boxes.labels) {
                    expect(label.left, `${label.text} left`).toBeGreaterThanOrEqual(boxes.frame.left - 0.5);
                    expect(label.right, `${label.text} right`).toBeLessThanOrEqual(boxes.frame.right + 0.5);
                    expect(label.top, `${label.text} top`).toBeGreaterThanOrEqual(boxes.frame.top - 0.5);
                    expect(label.bottom, `${label.text} bottom`).toBeLessThanOrEqual(boxes.frame.bottom + 0.5);
                }
                if (boxes.low !== null) {
                    expect(boxes.low, 'the lowest number starts right of "start"').toBeGreaterThanOrEqual(Math.max(...boxes.start));
                }
            });
        });
    }
}

// A tooltip per rated match (README "Rating line: a tooltip per match"): the
// mouse shows the nearest step, a tap shows it, Escape or a touch outside
// closes it, and it stays inside its figure on a phone.
const visibleSvg = (page: Page) => page.locator('figure.rline svg.rline__svg:visible');
const tip = (page: Page) => page.locator('figure.rline .rline-tip');

test.describe('the tooltip per match', () => {
    test('follows the mouse and closes on Escape', async ({ page }) => {
        await page.setViewportSize({ width: 1280, height: 900 });
        await loginAs(page, 'viewer1');
        await openTeam(page);
        const svg = visibleSvg(page);
        await svg.scrollIntoViewIfNeeded();
        const box = (await svg.boundingBox())!;

        await page.mouse.move(box.x + box.width * 0.6, box.y + box.height / 2);
        await expect(tip(page)).toBeVisible();
        await expect(tip(page)).toHaveText(/^#\d+ · .+ · [+−±]\d+, now \d+$/);
        await expect(svg.locator('.rline__focus')).toHaveCount(1);

        await page.keyboard.press('Escape');
        await expect(tip(page)).toBeHidden();
        await expect(svg.locator('.rline__focus')).toHaveCount(0);
    });

    test.describe('on a phone', () => {
        test.use({ viewport: { width: 320, height: 800 }, hasTouch: true });

        test('opens on a tap, stays inside its figure, and closes on a touch outside', async ({ page }) => {
            await loginAs(page, 'viewer1');
            await openTeam(page);
            const svg = visibleSvg(page);
            await svg.scrollIntoViewIfNeeded();
            const box = (await svg.boundingBox())!;

            for (const at of [0.2, 0.75]) {
                await page.touchscreen.tap(box.x + box.width * at, box.y + box.height / 2);
                await expect(tip(page)).toBeVisible();
                const figure = (await page.locator('figure.rline').boundingBox())!;
                const shown = (await tip(page).boundingBox())!;
                expect(shown.x).toBeGreaterThanOrEqual(figure.x - 0.5);
                expect(shown.x + shown.width).toBeLessThanOrEqual(figure.x + figure.width + 0.5);
            }

            await page.touchscreen.tap(5, 5);
            await expect(tip(page)).toBeHidden();
        });
    });
});
