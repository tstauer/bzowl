// The rating line in a browser: every label stays inside its graphic, and
// the lowest number never covers "1200 / start", on the pages that show the
// line, at a phone, a small phone, and a desktop width.
// Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_rating_line.mjs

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
const port = 8148;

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

// The label boxes of the line that shows, in the graphic's own units.
async function labels(name, width) {
    const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    return page.evaluate(() => {
        const plot = [...document.querySelectorAll('.rline__plot')].find((p) => getComputedStyle(p).display !== 'none');
        const svg = plot.querySelector('svg');
        const box = (t) => { const b = t.getBBox(); return { text: t.textContent, x: b.x, y: b.y, right: b.x + b.width, bottom: b.y + b.height, cls: t.getAttribute('class') }; };
        return { width: svg.viewBox.baseVal.width, boxes: [...svg.querySelectorAll('text')].map(box) };
    });
}

const cases = [];
for (const name of ['team', 'player', 'home', 'team-deactivated']) {
    for (const width of [320, 390, 1280]) cases.push([name, width]);
}

for (const [name, width] of cases) {
    test(`${name} at ${width} px: every label stays inside the graphic`, async () => {
        const { width: w, boxes } = await labels(name, width);
        for (const b of boxes) {
            assert.ok(b.x >= 0 && b.right <= w, `"${b.text}" runs from ${b.x.toFixed(1)} to ${b.right.toFixed(1)} of ${w}`);
        }
    });
}

test('the lowest number never covers the start labels, even when the low comes first', async () => {
    for (const [name, width] of cases) {
        const { boxes } = await labels(name, width);
        // The lowest number, not the change: both carry the falling colour.
        const low = boxes.find((b) => b.cls.includes('rline__label--down') && !b.cls.includes('rline__label--diff'));
        if (!low) continue;
        for (const s of boxes.filter((b) => b.cls.includes('rline__label--start'))) {
            const apart = low.right <= s.x || s.right <= low.x || low.bottom <= s.y || s.bottom <= low.y;
            assert.ok(apart, `${name} at ${width} px: "${low.text}" covers "${s.text}"`);
        }
    }
});
