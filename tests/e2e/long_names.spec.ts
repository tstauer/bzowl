import { test, expect, type Locator, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// A name never makes its box wider or the page scroll sideways
// (docs/design/daylight.md, "Wide tables"). A team name may be one word of 50
// letters, a callsign one of 31. Each test writes such a name into the page
// itself, so it holds on any fixture load.
const TEAM = 'Ateamnameofonesinglewordwithfiftylettersinarow1234';
const CALLSIGN = 'averylongcallsignwithoutbreaks1';

const sideways = (page: Page): Promise<number> =>
    page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

// How far the text of an element reaches past the right edge of the box around it.
const past = (text: Locator, box: string): Promise<number> =>
    text.evaluate((el, selector) => {
        const range = document.createRange();
        range.selectNodeContents(el);
        return Math.round(range.getBoundingClientRect().right - el.closest(selector)!.getBoundingClientRect().right);
    }, box);

// How far the table of an element scrolls sideways inside its frame.
const scroll = (inTable: Locator): Promise<number> =>
    inTable.evaluate((el) => {
        const frame = el.closest('.table-wrapper')!;
        return frame.scrollWidth - frame.clientWidth;
    });

// The words of names that stand on two lines; a part up to its hyphen counts as one.
const cutWords = (names: Locator): Promise<string[]> =>
    names.evaluateAll((links) => links.flatMap((link) => {
        const text = link.firstChild as Text;
        const tall = (from: number, to: number): number => {
            const range = document.createRange();
            range.setStart(text, from);
            range.setEnd(text, to);
            return range.getBoundingClientRect().height;
        };
        return [...text.data.matchAll(/[^\s-]+-?/g)]
            .filter((part) => tall(part.index, part.index + part[0].length) > 1.5 * tall(part.index, part.index + 1))
            .map((part) => part[0]);
    }));

const write = (target: Locator, from: string | null, to: string): Promise<void> =>
    target.evaluate((el, [old, name]) => {
        el.textContent = old === null ? name : el.textContent!.replace(old, name);
    }, [from, to] as const);

const openMatch = async (page: Page, teams: [string, string]): Promise<void> => {
    await page.goto('/matches');
    await page.locator('table.match-table tbody').filter({ hasText: teams[0] }).filter({ hasText: teams[1] })
        .locator('a[href^="/matches/"][href$="/show"]').click();
    await page.waitForURL(/\/matches\/\d+\/show$/);
    await expect(page.locator('h1')).toContainText(teams[0]);
};

const openTeam = async (page: Page, name: string): Promise<void> => {
    await page.goto('/teams');
    await page.getByRole('link', { name, exact: true }).first().click();
    await page.waitForURL(/\/teams\/\d+\/show/);
};

test('the heading over the other matches of two teams holds a long team name at 320 px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto('/matches');
    const matches = await page.locator('table.match-table a[href^="/matches/"][href$="/show"]')
        .evaluateAll((all) => [...new Set(all.map((a) => a.getAttribute('href')!))].slice(0, 10));
    const name = page.locator('#more-results-title .nobr').last();
    for (const match of matches) {
        await page.goto(match);
        if (await name.count() > 0) {
            break;
        }
    }
    await expect(name, 'a match of two teams that met before').toBeVisible();
    expect(await sideways(page)).toBeLessThanOrEqual(1);

    await write(name, null, TEAM);

    expect(await sideways(page)).toBeLessThanOrEqual(1);
});

test('the note about a late entry holds a long team name at 320 px, and its links stay underlined', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    // The late match is old, so the list of matches has it far down; the
    // home page shows it under "Latest results".
    await page.goto('/');
    await page.locator('table.match-table tbody').filter({ hasText: 'Late Team' })
        .locator('a[href^="/matches/"][href$="/show"]').click();
    await page.waitForURL(/\/matches\/\d+\/show$/);
    const name = page.locator('.match-late a .nobr').first();
    await expect(name).toBeVisible();

    await write(name, null, TEAM);

    expect(await sideways(page)).toBeLessThanOrEqual(1);
    await expect(name).toHaveCSS('text-decoration-line', 'underline');
});

test('a card under "Online now" holds a long team name at 320 px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await loginAs(page, 'player1');
    await page.goto('/users');
    const team = page.locator('.online-player__team').first();
    await team.waitFor();

    await write(team, null, TEAM);

    expect(await sideways(page)).toBeLessThanOrEqual(1);
});

