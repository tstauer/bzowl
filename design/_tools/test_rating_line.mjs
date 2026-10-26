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
        const low = boxes.find((b) => b.cls.includes('rline__label--down'));
        if (!low) continue;
        for (const s of boxes.filter((b) => b.cls.includes('rline__label--start'))) {
            const apart = low.right <= s.x || s.right <= low.x || low.bottom <= s.y || s.bottom <= low.y;
            assert.ok(apart, `${name} at ${width} px: "${low.text}" covers "${s.text}"`);
        }
    }
});

// The tooltip per match step (js/rline-tooltip.js).

async function open(name, context) {
    const page = await (await browser.newContext(context)).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    await page.locator('figure.rline[data-tips]').first().scrollIntoViewIfNeeded();
    return page;
}

// Where step i (1 = the first match) of the visible line is on the screen.
function step(page, i) {
    return page.evaluate((index) => {
        const figure = document.querySelector('figure.rline[data-tips]');
        const svg = [...figure.querySelectorAll('.rline__svg')].find((s) => s.getBoundingClientRect().width > 0);
        const p = svg.querySelector('.rline__line').points.getItem(index);
        const at = new DOMPoint(p.x, p.y).matrixTransform(svg.getScreenCTM());
        return { x: at.x, y: at.y, text: JSON.parse(figure.dataset.tips)[index - 1] };
    }, i);
}

function tip(page) {
    return page.evaluate(() => {
        const t = document.querySelector('.rline-tip');
        return t && !t.hidden ? t.textContent : null;
    });
}

const desktop = { viewport: { width: 1280, height: 900 } };
const phone = { viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true };

test('the mouse shows the nearest step at once and hides it on leaving', async () => {
    const page = await open('team', desktop);
    const s = await step(page, 9);
    await page.mouse.move(s.x, s.y);
    assert.equal(await tip(page), s.text);
    assert.equal(await page.locator('.rline__focus').count(), 1);
    await page.mouse.move(5, 5);
    assert.equal(await tip(page), null);
});

test('a tap shows a step and a touch outside the line closes it', async () => {
    const page = await open('player', phone);
    const s = await step(page, 1);
    await page.touchscreen.tap(s.x, s.y);
    assert.equal(await tip(page), s.text);
    await page.touchscreen.tap(20, 80);
    assert.equal(await tip(page), null);
});

test('sliding a finger along the line moves from step to step', async () => {
    const page = await open('team', phone);
    const a = await step(page, 3);
    const b = await step(page, 10);
    await page.evaluate(([from, to]) => {
        const svg = [...document.querySelectorAll('figure.rline[data-tips] .rline__svg')].find((s) => s.getBoundingClientRect().width > 0);
        const fire = (type, at) => svg.dispatchEvent(new PointerEvent(type, { pointerType: 'touch', pointerId: 7, isPrimary: true, buttons: 1, clientX: at.x, clientY: at.y, bubbles: true }));
        fire('pointerdown', from);
        fire('pointermove', to);
    }, [a, b]);
    assert.equal(await tip(page), b.text);
});

test('Escape closes the tip', async () => {
    const page = await open('team', desktop);
    const s = await step(page, 5);
    await page.mouse.move(s.x, s.y);
    await page.keyboard.press('Escape');
    assert.equal(await tip(page), null);
});

test('a change of size closes the tip, so it never points at a hidden line', async () => {
    const page = await open('team', desktop);
    const s = await step(page, 5);
    await page.mouse.move(s.x, s.y);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.waitForFunction(() => document.querySelector('.rline-tip').hidden, null, { timeout: 2000 });
});

test('the tip stays inside its figure at the left edge of a small phone', async () => {
    const page = await open('team', { viewport: { width: 320, height: 640 }, hasTouch: true, isMobile: true });
    const s = await step(page, 1);
    await page.touchscreen.tap(s.x, s.y);
    const [t, f] = await page.evaluate(() => [document.querySelector('.rline-tip').getBoundingClientRect().toJSON(),
        document.querySelector('figure.rline[data-tips]').getBoundingClientRect().toJSON()]);
    assert.ok(t.left >= f.left - 0.5 && t.right <= f.right + 0.5, `tip ${t.left}–${t.right} in figure ${f.left}–${f.right}`);
});
