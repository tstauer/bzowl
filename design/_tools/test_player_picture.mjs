// A player's picture that does not load keeps its round box, so the callsign
// beside it does not move, and nothing else stands in it (no initial behind
// it): in
// Chromium, Firefox, and WebKit. Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_player_picture.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { extname, join, normalize } from 'node:path';
import { chromium, firefox, webkit } from '@playwright/test';

const root = new URL('..', import.meta.url).pathname;
const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2' };
let server;
const port = 8181;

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

// The picture's box, where the text after it starts, and what sits behind it.
async function picture(browser, file, selector, blocked) {
    const context = await browser.newContext({ viewport: { width: 375, height: 900 } });
    try {
        if (blocked) await context.route('**/img/demo/*.png', (route) => route.abort());
        const page = await context.newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        return await page.locator(selector).first().evaluate((img) => {
            const r = img.getBoundingClientRect();
            const next = (img.closest("span.avatar") ?? img).nextElementSibling.getBoundingClientRect();
            return { box: `${Math.round(r.width)}x${Math.round(r.height)} at ${Math.round(r.left)},${Math.round(r.top)}`,
                text: `${Math.round(next.left)},${Math.round(next.top)}`, behind: img.closest('span.avatar')?.textContent.trim() ?? '' };
        });
    } finally {
        await context.close();
    }
}

for (const [name, engine] of [['Chromium', chromium], ['Firefox', firefox], ['WebKit', webkit]]) {
    test(`${name}: a player's picture that does not load keeps its box, with nothing behind it`, { timeout: 90000 }, async () => {
        const browser = await engine.launch();
        try {
            for (const [file, selector] of [['team', '.roster img[src*="/demo/"]'], ['player-edit', '.picture-field img']]) {
                const loaded = await picture(browser, file, selector, false);
                assert.match(loaded.box, /^(\d+)x\1 /, `${file}: ${loaded.box}`);
                assert.equal(loaded.behind, '', `${file}: an initial behind the picture`);
                assert.deepEqual(await picture(browser, file, selector, true), loaded, file);
            }
        } finally {
            await browser.close();
        }
    });
}