for (const width of [320, 1024]) {
    test(`a team's players stand in their box under a long team name at ${width} px`, async ({ page }) => {
        await page.setViewportSize({ width, height: 800 });
        await openMatch(page, ['Win Team A', 'Win Team B']);
        const name = page.locator('.lineup__title .nobr').first();

        await write(name, null, TEAM);

        expect(await past(name, '.lineup'), 'the name ends inside its box').toBeLessThanOrEqual(0);
        expect(await past(name, '.match-players'), 'and the box inside its card').toBeLessThanOrEqual(0);
    });
}

test('the caption of a team\'s matches holds a long team name at 320 px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await openTeam(page, 'Captain Team');
    const caption = page.locator('.ledger__caption').first();
    await caption.evaluate((el) => { el.closest('details')?.setAttribute('open', ''); });
    await expect(caption).toBeVisible();
    const before = await scroll(caption);

    await write(caption, 'Captain Team', TEAM);

    expect(await scroll(caption) - before).toBeLessThanOrEqual(1);
});

test('the link to the team page under "Your team" holds a long team name at 1024 px', async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 800 });
    await loginAs(page, 'captain1');
    await page.goto('/');
    const link = page.locator('.your-team__more a');
    await link.waitFor();

    await write(link, 'Captain Team', TEAM);

    expect(await past(link, '.card, section')).toBeLessThanOrEqual(0);
});

// On a full page of matches the callsign in one line made the table wider
// than its frame; breaking, it cannot.
test('who entered a match: a long callsign breaks in its column at 768 px, an ordinary one keeps its line', async ({ page }) => {
    await page.setViewportSize({ width: 768, height: 800 });
    await openTeam(page, 'Captain Team');
    const by = page.locator('.team-matches__entered a');
    await expect(by.first()).toBeVisible();

    await write(by.first(), null, CALLSIGN);
    await write(by.nth(1), null, 'baumbach.clemens');

    const lines = (link: Locator): Promise<number> => link.evaluate((el) => {
        const range = document.createRange();
        range.selectNodeContents(el);
        return new Set([...range.getClientRects()].filter((r) => r.width > 0).map((r) => Math.round(r.top))).size;
    });
    expect(await lines(by.first())).toBeGreaterThan(1);
    expect(await lines(by.nth(1))).toBe(1);
});

test('the record against each opponent: the last match stays on one line on tablets', async ({ page }) => {
    await openTeam(page, 'Captain Team');
    const last = page.locator('.team-opponents tbody td.team-opponents__wide:last-child');
    await expect(last.first()).toBeAttached();
    await last.first().evaluate((cell) => {
        document.createTreeWalker(cell.querySelector('time')!, NodeFilter.SHOW_TEXT).nextNode()!.nodeValue = '28 Dec 2026';
        cell.lastChild!.nodeValue = ' drawn 10:10';
    });
    await page.locator('.team-opponents tbody th a').first().evaluate((link) => { link.textContent = 'Wilkinson, Swift and Fadel Halvorson-Gulgowski Ltd'; });

    // Wider letters stand for Verdana, which no test browser has.
    await page.evaluate(() => document.styleSheets[0].insertRule('[data-theme="skyblue"] .team-opponents { letter-spacing: 0.09em; }'));

    for (const theme of ['daylight', 'skyblue', 'blossom', '6x7']) {
        await page.evaluate((chosen) => { document.documentElement.dataset.theme = chosen; }, theme);
        for (const width of [680, 700, 740, 768, 820, 1024]) {
            await page.setViewportSize({ width, height: 800 });
            await expect(last.first()).toBeVisible();
            const lines = await last.first().evaluate((cell) => {
                const range = document.createRange();
                range.selectNodeContents(cell.lastChild!);
                const word = range.getBoundingClientRect();
                return Math.round(word.bottom - cell.querySelector('a')!.getBoundingClientRect().bottom) > 8 ? 2 : 1;
            });
            expect.soft(lines, `lines, ${theme} at ${width} px`).toBe(1);
            expect.soft(await scroll(last.first()), `the table in its frame, ${theme} at ${width} px`).toBeLessThanOrEqual(1);
        }
    }
});

