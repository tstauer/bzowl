// A rank image that does not load leaves its place empty, never a square,
// and the number keeps its place: in Chromium, Firefox, and WebKit, since
// each engine decides what a failed mask paints. Build the reference first,
// then:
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

async function teams(browser, blocked) {
    const context = await browser.newContext({ viewport: { width: 375, height: 900 } });
    if (blocked) await context.route('**/img/ranks/*.svg', (route) => route.abort());
    const page = await context.newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/teams.html`, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    return page;
}

const numbers = (page) => page.locator('.rating').evaluateAll((ratings) => ratings.slice(0, 5)
    .map((r) => { const b = r.querySelector('.rating__num').getBoundingClientRect(); return `${Math.round(b.left)},${Math.round(b.top)}`; }));

for (const [name, engine] of [['Chromium', chromium], ['Firefox', firefox], ['WebKit', webkit]]) {
    test(`${name}: a rank image that does not load paints nothing, and the number stays put`, { timeout: 90000 }, async () => {
        const browser = await engine.launch();
        try {
            const loaded = await teams(browser, false);
            const missing = await teams(browser, true);
            const boxes = (await missing.locator('.rank').evaluateAll((ranks) => ranks.slice(0, 3)
                .map((r) => { const b = r.getBoundingClientRect(); return { x: b.left, y: b.top, width: b.width, height: b.height }; })));
            assert.equal(boxes.length, 3, 'too few rank images on the page');
            // Nothing painted: each place looks the same as with the image hidden.
            const shots = [];
            for (const clip of boxes) shots.push(await missing.screenshot({ clip }));
            await missing.addStyleTag({ content: '.rank { visibility: hidden !important; }' });
            for (const [i, clip] of boxes.entries()) assert.ok(shots[i].equals(await missing.screenshot({ clip })), `rank ${i + 1} paints something`);
            assert.deepEqual(await numbers(missing), await numbers(loaded));
        } finally {
            await browser.close();
        }
    });
}
