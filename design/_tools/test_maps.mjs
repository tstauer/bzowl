// Maps in the match list's search and in "Latest results" (the user, 2026-12-28).
// Run: docker compose exec -T playwright node --test design/_tools/test_maps.mjs
import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import { chromium } from '@playwright/test';

const pages = new URL('../daylight/pages/', import.meta.url).href;
const LONG = 'W'.repeat(100);
let browser;
before(async () => { browser = await chromium.launch(); });
after(() => browser.close());

async function open(name, width) {
    const page = await browser.newPage({ viewport: { width, height: 900 } });
    await page.goto(`${pages}${name}.html`);
    await page.evaluate(() => document.fonts.ready);
    return page;
}

const sideways = (page) => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

for (const width of [320, 402, 960, 1280]) {
    test(`the search with a map at ${width} px`, async () => {
        const page = await open('matches-map', width);
        await page.evaluate((long) => {
            document.querySelector('#match-map').selectedOptions[0].textContent = long;
            document.querySelector('#matches-found-title bdi').textContent = long;
        }, LONG);
        const [team, against, where, when, button] = await page.locator('.match-search :is(.input, .select, .btn)')
            .evaluateAll((all) => all.map((el) => { const { x, y, width: w } = el.getBoundingClientRect(); return { x, y, w }; }));

        assert.equal(await sideways(page), 0);
        if (width >= 960) {
            assert.deepEqual([against.y, where.y, when.y, button.y], Array(4).fill(team.y), 'one line');
            assert.ok(where.w < team.w);
        } else {
            assert.equal(where.w, team.w, 'a line of its own');
            assert.ok(against.y < where.y && where.y < when.y);
            assert.equal(button.y === when.y, width >= 384);
        }
        await page.close();
    });
}

for (const [width, wraps] of [[320, true], [402, true], [1024, true], [1440, false]]) {
    test(`the map of a match at ${width} px ${wraps ? 'starts the next line' : 'follows the date'}`, async () => {
        const page = await open('home', width);
        const rows = await page.locator('.match-table__date-row:has(.match-table__map)').evaluateAll((all) => all.map((row) => {
            const range = document.createRange();
            range.selectNodeContents(row.querySelector('.match-table__map').firstChild);
            const map = range.getBoundingClientRect();
            const number = row.querySelector('a').getBoundingClientRect();
            const date = row.querySelector('time').getBoundingClientRect();
            return { x: map.x - number.x, gap: Math.round(map.x - date.right), y: map.y - date.y };
        }));
        assert.equal(rows.length, 3);
        for (const { x, gap, y } of rows) {
            if (wraps) {
                assert.ok(Math.abs(x) < 1 && y > 10, `${x} ${y}`);
            } else {
                assert.ok(Math.abs(y) < 6 && gap >= 11 && gap <= 13, `${gap} ${y}`);
            }
        }
        await page.locator('.match-table__map bdi').first().evaluate((el, long) => { el.textContent = long; }, LONG);
        assert.equal(await sideways(page), 0);
        await page.close();
    });
}

test('a map in the season is written as a player below it', async () => {
    const page = await open('seasons', 402);
    const look = (selector) => page.locator(selector).first().evaluate((el) => {
        const { color, fontSize, fontWeight, textDecorationLine } = getComputedStyle(el);
        return [color, fontSize, fontWeight, textDecorationLine];
    });
    assert.deepEqual(await look('.season-maps a'), await look('.season-players a'));
    await page.close();
});
