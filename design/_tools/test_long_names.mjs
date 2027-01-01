// A team name of 50 letters in one word and a callsign of 31, written into one
// place of a page at a time: the name never leaves its box, never widens a
// table's frame and never makes the page scroll sideways (docs/design/daylight.md,
// "Width" and "Wide tables"). Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_long_names.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile, readdir } from 'node:fs/promises';
import { extname, join, normalize } from 'node:path';
import { chromium, webkit } from '@playwright/test';

const root = new URL('..', import.meta.url).pathname;
const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2' };
let server;
let browser;
let safari;
let pages;
const port = 8153;

const TEAM = 'Ateamnameofonesinglewordwithfiftylettersinarow1234';
// With a hyphen a name is kept on one line, so it needs its own look.
const HYPHENATED = 'A-teamnameofonesinglewordwithfiftylettersinarow123';
const CALLSIGN = 'averylongcallsignwithoutbreaks1';
// Where a name is cut with dots by an earlier decision: the header's account
// button and menu, a chosen entry of a picker, the one line of a message.
const DOTS = '.account__name, .account-menu__team, .item .picker__name, .message-item__snippet';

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
    [browser, safari] = await Promise.all([chromium.launch(), webkit.launch()]);
    const files = (await readdir(join(root, 'daylight/pages'))).filter((f) => f.endsWith('.html')).sort();
    pages = await Promise.all(files.map(async (file) => ({ file, html: await readFile(join(root, 'daylight/pages', file), 'utf8') })));
});

after(async () => {
    await Promise.all([browser.close(), safari.close()]);
    server.close();
});

// Runs in the page: puts `to` in place of `from` in one text at a time, measures, and puts the text back.
function probe([from, to, dots]) {
    const path = (el) => {
        const out = [];
        for (let n = el; n && n !== document.body && out.length < 3; n = n.parentElement) out.unshift(n.tagName.toLowerCase() + (n.classList.length ? `.${[...n.classList].join('.')}` : ''));
        return out.join(' > ');
    };
    const state = () => ({
        page: document.documentElement.scrollWidth - document.documentElement.clientWidth,
        frames: [...document.querySelectorAll('.table-wrap')].map((frame) => frame.scrollWidth - frame.clientWidth),
    });
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const texts = [];
    for (let text; (text = walker.nextNode());) {
        const el = text.parentElement;
        if (text.data.includes(from) && el.getClientRects().length && !el.closest('.visually-hidden, script, style, option')) texts.push(text);
    }
    // How far each box around the name reaches past the box it stands in: one
    // that grows with the name would hide that the name has left its card.
    const reach = (el) => {
        const found = new Map();
        for (let box = el; box !== document.body; box = box.parentElement) {
            const style = getComputedStyle(box);
            if (style.display.startsWith('inline') || ['absolute', 'fixed'].includes(style.position)) continue;
            const around = getComputedStyle(box.parentElement);
            found.set(box, box.getBoundingClientRect().right - (box.parentElement.getBoundingClientRect().right - parseFloat(around.paddingRight) - parseFloat(around.borderRightWidth)));
        }
        return found;
    };
    const base = state();
    const faults = [];
    for (const text of texts) {
        const old = text.data;
        const span = text.parentElement;
        const before = reach(span);
        text.data = old.replaceAll(from, to);
        // A name in one word has no hyphen, so the build gives it no span.
        const whole = !to.includes('-') && span.classList.contains('nobr') && span.textContent === to;
        if (whole) span.replaceWith(text);
        const el = text.parentElement;
        const now = state();
        const range = document.createRange();
        range.setStart(text, text.data.indexOf(to));
        range.setEnd(text, text.data.indexOf(to) + to.length);
        const name = range.getBoundingClientRect();
        let box = el;
        while (getComputedStyle(box).display.startsWith('inline')) box = box.parentElement;
        const style = getComputedStyle(box);
        const out = Math.round(name.right - (box.getBoundingClientRect().right - parseFloat(style.paddingRight) - parseFloat(style.borderRightWidth)));
        let cut = 0;
        for (let a = el; a !== document.documentElement; a = a.parentElement) {
            if (getComputedStyle(a).overflowX !== 'visible' && !a.classList.contains('table-wrap')) cut = Math.max(cut, Math.round(name.right - a.getBoundingClientRect().right));
        }
        let past = 0;
        for (const [box, by] of reach(el)) {
            if (by > 1 && by - (before.get(box) ?? 0) > 1 && !box.closest('table')) past = Math.max(past, Math.round(by));
        }
        const page = now.page - base.page;
        const frame = Math.max(0, ...now.frames.map((width, i) => width - base.frames[i]));
        const dotted = el.closest(dots) !== null;
        const said = [
            page > 1 ? `the page scrolls ${page} px` : '',
            frame > 1 ? `its table is ${frame} px wider than its frame` : '',
            out > 1 && !dotted ? `it leaves its box by ${out} px` : '',
            past > 1 && !dotted ? `a box around it reaches ${past} px out of the next one` : '',
            cut > 1 && !dotted ? `${cut} px of it are cut off` : '',
        ].filter(Boolean);
        if (said.length) faults.push(`${path(el)}: ${said.join(', ')}`);
        if (whole) { text.replaceWith(span); span.appendChild(text); }
        text.data = old;
    }
    return { measured: texts.length, faults };
}

