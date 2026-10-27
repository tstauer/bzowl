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
import { chromium } from '@playwright/test';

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

for (const [file, width] of [['match', 390], ['match', 1280], ['match-3', 390], ['match-3', 1280], ['match-6', 390], ['match-6', 1280], ['match-late', 390], ['match-late', 1280]]) {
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
