import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The team page fits a phone for its captain too: the roster shows members
// only (removing lives on the Edit page), with the viewer's "You" label.

const openTeam = async (page: Page, name: string): Promise<void> => {
    await page.goto('/teams');
    await page.getByRole('link', { name, exact: true }).first().click();
    await page.waitForURL(/\/teams\/\d+\/show/);
    // The actions frame has said who is looking.
    await expect(page.locator('[data-team-viewer-id]')).toBeAttached();
};

const fitsViewport = (page: Page): Promise<boolean> =>
    page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

for (const width of [320, 375]) {
    test.describe(`on a ${width} px phone`, () => {
        test.use({ viewport: { width, height: 812 } });

        test('the page fits for the captain', async ({ page }) => {
            await loginAs(page, 'captain1');
            await openTeam(page, 'Captain Team');

            expect(await fitsViewport(page)).toBe(true);
        });
    });
}

// The roster fits its frame on phones, every rating in view, also with a
// callsign of 30 characters, which breaks at its own seams first
// (design/daylight/README.md "Roster: 17 members and a long callsign"). The
// long callsign is written into a row as the callsign filter writes it
// (tests/Twig/Extension/CallsignExtensionTest.php).
const LONG = 'xX_Thunder<wbr>Pyramid<wbr>Teleporter_Xx';

const openTeamAsPlayer = async (page: Page): Promise<void> => {
    await loginAs(page, 'referee1');
    await page.goto('/teams');
    await page.getByRole('link', { name: 'Captain Team', exact: true }).first().click();
    await page.waitForURL(/\/teams\/\d+\/show/);
    // The actions frame has said who is looking.
    await expect(page.locator('[data-team-viewer-id]')).toBeAttached();
};

const rosterFit = (page: Page) => page.evaluate(() => {
    const table = document.querySelector('table.roster') as HTMLElement;
    const frame = table.parentElement as HTMLElement;
    const edge = frame.getBoundingClientRect().right;
    const cut = [...table.querySelectorAll('tbody .roster__rating')]
        .filter((cell) => cell.getBoundingClientRect().right > edge + 0.5).length;
    return { scrolls: frame.scrollWidth - frame.clientWidth, cut };
});

for (const width of [320, 375]) {
    test.describe(`the roster on a ${width} px phone`, () => {
        test.use({ viewport: { width, height: 812 } });

        test('fits its frame with every rating in view, a long callsign too', async ({ page }) => {
            await openTeamAsPlayer(page);

            expect(await rosterFit(page)).toEqual({ scrolls: 0, cut: 0 });

            await page.locator('table.roster tbody tr:last-child .player-cell__name')
                .evaluate((link, html) => { link.innerHTML = html; }, LONG);
            expect(await rosterFit(page)).toEqual({ scrolls: 0, cut: 0 });
        });
    });
}

test.describe('a long callsign on a 375 px phone', () => {
    test.use({ viewport: { width: 375, height: 812 } });

    test('breaks only at its seams', async ({ page }) => {
        await openTeamAsPlayer(page);
        const link = page.locator('table.roster tbody tr:last-child .player-cell__name');
        await link.evaluate((node, html) => { node.innerHTML = html; }, LONG);

        // Each piece between two seams stays on one line.
        const split = await link.evaluate((node) => [...node.childNodes]
            .filter((piece) => piece.nodeType === Node.TEXT_NODE)
            .filter((piece) => {
                const range = document.createRange();
                range.selectNodeContents(piece);
                return new Set([...range.getClientRects()].filter((r) => r.width > 0).map((r) => Math.round(r.top))).size > 1;
            })
            .map((piece) => piece.textContent));
        expect(split).toEqual([]);
        expect(await link.textContent()).toBe('xX_ThunderPyramidTeleporter_Xx');
    });
});

// The viewer's own row: "You" after the callsign and its tags, and the
// tangerine bar at the row's start, as on the player list (design/daylight
// README "Team page: the roster"). On a phone "You" may take the line under the
// name and "Captain", above country and last visit.
for (const width of [375, 1280]) {
    test(`at ${width} px the own row says "You" beside the name and wears the bar`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 });
        await loginAs(page, 'captain1');
        await openTeam(page, 'Captain Team');

        const own = page.locator('table.roster tbody tr.is-you');
        await expect(own).toHaveCount(1);
        await expect(own.locator('.player-cell__name')).toHaveText('captain1');
        const label = own.locator('.your-team-label');
        await expect(label).toHaveText('You');
        const top = (selector: string) => own.locator(selector).first().evaluate((el) => Math.round(el.getBoundingClientRect().top + el.getBoundingClientRect().height / 2));
        if (width === 375) {
            expect(await top('.your-team-label'), 'above country and last visit').toBeLessThan(await top('.row-meta'));
        } else {
            expect(Math.abs((await top('.your-team-label')) - (await top('.player-cell__name'))), 'on the line of the name').toBeLessThanOrEqual(4);
        }
        const bar = await own.locator(':scope > :first-child').evaluate((cell) => getComputedStyle(cell).boxShadow + ' ' + getComputedStyle(cell).borderInlineStartWidth);
        expect(bar).not.toBe('none 0px');
    });
}
