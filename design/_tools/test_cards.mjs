// Nothing reaches past its card on a phone, whatever font stands in: a
// message's head did at 320 px, with the web font too (2026-11-28). Inside a
// box that scrolls or clips (a wide table's wrapper) content may be wider.
// Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_cards.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile, readdir } from 'node:fs/promises';
import { extname, join, normalize } from 'node:path';
import { chromium } from '@playwright/test';

const root = new URL('..', import.meta.url).pathname;
const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2' };
let server;
let browser;
const port = 8183;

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

// Each element's right edge against its card's (border box).
const pastTheCard = () => {
    const out = [];
    for (const card of document.querySelectorAll('.card, .message, .news-item, .widget')) {
        const edge = card.getBoundingClientRect().right;
        for (const el of card.querySelectorAll('*')) {
            const r = el.getBoundingClientRect();
            if (!r.width || r.right <= edge + 0.5) continue;
            let clipped = false;
            for (let up = el.parentElement; up && up !== card; up = up.parentElement) {
                if (getComputedStyle(up).overflowX !== 'visible') { clipped = true; break; }
            }
            if (!clipped) out.push(`${el.tagName.toLowerCase()}.${[...el.classList].join('.')} +${Math.round(r.right - edge)} px`);
        }
    }
    return out;
};

const pages = (await readdir(join(root, 'daylight/pages'))).filter((f) => f.endsWith('.html') && !f.startsWith('mockup-'));

for (const width of [320, 375]) {
    test(`at ${width} px nothing reaches past its card`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
        const bad = [];
        for (const file of pages) {
            await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}`, { waitUntil: 'load' });
            await page.evaluate(() => document.fonts.ready);
            for (const el of await page.evaluate(pastTheCard)) bad.push(`${file}: ${el}`);
        }
        assert.deepEqual(bad, []);
        await page.close();
    });
}

// In the app a date is a button for its UTC time, and a button moves to the
// next line whole. Only one longer than the line breaks.
const brokenDates = () => {
    const lineOf = (node, from, to) => {
        const range = document.createRange();
        range.setStart(node, from);
        range.setEnd(node, to);
        return [...range.getClientRects()].filter((r) => r.width > 1);
    };
    const out = [];
    for (const time of document.querySelectorAll('time')) {
        if (!time.getClientRects().length || getComputedStyle(time).textDecorationLine !== 'underline') continue;
        // All its words, text by text: a date with a clock is two parts
        // (2026-12-28), and a range over them would count each part's box
        // and its text, twice the width.
        const text = { data: time.textContent };
        const rects = [];
        const walk = document.createTreeWalker(time, NodeFilter.SHOW_TEXT);
        for (let node = walk.nextNode(); node; node = walk.nextNode()) rects.push(...lineOf(node, 0, node.length));
        const box = time.parentElement;
        const { paddingLeft, paddingRight } = getComputedStyle(box);
        const room = box.clientWidth - parseFloat(paddingLeft) - parseFloat(paddingRight);
        const width = rects.reduce((sum, r) => sum + r.width, 0);
        if (new Set(rects.map((r) => Math.round(r.top))).size > 1 && box.clientWidth && width < room) {
            out.push(`"${text.data}" breaks in ${box.tagName.toLowerCase()}.${box.className}`);
        }
        const next = time.nextSibling;
        if (next?.nodeType === Node.TEXT_NODE && /^[,.;:!?)]/.test(next.data)) {
            const [mark] = lineOf(next, 0, 1);
            if (mark && mark.top > rects.at(-1).bottom - 4) out.push(`"${next.data[0]}" after "${text.data}" starts a line`);
        }
    }
    return out;
};

for (const width of [320, 360, 402]) {
    test(`at ${width} px a date stays on one line`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
        const bad = [];
        for (const file of pages) {
            await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}`, { waitUntil: 'load' });
            await page.evaluate(() => document.fonts.ready);
            for (const date of new Set(await page.evaluate(brokenDates))) bad.push(`${file}: ${date}`);
        }
        assert.deepEqual(bad, []);
        await page.close();
    });
}

test('a player\'s card has the room inside that every card has', async () => {
    const page = await browser.newPage();
    const inside = (file, selector) => page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}`)
        .then(() => page.locator(selector).first().evaluate((el) => [getComputedStyle(el).paddingLeft, getComputedStyle(el).paddingRight, getComputedStyle(el).paddingBottom]));
    for (const width of [402, 768]) {
        await page.setViewportSize({ width, height: 900 });
        const [left, right, bottom] = await inside('player-edit.html', '.form-section');
        assert.deepEqual(await inside('player.html', '.card__body'), [left, right, bottom], `${width} px, facts`);
        assert.deepEqual((await inside('player.html', '.card__header')).slice(0, 2), [left, right], `${width} px, head`);
    }
    await page.close();
});

// A red button that is a link kept its white text only until the mouse came.
test('a red button keeps its white text under the mouse', async () => {
    const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    for (const [name, text] of [['team-admin', 'Deactivate'], ['match-admin', 'Delete']]) {
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`);
        const button = page.locator('main .btn--danger', { hasText: text }).first();
        await button.hover();
        assert.equal(await button.evaluate((el) => getComputedStyle(el).color), 'rgb(255, 255, 255)', name);
    }
    await page.close();
});

// The user, 2026-12-23: a link gets darker under the mouse and keeps its thin line.
test('a link keeps its thin underline under the mouse, the trail and Cancel do not', async () => {
    const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    for (const [name, link, line] of [
        ['teams', 'main tbody a', '1px'], ['news', 'main h2 a', '1px'], ['home', 'footer a', '1px'],
        ['team', '.breadcrumb a', '2px'], ['message-compose', 'main .btn--quiet', '2px'],
    ]) {
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`);
        const first = page.locator(link).filter({ visible: true }).first();
        await first.hover();
        assert.deepEqual(await first.evaluate((el) => [getComputedStyle(el).textDecorationLine, getComputedStyle(el).textDecorationThickness]), ['underline', line], `${name}: ${link}`);
    }
    await page.close();
});

// docs/design/daylight.md "Legibility before style". Not words to read: the
// initial of a picture, a number in a pill, and "New" (12 px, 2026-12-18).
const tooSmall = () => [...new Set([...document.querySelectorAll('body *')]
    .filter((el) => el.getClientRects().length && !el.closest('.visually-hidden, svg, .avatar, .count, .account__count, .unread-dot')
        && [...el.childNodes].some((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim())
        && parseFloat(getComputedStyle(el).fontSize) < 14)
    .map((el) => `${el.tagName}.${el.className} ${getComputedStyle(el).fontSize}`))];

for (const width of [375, 1280]) {
    test(`at ${width} px no words are smaller than 14 px`, async () => {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        const bad = new Set();
        for (const file of pages) {
            await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}`);
            for (const el of await page.evaluate(tooSmall)) bad.add(el);
        }
        assert.deepEqual([...bad], []);
        await page.close();
    });
}
