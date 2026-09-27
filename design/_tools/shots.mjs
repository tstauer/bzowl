// Renders every design-system mockup page at phone and desktop size.
//
//   docker compose exec -T playwright node design/_tools/shots.mjs [system ...]
//
// Output: design/<system>/shots/{mobile,desktop}/<page>.png, plus
// mobile/menu-open.png when the system collapses its navigation.

import { readdir, mkdir, readFile } from 'node:fs/promises';
import { createServer } from 'node:http';
import { extname, join, normalize } from 'node:path';
import { chromium, devices } from '@playwright/test';

const root = new URL('..', import.meta.url).pathname;
const all = ['daylight'];
const systems = process.argv.slice(2).length ? process.argv.slice(2) : all;

const tiers = [
    { dir: 'mobile', context: { ...devices['iPhone 14'], deviceScaleFactor: 2 } },
    { dir: 'desktop', context: { viewport: { width: 1280, height: 900 }, deviceScaleFactor: 1 } },
];

// Serve over HTTP: CSS masks (legacy icons) are CORS fetches, which Chrome
// blocks for file:// pages. Same-origin HTTP also mirrors the real app.
const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml',
    '.png': 'image/png', '.woff2': 'font/woff2' };
const server = createServer(async (req, res) => {
    const path = normalize(decodeURIComponent(new URL(req.url, 'http://x').pathname)).replace(/^(\.\.[/\\])+/, '');
    try {
        const body = await readFile(join(root, path));
        res.writeHead(200, { 'content-type': types[extname(path)] ?? 'application/octet-stream' });
        res.end(body);
    } catch {
        res.writeHead(404).end();
    }
});
await new Promise((resolve) => server.listen(8123, '127.0.0.1', resolve));
const origin = 'http://127.0.0.1:8123/';

const browser = await chromium.launch();
for (const system of systems) {
    const pagesDir = `${root}${system}/pages`;
    const pagesUrl = `${origin}${system}/pages`;
    const files = (await readdir(pagesDir)).filter((f) => f.endsWith('.html'));
    for (const tier of tiers) {
        const out = `${root}${system}/shots/${tier.dir}`;
        await mkdir(out, { recursive: true });
        const context = await browser.newContext(tier.context);
        const page = await context.newPage();
        for (const file of [...files, '../index.html']) {
            const name = file === '../index.html' ? 'specimen' : file.replace('.html', '');
            await page.goto(`${pagesUrl}/${file}`, { waitUntil: 'load' });
            await page.evaluate(() => document.fonts.ready);
            // A full-page shot would paint bottom-fixed bars (tab bar) in the
            // middle of the page: pin them to the document end instead.
            await page.evaluate(() => {
                for (const el of document.querySelectorAll('body *')) {
                    const style = getComputedStyle(el);
                    if (style.position === 'fixed' && style.bottom === '0px') {
                        document.body.style.position = 'relative';
                        el.style.position = 'absolute';
                    }
                }
            });
            await page.screenshot({ path: `${out}/${name}.png`, fullPage: true });
        }
        if (tier.dir === 'mobile') {
            await page.goto(`${pagesUrl}/teams.html`, { waitUntil: 'load' });
            await page.evaluate(() => document.fonts.ready);
            const toggle = page.locator('.site-nav__toggle');
            if (await toggle.isVisible()) {
                await toggle.click();
                await page.waitForTimeout(350);
                await page.screenshot({ path: `${out}/menu-open.png` });
            }
            // Keyboard focus proof: tab to the first focusable element after the skip link.
            await page.goto(`${pagesUrl}/teams.html`, { waitUntil: 'load' });
            await page.keyboard.press('Tab');
            await page.keyboard.press('Tab');
            await page.screenshot({ path: `${out}/focus.png` });
        }
        // The overflow panel ("More"): bottom sheet on phones, dropdown on desktop.
        await page.goto(`${pagesUrl}/teams.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        if (await page.locator('.site-nav__more').isVisible()) {
            await page.locator('.site-nav__more').click();
            await page.waitForTimeout(250);
            await page.screenshot({ path: `${out}/more-open.png` });
        }
        await context.close();
        console.log(`captured ${system} ${tier.dir}`);
    }
}
await browser.close();
server.close();