// A callsign that breaks at its seams took the whole width of the column, and
// "by" before it came on top: the name reached out of the table.
test('who entered a match: a callsign with seams stays in its column on tablets', async ({ page }) => {
    await openTeam(page, 'Captain Team');
    const by = page.locator('.team-matches__entered a');
    await expect(by.first()).toBeAttached();
    await by.evaluateAll((links) => {
        for (const link of links) {
            link.innerHTML = 'maximiliane.<wbr>oberbrunner.<wbr>kuhlman';
        }
    });

    for (const theme of ['daylight', 'skyblue', 'blossom', '6x7']) {
        await page.evaluate((chosen) => { document.documentElement.dataset.theme = chosen; }, theme);
        for (const width of [744, 768, 820, 1024, 1280]) {
            await page.setViewportSize({ width, height: 800 });
            await expect(by.first()).toBeVisible();
            expect.soft(await past(by.first(), 'td'), `the name in its cell, ${theme} at ${width} px`).toBeLessThanOrEqual(0);
            expect.soft(await scroll(by.first()), `the table in its frame, ${theme} at ${width} px`).toBeLessThanOrEqual(1);
        }
    }

    // One that fits the limit keeps its line.
    await page.setViewportSize({ width: 768, height: 800 });
    await by.evaluateAll((links) => {
        for (const link of links) {
            link.innerHTML = 'demetris.<wbr>botsford';
        }
    });
    const parts = await by.first().evaluate((link) => [link.firstChild!, link.lastChild!].map((part) => {
        const range = document.createRange();
        range.selectNodeContents(part);
        return range.getBoundingClientRect().top;
    }));
    expect(parts[1], 'an ordinary callsign on one line').toBe(parts[0]);
});

// The record against each opponent: a name breaks in its cell, so the table
// is no wider for it (design/daylight README, 2026-12-28).
for (const width of [320, 768]) {
    test(`the record against each opponent holds a long team name at ${width} px`, async ({ page }) => {
        await page.setViewportSize({ width, height: 800 });
        await openTeam(page, 'Captain Team');
        const names = page.locator('.team-opponents tbody th a');
        await expect(names.first()).toBeVisible();
        const before = await scroll(names.first());

        await write(names.first(), null, TEAM);

        expect(await scroll(names.first()) - before).toBeLessThanOrEqual(1);
    });
}

test('the record against each opponent fits a phone of 375 px: names break between their words', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await openTeam(page, 'Captain Team');
    const names = page.locator('.team-opponents tbody th a');
    await expect(names.nth(1)).toBeVisible();

    await write(names.first(), null, 'Runolfsdottir and Sons');
    await write(names.nth(1), null, 'Halvorson-Gulgowski');

    expect(await scroll(names.first()), 'the table fits its frame').toBeLessThanOrEqual(1);
    expect(await cutWords(names)).toEqual([]);
});

// Seen in Daylight only, the table was 53 px too wide for a phone of 360 px in
// the themes with Verdana. No test browser has that font, so there the letters
// stand wider, for the same width (379 px at 375 px). Then seen with a small
// record only: with two digits for W, D, and L it was still up to 19 px too
// wide at 360 px, in Daylight too, as "11 opponents" under the names kept to
// one line. Where that broke, the longest words of the names did too.
for (const [font, themes] of [
    ['Verdana', ['skyblue', 'snow', 'white', 'dark', '42']],
    ['another font', ['eggshell', 'cream', 'simple-orange', 'fabulous', 'blossom', '6x7', 'daylight']],
] as const) {
    test(`the record against each opponent fits phones in the themes with ${font}`, async ({ page }) => {
        await openTeam(page, 'Captain Team');
        const name = page.locator('.team-opponents tbody th a').first();
        await expect(name).toBeVisible();
        if (font === 'Verdana') {
            await page.evaluate(() => document.styleSheets[0].insertRule('.team-opponents { letter-spacing: 0.09em; }'));
        }
        await page.locator('.team-opponents').evaluate((table: HTMLTableElement) => {
            for (const row of [table.tBodies[0].rows[0], table.tFoot!.rows[0]]) {
                const [won, drawn, lost] = row.querySelectorAll('td');
                [won.textContent, drawn.textContent, lost.textContent] = ['44', '10', '36'];
                row.querySelector('.rating-change')!.textContent = '−238';
            }
            table.tBodies[0].querySelector('th a')!.textContent = 'Boehm, Oberbrunner and Durgan';
            table.tFoot!.querySelector('th')!.textContent = '11 opponents';
        });
        for (const theme of themes) {
            await page.evaluate((chosen) => { document.documentElement.dataset.theme = chosen; }, theme);
            for (const width of [344, 360, 375, 390, 430]) {
                await page.setViewportSize({ width, height: 800 });
                expect.soft(await scroll(name), `${theme} at ${width} px`).toBeLessThanOrEqual(1);
                expect.soft(await cutWords(name), `words in two parts, ${theme} at ${width} px`).toEqual([]);
            }
        }
    });
}
