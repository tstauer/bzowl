// The account menu behind the avatar (the user, 2026-11-06): it opens and
// closes like the other disclosures, keeps the callsign in the button's name
// on phones, and the header never grows past the window. Build the reference
// first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_account_menu.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile, readdir } from 'node:fs/promises';
import { extname, join, normalize } from 'node:path';
import { chromium, devices } from '@playwright/test';

const root = new URL('..', import.meta.url).pathname;
const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2' };
let server;
let browser;
const port = 8177;
const url = (name) => `http://127.0.0.1:${port}/daylight/pages/${name}.html`;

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

const phone = { ...devices['iPhone 14'], deviceScaleFactor: 1 };
const desktop = { viewport: { width: 1024, height: 800 } };

async function open(context, name = 'home') {
    const ctx = await browser.newContext(context);
    const page = await ctx.newPage();
    await page.goto(url(name));
    return { ctx, page };
}

const isOpen = (page) => page.evaluate(() => {
    const button = document.querySelector('.account__user');
    const menu = document.getElementById('account-menu');
    return button.getAttribute('aria-expanded') === 'true' && !menu.hidden && menu.getBoundingClientRect().height > 0;
});

for (const [label, context] of [['phone', phone], ['desktop', desktop]]) {
    test(`${label}: the button carries the callsign in its name`, async () => {
        const { ctx, page } = await open(context);
        await assert.doesNotReject(page.getByRole('button', { name: 'player, your account', exact: true }).waitFor());
        await ctx.close();
    });

    test(`${label}: a click opens the menu, Escape closes it and returns focus`, async () => {
        const { ctx, page } = await open(context);
        await page.click('.account__user');
        assert.equal(await isOpen(page), true);
        await page.getByRole('link', { name: 'Team invitations' }).waitFor();
        await page.getByRole('link', { name: 'Log out' }).waitFor();
        await page.keyboard.press('Escape');
        assert.equal(await isOpen(page), false);
        assert.equal(await page.evaluate(() => document.activeElement.classList.contains('account__user')), true);
        await ctx.close();
    });

    test(`${label}: a click elsewhere closes it`, async () => {
        const { ctx, page } = await open(context);
        await page.click('.account__user');
        assert.equal(await isOpen(page), true);
        // The left edge of the page, beside the menu on every width.
        await page.mouse.click(4, 400);
        assert.equal(await isOpen(page), false);
        await ctx.close();
    });

    test(`${label}: tabbing out of the last entry closes it`, async () => {
        const { ctx, page } = await open(context);
        await page.click('.account__user');
        await page.focus('#account-menu a[href="#logout"]');
        await page.keyboard.press('Tab');
        assert.equal(await isOpen(page), false);
        await ctx.close();
    });

    test(`${label}: the button is at least 48 px both ways`, async () => {
        const { ctx, page } = await open(context);
        const box = await page.locator('.account__user').boundingBox();
        assert.ok(box.width >= 48 && box.height >= 48, `${box.width} x ${box.height}`);
        await ctx.close();
    });
}

test('phone: the menu and the Menu sheet never stay open together', async () => {
    // While the sheet is open its scrim covers the avatar; Menu stays on top.
    const { ctx, page } = await open(phone);
    await page.click('.account__user');
    await page.click('.site-nav__toggle');
    assert.equal(await isOpen(page), false);
    assert.equal(await page.locator('.site-nav__toggle').getAttribute('aria-expanded'), 'true');
    await ctx.close();
});

test('phone at 320 px: the open menu stays inside the window', async () => {
    const { ctx, page } = await open({ ...phone, viewport: { width: 320, height: 640 } }, 'home-account-open');
    const box = await page.locator('#account-menu').boundingBox();
    assert.ok(box.x >= 0 && box.x + box.width <= 320, `${box.x} + ${box.width}`);
    await ctx.close();
});

test('desktop at 1024 px: no header grows past the window, whatever the callsign', async () => {
    const pages = (await readdir(join(root, 'daylight/pages'))).filter((f) => f.endsWith('.html')).map((f) => f.slice(0, -5));
    const ctx = await browser.newContext(desktop);
    const page = await ctx.newPage();
    const wide = [];
    for (const name of pages) {
        await page.goto(url(name));
        // The longest callsign the game allows: 31 characters, as wide as they come.
        const over = await page.evaluate(() => {
            const n = document.querySelector('.account__name');
            if (n) n.textContent = 'W'.repeat(31);
            const inner = document.querySelector('.site-header__inner');
            return inner.scrollWidth - inner.clientWidth;
        });
        if (over > 0) wide.push(`${name} +${over}px`);
    }
    assert.deepEqual(wide, []);
    await ctx.close();
});

test('a low screen scrolls the menu sheet under the Menu tab', async () => {
    const context = await browser.newContext({ viewport: { width: 750, height: 300 } });
    const page = await context.newPage();
    await page.goto(url('home'), { waitUntil: 'load' });
    const toggle = page.locator('.site-nav__toggle');
    await toggle.click();
    // The entries pass under the tab.
    assert.equal(await toggle.evaluate((tab) => getComputedStyle(tab).backgroundColor), 'rgb(255, 255, 255)');
    const last = page.locator('.site-nav__list > li:visible').last();
    await last.scrollIntoViewIfNeeded();
    await last.getByRole('link').click({ trial: true });
    await context.close();
});

// docs/design/daylight.md "Width": 62 px is an iPhone's cut-out on its side.
test('on a phone on its side the bars reach the edges and nothing lies under the cut-out', async () => {
    const context = await browser.newContext({ viewport: { width: 874, height: 300 } });
    const page = await context.newPage();
    const cdp = await context.newCDPSession(page);
    await cdp.send('Emulation.setSafeAreaInsetsOverride', { insets: { left: 62, leftMax: 62, right: 62, rightMax: 62, bottom: 20, bottomMax: 20 } });
    await page.goto(url('home'), { waitUntil: 'load' });
    assert.match(await page.locator('meta[name="viewport"]').getAttribute('content'), /viewport-fit=cover/);

    const sides = (selector, inner = false) => page.locator(selector).first().evaluate((el, padding) => {
        const box = el.getBoundingClientRect();
        const style = getComputedStyle(el);
        const [left, right] = padding ? [parseFloat(style.paddingLeft), parseFloat(style.paddingRight)] : [0, 0];
        return [box.left + left, document.documentElement.clientWidth - box.right + right].map(Math.round);
    }, inner);
    for (const part of ['.site-header__inner', '.site-main', '.site-footer__inner']) {
        assert.deepEqual(await sides(part, true), [78, 78], part);
    }
    assert.equal(Math.round((await page.locator('.site-header__inner').boundingBox()).height), 64);
    assert.deepEqual(await sides('.site-nav'), [0, 0]);
    assert.deepEqual(await sides('.site-nav__item--primary'), [62, 662]);
    assert.deepEqual(await sides('.site-nav__toggle'), [662, 62]);

    await page.locator('.skip-link').focus();
    assert.equal((await sides('.skip-link'))[0], 70);

    await page.locator('.site-nav__toggle').click();
    assert.deepEqual(await sides('.site-nav__list'), [0, 0]);
    assert.deepEqual(await sides('.site-nav__list > li:visible'), [78, 78]);

    await page.setViewportSize({ width: 874, height: 900 });
    assert.equal(Math.round((await page.locator('.site-header__inner').boundingBox()).height), 76);
    await context.close();
});
