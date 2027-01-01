// The match page in a browser: the winner's row carries the tangerine bar at
// its start; the other rows none, and the bar adds nothing a screen reader
// reads. Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_match.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { extname, join, normalize } from 'node:path';
import { chromium, webkit } from '@playwright/test';

const root = new URL('..', import.meta.url).pathname;
const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2' };
let server;
let browser;
const port = 8174;

before(async () => {
    server = createServer(async (req, res) => {
        const path = normalize(decodeURIComponent(new URL(req.url, 'http://x').pathname)).replace(/^(\.\.[/\\])+/, '');
        try {
            const body = await readFile(join(root, path));
            res.writeHead(200, { 'content-type': types[extname(path)] ?? 'application/octet-stream' });
            res.end(body);
        } catch {
            res.writeHead(404).end();
        }
    });
    await new Promise((resolve) => server.listen(port, '127.0.0.1', resolve));
    browser = await chromium.launch();
});

after(async () => {
    await browser.close();
    server.close();
});

for (const [file, width] of [['match-colour', 390], ['match-colour', 1280], ['match', 390], ['match', 1280], ['match-3', 390], ['match-3', 1280], ['match-6', 390], ['match-6', 1280], ['match-late', 390], ['match-late', 1280]]) {
    test(`${file} at ${width} px: only the winner's row has the tangerine bar`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}.html`, { waitUntil: 'load' });
        const bars = await page.locator('.standing__row').evaluateAll((rows) => rows.map((row) => getComputedStyle(row).boxShadow));
        const tangerine = await page.evaluate(() => {
            const probe = document.createElement('i');
            probe.style.color = getComputedStyle(document.documentElement).getPropertyValue('--c-tangerine');
            document.body.append(probe);
            return getComputedStyle(probe).color;
        });
        assert.ok(bars[0].includes(tangerine) && bars[0].includes('inset'), `winner: ${bars[0]}`);
        assert.ok(bars.slice(1).every((b) => b === 'none'), `others: ${bars.slice(1)}`);
        await page.close();
    });
}

test('the bar adds nothing to what a screen reader reads', async () => {
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/match.html`, { waitUntil: 'load' });
    const snapshot = await page.locator('.standing__row').first().ariaSnapshot();
    assert.doesNotMatch(snapshot, /winner|bar/i);
    await page.close();
});

