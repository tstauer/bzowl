import { test, expect, type Locator, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// A table wider than its box (assets/controllers/scroll_region_controller.js)
// is a tab stop named by its caption while it is wide: the arrow keys scroll
// it, also where its rows have no links. A table that fits is no tab stop.
// Runs in WebKit too: Safari does not focus scroll boxes on its own.
//
// Active Team1 (fixture viewer1's team): on a 375 px phone its tables all
// fit. Names and callsigns break in their cells, and in the match list the
// rating stands under the match. So a test makes its table wide itself.

const OPPONENTS = /^Record of Active Team1 against each opponent/;
const MATCHES = /^Newest entry first/;

// The longest callsign the league allows: 31 characters with no place to
// wrap at (as in match_show.spec.ts). The fixture callsigns are random.
const LONGEST_CALLSIGN = 'LongestCallsignWithThirtyOneChr';

const openActiveTeam1 = async (page: Page): Promise<void> => {
    await page.goto('/teams');
    await page.getByRole('link', { name: 'Active Team1', exact: true }).first().click();
    await page.waitForURL(/\/teams\/\d+\/show/);
};

// The record against each opponent, wider than its box.
// Through the CSSOM: the CSP refuses an added style element.
const openWithWideOpponents = async (page: Page): Promise<void> => {
    await openActiveTeam1(page);
    await page.evaluate(() => document.styleSheets[0].insertRule('.team-opponents { min-width: 40rem !important; }'));
    await expect(page.getByRole('region', { name: OPPONENTS })).toBeVisible();
};

// Focus the element that comes right before the region in the tab order, so
// the next Tab has to land on the region.
const focusJustBefore = async (region: Locator): Promise<void> => {
    const focused = await region.evaluate((target) => {
        const candidates = [...document.querySelectorAll<HTMLElement>('a[href], button, summary, [tabindex="0"]')];
        // Walk back to one that really takes the focus: links inside a
        // closed <details> are in the document but cannot be focused.
        for (let i = candidates.indexOf(target as HTMLElement) - 1; i >= 0; i--) {
            candidates[i].focus();
            if (document.activeElement === candidates[i]) {
                return true;
            }
        }
        return false;
    });
    expect(focused, 'something before the table takes the focus').toBe(true);
};

const wrapperAttributes = (page: Page) =>
    page.locator('.table-wrapper').evaluateAll((els) => els
        .filter((el) => el.hasAttribute('tabindex') || el.hasAttribute('role'))
        .map((el) => el.className));

test.describe('on a phone', () => {
    test.use({ viewport: { width: 375, height: 812 } });

    test('pressing Tab reaches the wide opponents table, named by its caption', async ({ page }) => {
        await openWithWideOpponents(page);
        const region = page.getByRole('region', { name: OPPONENTS });

        await focusJustBefore(region);
        await page.keyboard.press('Tab');

        await expect(region).toBeFocused();
    });

    test('the right arrow key scrolls the focused table', async ({ page }) => {
        await openWithWideOpponents(page);
        const region = page.getByRole('region', { name: OPPONENTS });
        await focusJustBefore(region);
        await page.keyboard.press('Tab');

        await page.keyboard.press('ArrowRight');
        await page.keyboard.press('ArrowRight');

        await expect.poll(() => region.evaluate((el) => el.scrollLeft)).toBeGreaterThan(0);
    });

    test('sorting the match list keeps it a region', async ({ page }) => {
        await openActiveTeam1(page);
        // The list fits a phone; made wide here, to see the new list become a region too.
        // Through the CSSOM: the CSP refuses an added style element.
        await page.evaluate(() => document.styleSheets[0].insertRule('.team-matches__table { min-width: 60rem !important; }'));
        await expect(page.getByRole('region', { name: MATCHES })).toBeVisible();

        // "No.": the other way round. The caption names the order shown.
        await page.locator('turbo-frame#team-matches a.sort-link').first().click();
        // The address and the caption change before the list arrives.
        await expect(page.locator('turbo-frame#team-matches table')).toHaveAttribute('data-order', 'no-asc');

        await expect(page.getByRole('region', { name: /^Oldest entry first/ })).toBeVisible();
    });

    test('a mouse click on the table shows no focus ring', async ({ page }) => {
        await openWithWideOpponents(page);
        const region = page.getByRole('region', { name: OPPONENTS });
        await region.scrollIntoViewIfNeeded();

        // A number cell, not a link.
        await region.locator('tbody td').first().click();

        expect(await region.evaluate((el) => window.getComputedStyle(el).outlineStyle)).toBe('none');
    });

    test('a focused table that comes to fit keeps the focus until it is left', async ({ page }) => {
        await openWithWideOpponents(page);
        const region = page.getByRole('region', { name: OPPONENTS });
        await focusJustBefore(region);
        await page.keyboard.press('Tab');
        await expect(region).toBeFocused();

        // Wide enough that the opponents table fits.
        await page.setViewportSize({ width: 1280, height: 812 });
        await page.waitForTimeout(200);
        await expect(region).toBeFocused();

        await page.keyboard.press('Tab');
        const wrapper = page.locator('section[aria-labelledby="team-opponents-title"] .table-wrapper');
        await expect(wrapper).not.toHaveAttribute('tabindex');
        await expect(wrapper).not.toHaveAttribute('role');
    });
});

// The edge shadows: strips at the start and end of a wide table that show
// there is more to scroll on that side (components/_tables.scss).
const edges = (wrapper: Locator) => wrapper.evaluate((el) => ({
    start: window.getComputedStyle(el, '::before').opacity,
    end: window.getComputedStyle(el, '::after').opacity,
}));

test.describe('edge shadows on a phone', () => {
    test.use({ viewport: { width: 375, height: 812 } });

    test('show only on the side where more of the table is hidden', async ({ page }) => {
        await openWithWideOpponents(page);
        const region = page.getByRole('region', { name: OPPONENTS });
        await region.scrollIntoViewIfNeeded();
        await expect.poll(() => edges(region)).toEqual({ start: '0', end: '1' });

        await region.evaluate((el) => { el.scrollLeft = el.scrollWidth; });
        await expect.poll(() => edges(region)).toEqual({ start: '1', end: '0' });

        await region.evaluate((el) => { el.scrollLeft = (el.scrollWidth - el.clientWidth) / 2; });
        await expect.poll(() => edges(region)).toEqual({ start: '1', end: '1' });
    });

    test('a table that fits has none', async ({ page }) => {
        await openActiveTeam1(page);
        const roster = page.locator('section[aria-labelledby="team-roster-title"] .table-wrapper');
        await roster.locator('tbody th a').evaluateAll((links, name) => links.forEach((link) => { link.textContent = name; }), LONGEST_CALLSIGN);

        const overflow = await roster.evaluate((el) => el.scrollWidth - el.clientWidth);
        expect(overflow, 'the roster fits, even with the longest callsign in every row').toBeLessThanOrEqual(1);
        await expect.poll(() => edges(roster)).toEqual({ start: '0', end: '0' });
    });
});

test.describe('edge shadows with reduced motion', () => {
    test.use({ viewport: { width: 375, height: 812 }, contextOptions: { reducedMotion: 'reduce' } });

    test('appear without a transition', async ({ page }) => {
        await openWithWideOpponents(page);
        const region = page.getByRole('region', { name: OPPONENTS });

        const duration = await region.evaluate((el) => window.getComputedStyle(el, '::after').transitionDuration);
        expect(duration).toBe('0s');
    });
});

test('on a wide screen no table on the team page is a tab stop', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await openActiveTeam1(page);
    await page.waitForTimeout(200);

    expect(await wrapperAttributes(page)).toEqual([]);
});

test('on a wide screen "Last 3 matches played" is no tab stop', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await loginAs(page, 'viewer1');
    await page.locator('turbo-frame#home-your-team').scrollIntoViewIfNeeded();
    await page.locator('.your-team__matches').waitFor();
    await page.waitForTimeout(200);

    expect(await wrapperAttributes(page)).toEqual([]);
});
