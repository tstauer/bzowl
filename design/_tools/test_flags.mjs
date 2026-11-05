// A flag that does not load keeps its size, so nothing moves and no alt text
// spills out: in Chromium, Firefox, and WebKit. Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_flags.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { extname, join, normalize } from 'node:path';
import { chromium, firefox, webkit } from '@playwright/test';

const root = new URL('..', import.meta.url).pathname;
const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2' };
let server;
const port = 8179;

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

// The size of every flag on the page, and where the text after it starts.
async function flags(browser, file, blocked) {
    const context = await browser.newContext({ viewport: { width: 375, height: 900 } });
    try {
        if (blocked) await context.route('**/img/flags/*.svg', (route) => route.abort());
        const page = await context.newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        return await page.locator('img.flag').evaluateAll((all) => all.map((f) => {
            const r = f.getBoundingClientRect();
            return `${Math.round(r.width)}x${Math.round(r.height)} at ${Math.round(r.left)},${Math.round(r.top)}`;
        }));
    } finally {
        await context.close();
    }
}

for (const [name, engine] of [['Chromium', chromium], ['Firefox', firefox], ['WebKit', webkit]]) {
    test(`${name}: a flag that does not load keeps its size and place`, { timeout: 90000 }, async () => {
        const browser = await engine.launch();
        try {
            for (const file of ['player', 'team']) {
                const loaded = await flags(browser, file, false);
                assert.ok(loaded.length > 0, `no flags on ${file}`);
                assert.deepEqual(await flags(browser, file, true), loaded, file);
            }
        } finally {
            await browser.close();
        }
    });
}
