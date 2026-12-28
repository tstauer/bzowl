import { test, expect, type Locator, type Page } from '@playwright/test';

// The search of the match list, folded behind one line (design/daylight README
// "Matches: the search"). What it finds is MatchSearchTest's and
// MatchListSearchPageTest's.

const form = (page: Page): Locator => page.getByRole('search');
const title = (page: Page): Locator => page.locator('#matches-found-title');
const unfold = (page: Page): Promise<void> => page.locator('summary', { hasText: 'Search matches' }).click();

// A part of the name of the team in the newest match, so the test fits any data.
const someTeam = async (page: Page): Promise<string> => {
    const name = await page.locator('.match-table__team a').first().innerText();
    return name.slice(0, 5).trim().toLowerCase();
};

for (const [label, width] of [['phone', 320], ['desktop', 1280]] as const) {
    test(`on a ${label}, Enter shows the matches found and puts the reader there`, async ({ page }) => {
        await page.setViewportSize({ width, height: 1000 });
        await page.goto('/matches');
        const team = await someTeam(page);
        await expect(form(page).getByLabel('Team'), 'folded').toBeHidden();
        await unfold(page);

        await form(page).getByLabel('Team').fill(team);
        await form(page).getByLabel('Team').press('Enter');

        await expect(title(page)).toHaveText(`Matches of teams matching “${team}”`);
        await expect(title(page)).toBeFocused();
        await expect(title(page)).toBeInViewport();
        await expect(page.locator('#matches-found')).toContainText('found');
        for (const row of await page.locator('table.match-table tbody').all()) {
            const names = (await row.locator('.match-table__team a').allInnerTexts()).map((name) => name.toLowerCase());
            expect(names.some((name) => name.includes(team)), names.join(', ')).toBe(true);
        }
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);

        await page.getByRole('link', { name: 'Show all matches' }).click();
        await expect(page).toHaveURL(/\/matches$/);
    });
}

test('on a narrow phone every choice of When is shown whole', async ({ page }) => {
    for (const width of [320, 360, 375]) {
        await page.setViewportSize({ width, height: 800 });
        await page.goto('/matches?when=2026-09');
        const room = await page.locator('#match-when').evaluate((select: HTMLSelectElement) => {
            const style = getComputedStyle(select);
            const probe = document.createElement('span');
            Object.assign(probe.style, { position: 'absolute', whiteSpace: 'nowrap', fontFamily: style.fontFamily, fontSize: style.fontSize, fontWeight: style.fontWeight });
            document.body.append(probe);
            const widest = Math.max(...[...select.options].map((option) => { probe.textContent = option.text; return probe.getBoundingClientRect().width; }));
            probe.remove();
            return select.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight) - widest;
        });
        expect(room, `${width} px`).toBeGreaterThanOrEqual(0);
    }
});

// An address can ask for a map that no match names: the page then offers it,
// whatever it is called. A map of the development data would not do: it finds
// matches, and none in a database loaded before the data had maps.
const UNPLAYED = 'zzzz-none';
const LONG = 'W'.repeat(100);
for (const width of [320, 402, 960, 1280]) {
    test(`the search with a map at ${width} px, whatever its name`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 });
        for (const map of [UNPLAYED, LONG]) {
            await page.goto(`/matches?map=${map}&when=fall-2026`);
            await expect(title(page)).toHaveText(`No matches on ${map} in Fall 2026`);
            await expect(form(page).getByLabel('Map')).toHaveValue(map);
            expect(await page.evaluate(() => document.documentElement.scrollWidth), map).toBe(width);

            const box = async (field: Locator) => (await field.boundingBox())!;
            const [team, against, where, when, button] = await Promise.all([
                form(page).getByLabel('Team'), form(page).getByLabel('Against (optional)'), form(page).getByLabel('Map'),
                form(page).getByLabel('When'), form(page).getByRole('button', { name: 'Search' }),
            ].map(box));
            for (const field of [team, against, where, when, button]) {
                expect(field.x).toBeGreaterThanOrEqual(0);
                expect(field.x + field.width).toBeLessThanOrEqual(width);
                expect(field.height).toBe(team.height);
            }
            if (width >= 960) {
                expect([against.y, where.y, when.y, button.y], 'one line').toEqual(Array(4).fill(team.y));
                expect(where.width).toBeLessThan(team.width);
            } else {
                expect(where.width, 'a line of its own').toBe(team.width);
                expect(where.y).toBeGreaterThan(against.y);
                expect(when.y).toBeGreaterThan(where.y);
                // The narrowest phones have no room for both (see below).
                expect(button.y === when.y).toBe(width >= 384);
            }
        }
    });
}

test('on a phone the search leads to the matches of a map', async ({ page }) => {
    await page.setViewportSize({ width: 402, height: 900 });
    await page.goto('/matches?map=hix');

    await form(page).getByLabel('Map').selectOption('');
    await form(page).getByRole('button', { name: 'Search' }).click();

    await expect(page).toHaveURL(/map=&when=$/);
    await expect(title(page)).toHaveCount(0);
});

test('a year leads to its months', async ({ page }) => {
    // The newest year with matches, whatever the data.
    await page.goto('/matches');
    const year = await page.locator('#match-when option').nth(2).getAttribute('value');
    await page.goto(`/matches?when=${year}`);
    await expect(title(page)).toHaveText(`Matches in ${year}`);

    const months = page.getByRole('navigation', { name: `Months of ${year}` });
    await months.getByRole('link').first().click();

    await expect(page).toHaveURL(new RegExp(`/matches\\?when=${year}-01$`));
    await expect(title(page)).toHaveText(new RegExp(`in January ${year}$`));
    await expect(form(page).getByLabel('When')).toHaveValue(`${year}-01`);
});

test.describe('without JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('the search works too', async ({ page }) => {
        await page.goto('/matches');
        const team = await someTeam(page);
        await unfold(page);
        await form(page).getByLabel('Team').fill(team);
        await form(page).getByLabel('Against (optional)').fill('zzzz-none');
        // The form asks for a map only when a match names one.
        const map = await form(page).getByLabel('Map').count() ? '&map=' : '';
        await form(page).getByLabel('Team').press('Enter');

        await expect(page).toHaveURL(new RegExp(`/matches\\?team=${team}&against=zzzz-none${map}&when=$`));
        await expect(title(page)).toHaveText(`No matches of “${team}” against “zzzz-none”`);
    });
});
