// A rank image is written into the page, so blocking the rank files changes
// nothing: it looks the same as loaded, and the number keeps its place. It
// takes the theme's ink, and the system's text colour in forced colours. In
// Chromium, Firefox, and WebKit. Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_ranks.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { extname, join, normalize } from 'node:path';
import { chromium, firefox, webkit } from '@playwright/test';

const root = new URL('..', import.meta.url).pathname;
const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2' };
let server;
const port = 8178;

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
});

after(() => server.close());

async function teams(browser, blocked, options = {}) {
    const context = await browser.newContext({ viewport: { width: 375, height: 900 }, ...options });
    if (blocked) await context.route('**/img/ranks/*.svg', (route) => route.abort());
    const page = await context.newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/teams.html`, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    return page;
}

const numbers = (page) => page.locator('.rating').evaluateAll((ratings) => ratings.slice(0, 5)
    .map((r) => { const b = r.querySelector('.rating__num').getBoundingClientRect(); return `${Math.round(b.left)},${Math.round(b.top)}`; }));

const shots = async (page, boxes) => Promise.all(boxes.map((clip) => page.screenshot({ clip })));

// The path's fill, next to the colour a probe gets from `color` (the same
// colour, as the browser resolves it).
const fills = (page, color) => page.evaluate((color) => {
    const probe = document.body.appendChild(document.createElement('span'));
    probe.style.color = color;
    const want = getComputedStyle(probe).color;
    probe.remove();
    return { want, got: [...document.querySelectorAll('.rank path')].slice(0, 3).map((p) => getComputedStyle(p).fill) };
}, color);

for (const [name, engine] of [['Chromium', chromium], ['Firefox', firefox], ['WebKit', webkit]]) {
    test(`${name}: blocked rank files change nothing, and the number stays put`, { timeout: 90000 }, async () => {
        const browser = await engine.launch();
        try {
            const loaded = await teams(browser, false);
            const blocked = await teams(browser, true);
            const boxes = (await blocked.locator('.rank').evaluateAll((ranks) => ranks.slice(0, 3)
                .map((r) => { const b = r.getBoundingClientRect(); return { x: b.left, y: b.top, width: b.width, height: b.height }; })));
            assert.equal(boxes.length, 3, 'too few rank images on the page');
            const seen = await shots(blocked, boxes);
            const want = await shots(loaded, boxes);
            for (const [i, shot] of seen.entries()) assert.ok(shot.equals(want[i]), `rank ${i + 1} looks different with its file blocked`);
            // Something is painted: hidden, the places look different.
            await blocked.addStyleTag({ content: '.rank { visibility: hidden !important; }' });
            const hidden = await shots(blocked, boxes);
            for (const [i, shot] of seen.entries()) assert.ok(!shot.equals(hidden[i]), `rank ${i + 1} paints nothing`);
            assert.deepEqual(await numbers(blocked), await numbers(loaded));
        } finally {
            await browser.close();
        }
    });

    test(`${name}: a rank image takes the theme's ink`, { timeout: 90000 }, async () => {
        const browser = await engine.launch();
        try {
            const { want, got } = await fills(await teams(browser, false), 'var(--c-ink)');
            assert.equal(got.length, 3, 'too few rank images on the page');
            for (const fill of got) assert.equal(fill, want);
        } finally {
            await browser.close();
        }
    });

    test(`${name}: in forced colours a rank image takes the system's text colour`, { timeout: 90000 }, async (t) => {
        const browser = await engine.launch();
        try {
            const page = await teams(browser, false, { forcedColors: 'active' });
            if (!(await page.evaluate(() => matchMedia('(forced-colors: active)').matches))) {
                t.skip(`${name} does not emulate forced colours`);
                return;
            }
            const { want, got } = await fills(page, 'CanvasText');
            assert.equal(got.length, 3, 'too few rank images on the page');
            for (const fill of got) assert.equal(fill, want);
        } finally {
            await browser.close();
        }
    });
}
