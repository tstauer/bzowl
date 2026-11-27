import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// A captain sees the roster's extra column with the remove links. Its header
// holds text for screen readers only, which once sat outside the roster's
// scroll box and made the whole page scroll sideways on phones.

const openTeam = async (page: Page, name: string): Promise<void> => {
    await page.goto('/teams');
    await page.getByRole('link', { name, exact: true }).first().click();
    await page.waitForURL(/\/teams\/\d+\/show/);
    // The column shows once the page's script knows who is looking.
    await expect(page.locator('th.roster__action')).toBeVisible();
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
// (tests/Twig/Extension/CallsignExtensionTest.php). Seen by a player who may
// not remove members: the captain's Remove column still scrolls, until
// removing moves to the Edit page (README "Team: members are removed under
// Edit only").
const LONG = 'xX_Thunder<wbr>Pyramid<wbr>Teleporter_Xx';

const openTeamAsPlayer = async (page: Page): Promise<void> => {
    await loginAs(page, 'referee1');
    await page.goto('/teams');
    await page.getByRole('link', { name: 'Captain Team', exact: true }).first().click();
    await page.waitForURL(/\/teams\/\d+\/show/);
    // The actions frame has said who is looking, so the Remove column stays hidden.
    await expect(page.locator('[data-team-viewer-id]')).toHaveAttribute('data-team-can-remove', '0');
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