// Long team names (the user, 2026-10-31; all nine chose it): a name keeps its
// own hyphen while it fits its line and breaks after it when it does not; one
// without a hyphen or space breaks anywhere as a last resort. No sign is added,
// and nothing runs into a score or off the page.
async function matchAt(file, width) {
    const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}.html`, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    return page;
}

// What runs past its place: the page, the headline, a name into its score.
const clashes = () => {
    const out = [];
    const over = document.documentElement.scrollWidth - document.documentElement.clientWidth;
    if (over > 0) out.push(`page +${over}`);
    const h1 = document.querySelector('.match__headline');
    const words = (el) => { const r = document.createRange(); r.selectNodeContents(el); return [...r.getClientRects()]; };
    const right = (el) => Math.max(...words(el).map((x) => x.right));
    if (right(h1) > h1.getBoundingClientRect().right + 0.5) out.push('headline');
    for (const row of document.querySelectorAll('.standing__row')) {
        const name = row.querySelector('.standing__name');
        if (right(name) > row.querySelector('.standing__score').getBoundingClientRect().left) out.push(`${name.textContent.trim()} into its score`);
    }
    return out;
};

for (const width of [320, 375]) {
    test(`match-6-long at ${width} px: no name runs into its score or off the page`, async () => {
        const page = await matchAt('match-6-long', width);
        assert.deepEqual(await page.evaluate(clashes), []);
        await page.close();
    });

    test(`match-6-long at ${width} px: a name breaks only after its own hyphen`, async () => {
        const page = await matchAt('match-6-long', width);
        const bad = await page.evaluate(() => {
            const wrong = [];
            for (const span of document.querySelectorAll('.match__headline .nobr, .standing__name .nobr')) {
                const text = span.firstChild;
                let top = null;
                for (let i = 0; i < text.length; i++) {
                    const r = document.createRange(); r.setStart(text, i); r.setEnd(text, i + 1);
                    const y = Math.round(r.getBoundingClientRect().top);
                    if (top !== null && y > top + 2 && text.data[i - 1] !== '-') wrong.push(`${text.data.slice(0, i)}|${text.data.slice(i)}`);
                    top = y;
                }
            }
            return wrong;
        });
        assert.deepEqual(bad, []);
        await page.close();
    });
}

test('match-6-long at 320 px: the long names break, a short one stays whole', async () => {
    const page = await matchAt('match-6-long', 320);
    const lines = await page.evaluate(() => Object.fromEntries([...document.querySelectorAll('.standing__name .nobr')].map((span) => {
        const r = document.createRange(); r.selectNodeContents(span);
        return [span.textContent, new Set([...r.getClientRects()].map((x) => Math.round(x.top))).size];
    })));
    assert.equal(lines['Leffler-Stark'], 1);
    assert.equal(lines['Halvorson-Gulgowski'], 2);
    assert.equal(lines['Schmidt-Oberhausen'], 2);
    await page.close();
});

test('match-6 at 320 px: a long name without a hyphen or space breaks rather than run over', async () => {
    const page = await matchAt('match-6', 320);
    await page.evaluate(() => {
        document.querySelector('.match__headline').textContent = 'Treutelolsonmarquardtassociates won 9–7 ahead of 5 other teams';
        document.querySelectorAll('.standing__name a')[2].textContent = 'Wilkinsonswiftandfadelassociates';
    });
    assert.deepEqual(await page.evaluate(clashes), []);
    await page.close();
});

// Big numbers (match-big-numbers, 2026-11-05): 27:25 and ratings around 1700
// stay in their places, each rating on one line inside its row, and the
// inbox badge holds "99+" without spilling.
for (const width of [320, 375, 1280]) {
    test(`match-big-numbers at ${width} px: scores, ratings, and the inbox badge fit`, async () => {
        const page = await matchAt('match-big-numbers', width);
        assert.deepEqual(await page.evaluate(clashes), []);
        const bad = await page.evaluate(() => {
            const out = [];
            for (const row of document.querySelectorAll('.standing__row')) {
                const rating = row.querySelector('.standing__rating');
                const r = document.createRange(); r.selectNodeContents(rating);
                if (new Set([...r.getClientRects()].map((x) => Math.round(x.top))).size > 1) out.push(`${rating.textContent} wraps`);
                if (rating.getBoundingClientRect().right > row.getBoundingClientRect().right + 0.5) out.push(`${rating.textContent} runs out`);
            }
            const badge = document.querySelector('.account__count');
            if (badge.scrollWidth > badge.clientWidth) out.push('badge spills');
            return out;
        });
        assert.deepEqual(bad, []);
        await page.close();
    });
}

test('the heading of the other matches keeps its distance from the table', async () => {
    for (const name of ['match', 'match-3']) {
        const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`);
        const gap = await page.evaluate(() => document.querySelector('.more-results .table-wrap').getBoundingClientRect().top - document.querySelector('.more-results h2').getBoundingClientRect().bottom);
        assert.equal(Math.round(gap), 12, name);
        await page.close();
    }
});

