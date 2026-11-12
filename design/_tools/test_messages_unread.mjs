// An unread message as the app marks it (the user, 2026-11-12): an
// ultramarine bar at the row's start, a light tint, the subject bold, and
// "New" at the end of the subject line. A read message has none of it. The
// bar is a border, not a shadow, so forced colours keep it. Build the
// reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_messages_unread.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { extname, join, normalize } from 'node:path';
import { chromium } from '@playwright/test';

const root = new URL('..', import.meta.url).pathname;
const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2' };
let server;
const port = 8182;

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

// What each row of the inbox looks like.
async function rows(width, forcedColors = 'none') {
    const browser = await chromium.launch();
    try {
        const context = await browser.newContext({ viewport: { width, height: 900 }, forcedColors });
        const page = await context.newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/messages.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        return await page.locator('.message-item').evaluateAll((items) => items.map((li) => {
            const cs = getComputedStyle(li);
            const subject = li.querySelector('.message-item__subject');
            const label = li.querySelector('.unread-dot');
            const range = document.createRange();
            const text = [...subject.childNodes].find((n) => n.nodeType === Node.TEXT_NODE && n.textContent.trim());
            range.selectNodeContents(text);
            const words = range.getBoundingClientRect();
            const line = subject.getBoundingClientRect();
            // The list's inside edges: an unread row's tint and bar reach them.
            const list = li.closest('.message-list');
            const ls = getComputedStyle(list);
            const lr = list.getBoundingClientRect();
            const row = li.getBoundingClientRect();
            return {
                edges: `${Math.round(row.left - lr.left - parseFloat(ls.borderLeftWidth))} ${Math.round(lr.right - parseFloat(ls.borderRightWidth) - row.right)}`,
                avatar: Math.round(li.querySelector('.avatar').getBoundingClientRect().left),
                unread: li.classList.contains('is-unread'),
                bar: `${cs.borderInlineStartWidth} ${cs.borderInlineStartStyle} ${cs.borderInlineStartColor}`,
                tint: cs.backgroundColor,
                weight: Number(getComputedStyle(subject).fontWeight),
                labelAfterText: label ? label.getBoundingClientRect().left >= words.right : null,
                labelAtLineEnd: label ? Math.round(line.right - label.getBoundingClientRect().right) : null,
            };
        }));
    } finally {
        await browser.close();
    }
}

for (const width of [393, 1280]) {
    test(`${width} px: unread rows have bar, tint, bold subject and "New" at the end`, { timeout: 60000 }, async () => {
        const all = await rows(width);
        const unread = all.filter((r) => r.unread);
        const read = all.filter((r) => !r.unread);
        assert.ok(unread.length && read.length);
        // Avatars stay in one line, read or unread.
        assert.equal(new Set(all.map((r) => r.avatar)).size, 1, JSON.stringify(all.map((r) => r.avatar)));
        for (const r of unread) {
            assert.equal(r.edges, '0 0', 'tint and bar reach the list edges');
            assert.equal(r.bar, '4px solid rgb(45, 62, 201)');
            assert.equal(r.tint, 'rgb(238, 241, 251)');
            assert.ok(r.weight >= 700, `weight ${r.weight}`);
            assert.equal(r.labelAfterText, true);
            assert.equal(r.labelAtLineEnd, 0);
        }
        for (const r of read) {
            assert.match(r.bar, /^0px none /);
            assert.equal(r.tint, 'rgba(0, 0, 0, 0)');
            assert.ok(r.weight < 700, `weight ${r.weight}`);
            assert.equal(r.labelAfterText, null);
        }
    });
}

test('forced colours keep the bar', { timeout: 60000 }, async () => {
    const unread = (await rows(393, 'active')).filter((r) => r.unread);
    for (const r of unread) assert.match(r.bar, /^4px solid /);
});
