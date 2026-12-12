import { test, expect, type Page } from '@playwright/test';

// The record pie's JavaScript (assets/controllers/record_pie_controller.js)
// is only an extra: pointing at or tapping a slice or a number links them,
// and the pie draws in once when it scrolls into view. Without JavaScript,
// or with reduced motion, the pie is complete and still.
//
// Captain Team (DemoDataStory) won 3 and lost 1: a won and a lost slice.

const openCaptainTeam = async (page: Page): Promise<void> => {
    await page.goto('/teams');
    await page.getByRole('link', { name: 'Captain Team', exact: true }).first().click();
    await page.waitForURL(/\/teams\/\d+\/show/);
};

const record = (page: Page) => page.locator('section[aria-labelledby="team-stats-title"] .record');
const linked = (page: Page): Promise<string[]> =>
    record(page).locator('.is-linked').evaluateAll((els) => els.map((el) => `${el.tagName.toLowerCase()}:${(el as HTMLElement).dataset.outcome}`));

test('pointing at a slice links it with its number', async ({ page }) => {
    await openCaptainTeam(page);

    // Lost covers the last quarter, 9 to 12 o'clock: aim into the top-left.
    const pie = record(page).locator('svg.record-pie');
    const box = await pie.boundingBox();
    await pie.hover({ position: { x: box!.width * 0.25, y: box!.height * 0.3 } });
    await expect(record(page)).toHaveClass(/is-linking/);
    expect(await linked(page)).toEqual(['circle:lost', 'div:lost']);

    await page.mouse.move(0, 0);
    await expect(record(page)).not.toHaveClass(/is-linking/);
    expect(await linked(page)).toEqual([]);
});

test('pointing at a number links it with its slice', async ({ page }) => {
    await openCaptainTeam(page);

    await record(page).locator('.stats__item[data-outcome="won"]').hover();
    expect(await linked(page)).toEqual(['circle:won', 'div:won']);
});

test.describe('on a phone', () => {
    test.use({ viewport: { width: 375, height: 812 }, hasTouch: true, isMobile: true });

    test('a tap links, a second tap, a tap outside, or Escape clears', async ({ page }) => {
        await openCaptainTeam(page);
        const won = record(page).locator('.stats__item[data-outcome="won"]');
        await won.scrollIntoViewIfNeeded();

        await won.tap();
        expect(await linked(page)).toEqual(['circle:won', 'div:won']);
        await won.tap();
        expect(await linked(page)).toEqual([]);

        await won.tap();
        await page.locator('h1').tap();
        expect(await linked(page)).toEqual([]);

        await won.tap();
        await page.keyboard.press('Escape');
        expect(await linked(page)).toEqual([]);
    });
});

test.describe('draw-in', () => {
    // The Statistics card starts below the fold on a short phone screen.
    test.use({ viewport: { width: 375, height: 500 } });

    test('runs once when the card scrolls into view', async ({ page }) => {
        await openCaptainTeam(page);
        await expect(record(page)).not.toHaveClass(/is-drawing/);

        // Note every time the class comes, also if it is gone again quickly.
        await record(page).evaluate((el) => {
            (window as unknown as { draws: number }).draws = 0;
            new MutationObserver(() => {
                if (el.classList.contains('is-drawing')) {
                    (window as unknown as { draws: number }).draws += 1;
                }
            }).observe(el, { attributes: true, attributeFilter: ['class'] });
        });
        await record(page).scrollIntoViewIfNeeded();
        await expect.poll(() => page.evaluate(() => (window as unknown as { draws: number }).draws)).toBe(1);
        await expect(record(page)).not.toHaveClass(/is-drawing/);

        // Scrolling away and back does not run it again.
        await page.evaluate(() => window.scrollTo(0, 0));
        await record(page).scrollIntoViewIfNeeded();
        await page.waitForTimeout(300);
        expect(await page.evaluate(() => (window as unknown as { draws: number }).draws)).toBe(1);
    });

    test('a pie in view on load stays still, so it never flashes empty', async ({ page }) => {
        await page.setViewportSize({ width: 1280, height: 900 });
        await openCaptainTeam(page);
        await page.waitForTimeout(300);
        await expect(record(page)).not.toHaveClass(/is-drawing/);
    });
});

test.describe('with reduced motion', () => {
    test.use({ viewport: { width: 375, height: 500 }, contextOptions: { reducedMotion: 'reduce' } });

    test('the pie never draws in and its separators stay visible', async ({ page }) => {
        await openCaptainTeam(page);
        await record(page).scrollIntoViewIfNeeded();
        await page.waitForTimeout(300);

        await expect(record(page)).not.toHaveClass(/is-drawing/);
        const separators = await record(page).locator('.record-pie__gap').evaluateAll((els) => els.map((el) => window.getComputedStyle(el).opacity));
        expect(separators).toEqual(['1', '1']);
    });
});

test.describe('without JavaScript', () => {
    // Tall: the development toolbar stays over the foot of the window here.
    test.use({ javaScriptEnabled: false, viewport: { width: 1280, height: 1100 } });

    test('CSS hides no slice', async ({ page }) => {
        // The team list links work without JavaScript too.
        await openCaptainTeam(page);

        const dashes = await record(page).locator('.record-pie__slice').evaluateAll((els) => els.map((el) => window.getComputedStyle(el).strokeDasharray));
        expect(dashes).toEqual(['75px, 100px', '25px, 100px']);
    });
});
