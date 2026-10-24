// Renders every design-system mockup page at phone and desktop size.
//
//   docker compose exec -T playwright node design/_tools/shots.mjs [system ...]
//
// Output: design/<system>/shots/{mobile,desktop}/<page>.png, plus
// mobile/menu-open.png when the system collapses its navigation,
// mobile/<page>-320.png at 320 px wide, and shots/axe.json with the axe-core
// results and any horizontal overflow per page.

import { readdir, mkdir, readFile, writeFile } from 'node:fs/promises';
import { createServer } from 'node:http';
import { createRequire } from 'node:module';
import { extname, join, normalize } from 'node:path';
import { chromium, devices } from '@playwright/test';

const require = createRequire(import.meta.url);
let axeSource = null;
try {
    axeSource = await readFile(require.resolve('axe-core/axe.min.js'), 'utf8');
} catch {
    console.log('axe-core not found: skipping the accessibility check');
}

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

// A full-page shot would paint bottom-fixed bars (tab bar) in the middle of
// the page: pin them to the document end instead.
async function pinFixedBars(page) {
    await page.evaluate(() => {
        for (const el of document.querySelectorAll('body *')) {
            const style = getComputedStyle(el);
            if (style.position === 'fixed' && style.bottom === '0px') {
                document.body.style.position = 'relative';
                el.style.position = 'absolute';
            }
        }
    });
}

const browser = await chromium.launch();
for (const system of systems) {
    const pagesDir = `${root}${system}/pages`;
    const pagesUrl = `${origin}${system}/pages`;
    const files = (await readdir(pagesDir)).filter((f) => f.endsWith('.html'));
    const axe = {};
    const overflow = {};
    for (const tier of tiers) {
        const out = `${root}${system}/shots/${tier.dir}`;
        await mkdir(out, { recursive: true });
        const context = await browser.newContext(tier.context);
        const page = await context.newPage();
        for (const file of [...files, '../index.html']) {
            const name = file === '../index.html' ? 'specimen' : file.replace('.html', '');
            await page.goto(`${pagesUrl}/${file}`, { waitUntil: 'load' });
            await page.evaluate(() => document.fonts.ready);
            overflow[`${tier.dir}/${name}`] = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
            if (axeSource) {
                await page.addScriptTag({ content: axeSource });
                axe[`${tier.dir}/${name}`] = await page.evaluate(async () => {
                    const r = await window.axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa', 'best-practice'] });
                    return r.violations.map((v) => ({ id: v.id, impact: v.impact, nodes: v.nodes.length, target: v.nodes[0]?.target }));
                });
            }
            await pinFixedBars(page);
            await page.screenshot({ path: `${out}/${name}.png`, fullPage: true });
        }
        if (tier.dir === 'mobile') {
            // The narrowest phone. No device emulation: with isMobile the layout
            // viewport grows to fit the content, which would hide an overflow.
            const narrow = await browser.newContext({ viewport: { width: 320, height: 640 }, deviceScaleFactor: 2 });
            const p320 = await narrow.newPage();
            for (const file of files) {
                const name = file.replace('.html', '');
                await p320.goto(`${pagesUrl}/${file}`, { waitUntil: 'load' });
                await p320.evaluate(() => document.fonts.ready);
                overflow[`320/${name}`] = await p320.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
                await pinFixedBars(p320);
                await p320.screenshot({ path: `${out}/${name}-320.png`, fullPage: true });
            }
            await narrow.close();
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
    await writeFile(`${root}${system}/shots/axe.json`, JSON.stringify({ axe, overflow }, null, 2));
    const violations = Object.entries(axe).filter(([, v]) => v.length);
    const wide = Object.entries(overflow).filter(([, v]) => v > 0);
    console.log(`${system} axe: ${violations.length ? violations.map(([k, v]) => `${k}: ${v.map((x) => x.id).join(', ')}`).join(' | ') : '0 violations'}`);
    console.log(`${system} horizontal overflow: ${wide.length ? wide.map(([k, v]) => `${k} +${v}px`).join(', ') : 'none'}`);
}
await browser.close();
server.close();
