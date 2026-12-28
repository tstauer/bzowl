// Wide tables in the Daylight reference behave as on the website
// (assets/controllers/scroll_region_controller.js, rule "Wide tables").
// Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_wide_tables.mjs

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
const port = 8131;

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

// The list of matches on the captain's page is wider than the smallest
// phone. (The roster fits since its callsigns break, 2026-10-31, and the
// record against each opponent since its names break, 2026-12-28.)
async function roster(width) {
    const page = await (await browser.newContext({ viewport: { width, height: 800 } })).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/team-captain.html`, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    const frame = page.locator('table.matches-table').locator('xpath=..');
    await frame.scrollIntoViewIfNeeded();
    return { page, frame };
}

test('a table wider than its frame becomes a tab stop named by its caption', async () => {
    const { frame } = await roster(320);
    assert.equal(await frame.getAttribute('tabindex'), '0');
    assert.equal(await frame.getAttribute('role'), 'region');
    const caption = await frame.locator('caption').getAttribute('id');
    assert.ok(caption);
    assert.equal(await frame.getAttribute('aria-labelledby'), caption);
});

test('a shadow marks the side where more of the table is hidden', async () => {
    const { frame } = await roster(320);
    assert.deepEqual(await frame.evaluate((el) => [el.classList.contains('has-more-start'), el.classList.contains('has-more-end')]), [false, true]);
    await frame.evaluate((el) => { el.scrollLeft = el.scrollWidth; });
    await frame.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    assert.deepEqual(await frame.evaluate((el) => [el.classList.contains('has-more-start'), el.classList.contains('has-more-end')]), [true, false]);
});

test('the arrow keys scroll a wide table', async () => {
    const { page, frame } = await roster(320);
    await frame.focus();
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('ArrowRight');
    // Keyboard scrolling is animated, so wait for it (as tests/e2e/table_scroll_region.spec.ts does).
    const handle = await frame.elementHandle();
    await page.waitForFunction((el) => el.scrollLeft > 0, handle, { timeout: 2000 });
});

test('a table that fits is no tab stop and shows no shadow', async () => {
    const { frame } = await roster(1280);
    assert.equal(await frame.getAttribute('tabindex'), null);
    assert.equal(await frame.getAttribute('role'), null);
    assert.equal(await frame.evaluate((el) => el.classList.contains('is-wide')), false);
});

// A table that was wide fits again when its frame grows (2026-10-31): in the
// wide state the frame's padding moves to the table, which must not make the
// table wider than the frame it had.
test('a table that was wide fits again when the window widens', async () => {
    const { page } = await roster(1280);
    const wide = () => page.evaluate(() => [...document.querySelectorAll('.table-wrap')]
        .filter((box) => box.classList.contains('is-wide') || box.scrollWidth - box.clientWidth > 1)
        .map((box) => `${box.querySelector('table').className}: +${box.scrollWidth - box.clientWidth}`));
    const settle = () => page.evaluate(() => new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    assert.deepEqual(await wide(), []);
    await page.setViewportSize({ width: 320, height: 800 });
    await settle();
    assert.ok((await wide()).length > 0, 'nothing was wide at 320 px');
    await page.setViewportSize({ width: 1280, height: 800 });
    await settle();
    assert.deepEqual(await wide(), []);
});
