// The Verdana stand-in for the web font reaches the browser with all its
// values (a value the browser cannot read would silently fall back to its
// default). Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_fonts.mjs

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
const port = 8175;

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

test('the four Verdana faces arrive with their size and line metrics', async () => {
    const page = await browser.newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/home.html`, { waitUntil: 'load' });
    const faces = await page.evaluate(() => [...document.fonts]
        .filter((f) => f.family.replace(/"/g, '') === 'Atkinson Hyperlegible Next Fallback')
        .map((f) => [f.style, f.weight, f.sizeAdjust, f.ascentOverride, f.descentOverride, f.lineGapOverride].join(' ')));
    assert.deepEqual(faces, [
        'normal 200 549 86.8% 112.9% 36.9% 0%',
        'normal 550 800 83.8% 116.9% 38.2% 0%',
        'italic 200 549 86.8% 112.9% 36.9% 0%',
        'italic 550 800 83.8% 116.9% 38.2% 0%',
    ]);
    await page.close();
});

test('text asks for the web font, then the scaled Verdana, then Verdana', async () => {
    const page = await browser.newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/home.html`, { waitUntil: 'load' });
    const family = await page.evaluate(() => getComputedStyle(document.body).fontFamily);
    assert.equal(family, '"Atkinson Hyperlegible Next", "Atkinson Hyperlegible Next Fallback", Verdana, system-ui, sans-serif');
    await page.close();
});