async function faultsOf(from, to, widths) {
    // Only the pages that show the name: loading the others takes most of the time.
    const files = pages.filter(({ html }) => html.includes(from)).map(({ file }) => file);
    const measured = new Map(widths.map((width) => [width, 0]));
    const found = new Map();
    const worker = async () => {
        for (let file; (file = files.shift());) {
            const context = await browser.newContext({ viewport: { width: widths[0], height: 900 } });
            const page = await context.newPage();
            await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}`, { waitUntil: 'load' });
            await page.evaluate(() => document.fonts.ready);
            for (const width of widths) {
                await page.setViewportSize({ width, height: 900 });
                const result = await page.evaluate(probe, [from, to, DOTS]);
                measured.set(width, measured.get(width) + result.measured);
                for (const fault of result.faults) {
                    const key = `${width} px, ${fault}`;
                    found.set(key, [...(found.get(key) ?? []), file.replace('.html', '')]);
                }
            }
            await context.close();
        }
    };
    await Promise.all(Array.from({ length: 6 }, worker));
    for (const [width, places] of measured) assert.ok(places > 0, `at ${width} px no page shows ${from}, so nothing was measured`);
    // One line per place, with the first page that shows it.
    return [...found].map(([fault, pages]) => `${fault} (${pages.sort()[0]}${pages.length > 1 ? ` and ${pages.length - 1} more` : ''})`).sort();
}

for (const team of ['Treutel-Olson', 'Leffler-Stark']) {
    test(`a team name of 50 letters in one word in place of ${team} stays in its box on every page`, async () => {
        assert.deepEqual(await faultsOf(team, TEAM, [320, 768, 1280]), []);
    });

    test(`a team name of 50 letters with a hyphen in place of ${team} stays in its box on every page`, async () => {
        assert.deepEqual(await faultsOf(team, HYPHENATED, [320, 768, 1280]), []);
    });
}

for (const callsign of ['Løkke', 'referee', 'vhackett', 'blinkfast', 'candido.herzog']) {
    test(`a callsign of 31 letters in place of ${callsign} stays in its box on every page`, async () => {
        assert.deepEqual(await faultsOf(callsign, CALLSIGN, [320, 768, 1280]), []);
    });
}

// Where names may break anywhere, an ordinary one has less room than it needs
// too: a callsign then breaks at its own seams, never inside a piece of it.
for (const [file, width, names] of [['match-big-numbers', 320, '.lineup__player a'], ['invitations', 768, 'td.col-wide a'], ['players', 320, '.player-chip__name']]) {
    test(`${file} at ${width} px: an ordinary callsign breaks at its seams only`, async () => {
        const context = await browser.newContext({ viewport: { width, height: 900 } });
        const page = await context.newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}.html`, { waitUntil: 'load' });
        const { seen, cut } = await page.evaluate((selector) => {
            const height = (text, end) => { const range = document.createRange(); range.setStart(text, 0); range.setEnd(text, end); return range.getBoundingClientRect().height; };
            const pieces = [...document.querySelectorAll(selector)].flatMap((link) => [...link.childNodes].filter((node) => node.nodeType === Node.TEXT_NODE));
            return { seen: pieces.length, cut: pieces.filter((text) => height(text, text.length) > 1.5 * height(text, 1)).map((text) => text.data) };
        }, names);
        assert.ok(seen > 0, `no ${names} on the page`);
        assert.deepEqual(cut, []);
        await context.close();
    });
}

// In Safari only the rating was pushed out, so this runs in its engine.
test('match: beside a long callsign the rating stays in its column', async () => {
    for (const width of [320, 375, 402, 768]) {
        const context = await safari.newContext({ viewport: { width, height: 900 } });
        const page = await context.newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/match.html`, { waitUntil: 'load' });
        const ends = await page.evaluate((to) => {
            const list = document.querySelector('.lineup__list');
            list.querySelector('.lineup__player a').textContent = to;
            // Where the last sign of each rating stands, not its box, which may be narrower.
            return [...list.querySelectorAll('.lineup__rating')].map((rating) => { const range = document.createRange(); range.selectNodeContents(rating); return Math.round(Math.max(...[...range.getClientRects()].map((r) => r.right))); });
        }, CALLSIGN);
        assert.ok(ends.length > 1, 'only one rating, so nothing to compare');
        assert.ok(Math.max(...ends) - Math.min(...ends) <= 1, `at ${width} px the ratings end at ${ends.join(', ')} px`);
        await context.close();
    }
});

// A long address in a text somebody wrote: the page of a phone scrolled sideways.
test('a long address in the news and in a preview wraps at 320 px', async () => {
    const page = await (await browser.newContext({ viewport: { width: 320, height: 700 } })).newPage();
    for (const [name, text] of [['home', '.news-entry__text'], ['team-edit', '.preview .user-content']]) {
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
        assert.ok(await page.locator(text).count() > 0, `${name} has such a text`);
        const sideways = await page.locator(text).first().evaluate((el) => {
            const address = 'https://league.example.org/recordings/20260926-1930-official-TreutelOlson-vs-LefflerStark.rec';
            el.innerHTML = `<p>${address}</p><ul><li>${address}</li></ul><h3>${address}</h3>`;
            return document.documentElement.scrollWidth - document.documentElement.clientWidth;
        });
        assert.ok(sideways <= 0, `${name} scrolls ${sideways} px`);
    }
});
