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