// The date has a line of its own where the head is narrow, under the type and
// the length: the viewer's zone makes it longer after the page is there, and
// nothing may move then (the user, 2026-12-25).
for (const file of ['match', 'match-3', 'match-6', 'match-admin']) {
    for (const width of [320, 390, 768, 1280]) {
        test(`${file} at ${width} px: a longer date moves nothing`, async () => {
            const page = await matchAt(file, width);
            const head = () => page.evaluate(() => {
                const box = (s) => document.querySelector(s).getBoundingClientRect();
                return { time: box('.match__meta time'), length: box('.match__duration'), headline: box('.match__headline').top };
            });
            const before = await head();
            if (width < 900) assert.ok(before.time.top >= before.length.bottom - 1, 'the date is under the length');
            // A server or a map can fill the line, so with one the date is under it at every width (the user, 2026-12-27).
            else if (file !== 'match-6') assert.ok(before.time.top >= before.length.bottom - 1, 'the date is under the length, the server, and the map');
            else assert.ok(before.time.right <= before.length.left && before.time.top < before.length.bottom, 'the date is before the length, in one line');
            // Into the date's two parts: one text in their place could break where a date never does.
            await page.locator('.match__meta time').evaluate((el) => {
                el.querySelector('.when__part--date').textContent = 'Wed, 30 Sep 2026,';
                el.querySelector('.when__part--clock').textContent = '23:48\u00a0UTC+5:45';
            });
            assert.equal((await head()).headline, before.headline);
            await page.close();
        });
    }
}

test('the name of a new map shows with "Another map…" only, without a script', async () => {
    const page = await matchAt('match-create-start', 390);
    const name = page.locator('#map-name');
    assert.equal(await name.isVisible(), false);
    await page.locator('#map').selectOption('Another map…');
    assert.equal(await name.isVisible(), true);
    await page.locator('#map').selectOption('hix');
    assert.equal(await name.isVisible(), false);
    await page.close();
});

// Safari takes a column of width 0 as one without a width: each hidden column
// took a third of the table from the team names.
test('on a phone the team names get all the width the place and the score leave, in Safari too', async () => {
    const safari = await webkit.launch();
    try {
        for (const name of ['matches', 'home', 'match-delete-6']) {
            // A new tab each: with a window size of its own, WebKit 26.4 in the
            // container often crashes on the next page, an empty one too.
            const page = await safari.newPage({ viewport: { width: 402, height: 800 } });
            await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
            const unused = await page.locator('.match-table').first().evaluate((table) => {
                const row = table.querySelector('tbody tr:nth-child(2)');
                return table.offsetWidth - [...row.cells].reduce((sum, cell) => sum + cell.getBoundingClientRect().width, 0);
            });
            assert.ok(unused <= 3, `${name}: ${unused} px unused`);
        }
    } finally {
        await safari.close();
    }
});

test('match-admin on an upright tablet: the headline is not squeezed beside its buttons', async () => {
    const page = await browser.newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/match-admin.html`);
    for (const width of [600, 768, 820, 1024]) {
        await page.setViewportSize({ width, height: 800 });
        const lines = await page.locator('main h1').evaluate((headline) => {
            headline.innerHTML = 'Pagac, Kuhlman and Swift beat Steuber-Schuster <span class="nobr">4–2</span>';
            return Math.round(headline.getBoundingClientRect().height / parseFloat(getComputedStyle(headline).lineHeight));
        });
        assert.equal(lines, 2, `${width} px`);
    }
    await page.close();
});

test('teams on a phone: the keyboard reaches nothing behind the tab bar', async () => {
    const page = await browser.newPage({ viewport: { width: 390, height: 700 } });
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/teams.html`);
    const hidden = [];
    let seen = 0;
    for (let stop = 0; stop < 45; stop++) {
        await page.keyboard.press('Tab');
        const at = await page.evaluate(() => {
            const focused = document.activeElement;
            return focused.closest('main') && { text: focused.textContent.trim(), below: focused.getBoundingClientRect().bottom > document.querySelector('.site-nav').getBoundingClientRect().top };
        });
        if (at) seen++;
        if (at?.below) hidden.push(at.text);
    }
    assert.ok(seen > 10, `${seen} stops`);
    assert.deepEqual(hidden, []);
    await page.close();
});
