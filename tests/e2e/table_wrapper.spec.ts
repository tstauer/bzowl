import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// A table wrapper (components/_tables.scss) scrolls sideways when its table
// is wider than the box, and never up and down: its height is the table's.
// Firefox counts a pixel below a baseline-aligned last row, or half a pixel
// from rounding on a 2x screen, as overflow. With visible scrollbars (macOS
// with a mouse, or "always show scroll bars") a wrapper that may scroll
// vertically shows a vertical scrollbar; that narrows the box and forces a
// horizontal one too.
//
// Headless Firefox in the test container draws no scrollbar that takes
// space, so the tests check the rule itself: the computed overflow of each
// wrapper, on wide screens and on phones.

type Wrapper = { name: string; x: string; y: string; wide: boolean };

const wrappers = (page: Page): Promise<Wrapper[]> =>
    page.locator('.table-wrapper').evaluateAll((els) => els.map((el) => {
        const style = window.getComputedStyle(el);
        return { name: el.className, x: style.overflowX, y: style.overflowY, wide: el.scrollWidth > el.clientWidth };
    }));

const expectNoVerticalScroll = (found: Wrapper[]): void => {
    for (const wrapper of found) {
        expect(wrapper.y, `${wrapper.name}: overflow-y`).not.toMatch(/^(auto|scroll)$/);
    }
};

const openActiveTeam1 = async (page: Page): Promise<void> => {
    await page.goto('/teams');
    await page.getByRole('link', { name: 'Active Team1', exact: true }).first().click();
    await page.waitForURL(/\/teams\/\d+\/show/);
    // The ledger under the rating line sits in a closed <details>; open it so
    // its width can be measured.
    await page.locator('details.team-rating__details').evaluate((details) => { (details as HTMLDetailsElement).open = true; });
};

// The player list and the team list, on wide screens and on phones.
const onlyWrapper = (page: Page, what: string): Promise<Wrapper> =>
    wrappers(page).then((found) => {
        expect(found.length, `${what} is one wrapped table`).toBe(1);
        return found[0];
    });

test('no table wrapper on the home page can scroll up and down', async ({ page }) => {
    await loginAs(page, 'viewer1');
    await page.locator('turbo-frame#home-your-team').scrollIntoViewIfNeeded();
    await page.locator('.your-team__matches').waitFor();

    const found = await wrappers(page);
    expect(found.map((w) => w.name)).toContain('table-wrapper your-team__matches');
    expectNoVerticalScroll(found);
});

test('no table wrapper on the team page can scroll up and down', async ({ page }) => {
    await openActiveTeam1(page);

    const found = await wrappers(page);
    expect(found.length).toBeGreaterThan(2);
    expectNoVerticalScroll(found);
});

test('the player list, a table with its frame, scrolls sideways only', async ({ page }) => {
    await page.goto('/users');

    const wrapper = await onlyWrapper(page, 'the player list');
    expect(wrapper.x, `${wrapper.name}: overflow-x`).toBe('auto');
    expectNoVerticalScroll([wrapper]);
});

test.describe('on a phone', () => {
    test.use({ viewport: { width: 375, height: 812 } });

    test('a table wider than its box still scrolls sideways', async ({ page }) => {
        await openActiveTeam1(page);
        // Every table of the team page fits a phone, so one is made wider here.
        // Through the CSSOM: the CSP refuses an added style element.
        await page.evaluate(() => document.styleSheets[0].insertRule('.team-opponents { min-width: 40rem !important; }'));

        const wide = (await wrappers(page)).filter((w) => w.wide);
        expect(wide.length, 'the widened table is wider than a phone').toBeGreaterThan(0);
        for (const wrapper of wide) {
            expect(wrapper.x, `${wrapper.name}: overflow-x`).toBe('auto');
        }
    });

    test('the player list scrolls sideways only, its wide columns under the name', async ({ page }) => {
        await page.goto('/users');

        // A table like the team list: what does not fit moves under the name,
        // so it scrolls sideways only, never up and down.
        const wrapper = await onlyWrapper(page, 'the player list');
        expect(wrapper.x, `${wrapper.name}: overflow-x`).toBe('auto');
        expectNoVerticalScroll([wrapper]);
    });
});

test.describe('the team list on a phone', () => {
    test.use({ viewport: { width: 375, height: 812 } });

    test('stays a ranking table that scrolls sideways only, never up and down', async ({ page }) => {
        await page.goto('/teams');
        const wrapper = await onlyWrapper(page, 'the team list');
        expect(wrapper.x, `${wrapper.name}: overflow-x`).toBe('auto');
        expectNoVerticalScroll([wrapper]);
    });
});

for (const theme of ['daylight', 'skyblue']) {
    test(`the heading of a number column stands over its numbers: ${theme}`, async ({ page }) => {
        await page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx' }]);
        await page.goto('/matches');
        const match = await page.locator('main tbody a[href*="/matches/"]').first().getAttribute('href');
        await page.goto(match!);
        const player = await page.locator('main a[href*="/users/"]').first().getAttribute('href');
        for (const path of ['/teams', '/users', match!, player!, null]) {
            if (path) await page.goto(path); else await openActiveTeam1(page);
            const columns = await page.locator('main table').evaluateAll((tables) => tables.flatMap((table) => {
                const heads = [...table.querySelectorAll('thead tr:last-child > th')];
                const row = [...table.querySelectorAll('tbody tr')].find((tr) => tr.children.length === heads.length);
                return heads.flatMap((head, i) => {
                    if (!row || !(head as HTMLElement).checkVisibility()) return [];
                    const side = getComputedStyle(row.children[i]).textAlign;
                    return side === 'end' ? [`${head.textContent!.trim()}: ${getComputedStyle(head).textAlign}`] : [];
                });
            }));
            expect(columns.filter((column) => !column.endsWith(': end')), path ?? 'Active Team1').toEqual([]);
            if (!path) expect(columns).toContain('Rating after: end');
        }
    });
}
