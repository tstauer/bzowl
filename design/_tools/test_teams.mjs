// The team list in a browser: the sentence that explains Activity shows
// exactly where the Activity column does (wide screens), not on phones.
// Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_teams.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { extname, join, normalize } from 'node:path';
import { chromium } from '@playwright/test';

const root = new URL('..', import.meta.url).pathname;
const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2' };
let server;
let browser;
const port = 8137;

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

async function teams(width) {
    const page = await (await browser.newContext({ viewport: { width, height: 800 } })).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/teams.html`, { waitUntil: 'load' });
    return page;
}

test('on a phone neither the Activity column nor its explanation shows', async () => {
    const page = await teams(390);
    assert.equal(await page.locator('table.standings thead th', { hasText: 'Activity' }).isVisible(), false);
    assert.equal(await page.locator('.tab-lede .wide-only').isVisible(), false);
});

test('on a wide screen the Activity column and its explanation show', async () => {
    const page = await teams(1280);
    assert.equal(await page.locator('table.standings thead th', { hasText: 'Activity' }).isVisible(), true);
    assert.equal(await page.locator('.tab-lede .wide-only').isVisible(), true);
});

// The rating in a team's facts ("1200 not ranked", "1260 rank 1 of 16"): the
// number sits on the same line as the words after it. The rank picture is
// the rating's first item, so without care the line takes its bottom edge
// as the baseline and lifts the number by about 5 px (the user, 2026-10-28).
for (const [file, width] of [['team', 390], ['team', 1280], ['team-new', 390], ['team-new', 1280]]) {
    test(`${file} at ${width} px: the rating number and its words share a baseline`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        const gap = await page.evaluate(() => {
            const dd = [...document.querySelectorAll('.datalist dd')].find((x) => x.querySelector('.rating') && x.querySelector('.muted'));
            const bottom = (el) => { const r = document.createRange(); r.selectNodeContents(el); return r.getBoundingClientRect().bottom; };
            return Math.abs(bottom(dd.querySelector('.rating__num')) - bottom(dd.querySelector('.muted')));
        });
        assert.ok(gap <= 1.5, `number and words ${gap.toFixed(1)} px apart`);
    });
}

// Removing a member lives under Edit (the user, 2026-10-28): on the smallest
// phone the list fits, so no button is cut off at the right edge.
for (const width of [320, 390]) {
    test(`team-edit at ${width} px: the members list fits`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/team-edit.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        const [buttons, cut] = await page.evaluate(() => {
            const all = [...document.querySelectorAll('.members .person .btn')];
            return [all.length, all.filter((b) => b.getBoundingClientRect().right > document.documentElement.clientWidth).length];
        });
        assert.equal(buttons, 7, 'every member but the captain has Remove');
        assert.equal(cut, 0);
        // The names keep room to read: the button never squeezes them.
        const narrowest = await page.evaluate(() => Math.min(...[...document.querySelectorAll('.members .person__text')]
            .map((x) => x.getBoundingClientRect().width)));
        assert.ok(narrowest >= 160, `names squeezed to ${Math.round(narrowest)} px`);
    });
}

// The description preview follows the typing (the user, 2026-10-28): a
// script shows it, so without JavaScript the Edit page has no preview box.
test('team-edit: the preview shows with JavaScript', async () => {
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/team-edit.html`, { waitUntil: 'load' });
    assert.equal(await page.locator('section.preview').isVisible(), true);
});

test('team-edit: without JavaScript there is no preview box', async () => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, javaScriptEnabled: false });
    const page = await context.newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/team-edit.html`, { waitUntil: 'load' });
    assert.equal(await page.locator('section.preview').isVisible(), false);
    assert.equal(await page.locator('#description').isVisible(), true);
});
