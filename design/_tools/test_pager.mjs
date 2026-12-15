// The page links in a browser (design/daylight README "Page links"): phones
// show the first, the current and the last page with arrows; wider screens
// the neighbours and the words. Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_pager.mjs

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
const port = 8157;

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

async function open(name, width) {
    const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    return page;
}

// The links a reader can reach, by their names, in order.
const visibleLinks = (page) => page.locator('nav.pagination a:visible').evaluateAll((links) => links.map((a) => {
    const box = a.getBoundingClientRect();
    return { name: a.getAttribute('aria-label') ?? a.textContent.trim(), width: box.width, height: box.height, top: box.top };
}));

for (const width of [320, 375]) {
    test(`at ${width} px the first, the current and the last page, with arrows`, async () => {
        const page = await open('matches-page-5', width);
        const links = await visibleLinks(page);
        assert.deepEqual(links.map((link) => link.name), ['Previous', 'Page 1', 'Page 5', 'Page 56', 'Next']);
        for (const link of links) {
            assert.ok(link.width >= 44 && link.height >= 44, `${link.name}: ${link.width} × ${link.height}`);
        }
        assert.equal(new Set(links.map((link) => Math.round(link.top))).size, 1, 'one line');
        assert.equal(await page.locator('nav.pagination .pagination__gap:visible').count(), 2);
        assert.equal(await page.locator('nav.pagination .pagination__word:visible').evaluateAll((words) => words.filter((w) => w.getBoundingClientRect().width > 1).length), 0, 'the words only for screen readers');
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    });
}

test('on a phone the first page shows no Previous', async () => {
    const page = await open('matches', 320);
    assert.deepEqual((await visibleLinks(page)).map((link) => link.name), ['Page 1', 'Page 56', 'Next']);
});

test('on a wide screen the neighbours and the words', async () => {
    const page = await open('matches-page-5', 1280);
    const links = await visibleLinks(page);
    assert.deepEqual(links.map((link) => link.name), ['Previous', 'Page 1', 'Page 4', 'Page 5', 'Page 6', 'Page 56', 'Next']);
    assert.equal(await page.locator('nav.pagination .pagination__word').first().evaluate((w) => w.getBoundingClientRect().width > 20), true);
});
