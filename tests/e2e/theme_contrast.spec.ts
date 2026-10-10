import { test, expect, type Locator, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { loginAs } from './helpers/auth';

// Readability contract for the themes: text must keep enough contrast to be
// readable, in every theme, on every key surface. axe-core runs the WCAG
// color-contrast rule so "unlesbar" becomes a red test instead of something
// nobody notices until eleven theme screenshots are reviewed by hand.
//
// Keep the theme list in sync with src/Enum/ThemeEnum.php.
const themes = ['skyblue', 'snow', 'white', 'eggshell', 'cream', 'simple-orange', 'fabulous', 'blossom', 'daylight', 'dark', '42', '6x7'];

// One representative surface per layout family: CMS page, dense table, form,
// messaging, match detail. Gated pages log in as a fixture persona first —
// forms and admin controls are exactly where themes tend to break readability.
const surfaces: Array<{ label: string; path: string; persona?: string; followFirstMatch?: boolean }> = [
    { label: 'home', path: '/' },
    { label: 'users', path: '/users' },
    { label: 'team-create', path: '/teams/create', persona: 'player1' },
    { label: 'messages', path: '/messages', persona: 'player1' },
    // The match detail page is the densest styled surface in the app (summary
    // card, ranked results, rating column). Its id depends on fixture data, so
    // every theme follows the first match link (the linked timestamp) from the
    // match list — the /matches/ prefix keeps team-show links out of the selector.
    { label: 'match-show', path: '/matches', followFirstMatch: true },
    // The match list: date rows with labels, winner tiles, and the rating after
    // each match (rank image, number, change).
    { label: 'match-list', path: '/matches' },
    // Rankings: two tables with second lines, figures, and the season pager on the page band.
    { label: 'seasons', path: '/seasons' },
];

// axe-core is injected as a page script, which the strict CSP would otherwise
// block; the test browser context opts out (the app's own policy is untouched).
test.use({ bypassCSP: true });

// Report the offending elements right in the assertion message.
const expectReadable = (results: Awaited<ReturnType<AxeBuilder['analyze']>>): void => {
    const summary = results.violations
        .flatMap((violation) => violation.nodes.map((node) => `${violation.id}: ${node.target}`))
        .join('; ');
    expect(results.violations, summary).toEqual([]);
};

const useTheme = (page: Page, theme: string): Promise<void> =>
    page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);

for (const theme of themes) {
    test.describe(`theme ${theme}`, () => {
        for (const surface of surfaces) {
            test(`keeps text readable on ${surface.label}${surface.persona ? ` (as ${surface.persona})` : ''}`, async ({ page }) => {
                await useTheme(page, theme);

                if (surface.persona) {
                    await loginAs(page, surface.persona);
                }

                await page.goto(surface.path, { waitUntil: 'networkidle' });

                if (surface.followFirstMatch) {
                    await page.locator('a[href*="/matches/"][href$="/show"]').first().click();
                    await page.waitForURL(/\/matches\/\d+\/show/);
                }

                // The Symfony web debug toolbar ships with every dev page but is
                // upstream tooling, not app UI — its contrast is not ours to fix.
                const results = await new AxeBuilder({ page })
                    .exclude('.sf-toolbar')
                    .exclude('.sf-toolbarreset')
                    .withRules(['color-contrast'])
                    .analyze();

                expectReadable(results);
            });
        }

        // The match list tints the team row under the pointer, and the whole
        // match that holds the keyboard focus. Names, numbers, and the rating
        // change a theme may colour must stay readable on the tint.
        test('keeps the match list readable on the row tint', async ({ page }) => {
            await useTheme(page, theme);
            await page.goto('/matches', { waitUntil: 'networkidle' });

            const list = (): Promise<Awaited<ReturnType<AxeBuilder['analyze']>>> =>
                new AxeBuilder({ page }).include('table.match-table').withRules(['color-contrast']).analyze();
            const tinted = (locator: Locator): Promise<boolean> =>
                locator.evaluate((el) => window.getComputedStyle(el).backgroundColor !== 'rgba(0, 0, 0, 0)');

            // Links change colour over a short transition; measure the end state.
            const settled = (locator: Locator): Promise<unknown> =>
                locator.evaluate((el) => Promise.all(el.getAnimations({ subtree: true }).map((animation) => animation.finished)));

            const match = page.locator('table.match-table tbody').filter({ has: page.locator('.rating-cell--down') }).first();
            const row = match.locator('tr').filter({ has: page.locator('.rating-cell--down') });
            await row.locator('.match-table__score').hover();
            await settled(match);
            expect(await tinted(row)).toBe(true);
            expectReadable(await list());

            await page.mouse.move(0, 0);
            await row.locator('.match-table__team a').focus();
            await settled(match);
            expect(await tinted(match)).toBe(true);
            expectReadable(await list());
        });
    });
}
