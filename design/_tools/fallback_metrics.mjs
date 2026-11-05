// Measures the Verdana stand-in for Atkinson Hyperlegible Next ("Atkinson
// Hyperlegible Next Fallback" in daylight/css/system.css): size-adjust per
// weight from the text of every reference page, and the line metrics that
// give the web font's baseline and line height. Run it again when the web
// font or the pages change a lot. Verdana may not be committed, so copy it
// from a Mac (or Windows) into var/fonts/ first; build the reference, then:
//
//   mkdir -p var/fonts && cp /System/Library/Fonts/Supplemental/Verdana*.ttf var/fonts/
//   docker compose run --rm --no-deps -T playwright sh -c \
//     'mkdir -p ~/.fonts && cp var/fonts/* ~/.fonts/ && fc-cache -f && node design/_tools/fallback_metrics.mjs'

import { createServer } from 'node:http';
import { readFile, readdir } from 'node:fs/promises';
import { extname, join, normalize } from 'node:path';
import { chromium } from '@playwright/test';

const root = new URL('..', import.meta.url).pathname;
const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2' };
const port = 8177;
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
await new Promise((resolve) => server.listen(port, '127.0.0.1', resolve));
const browser = await chromium.launch();
const page = await browser.newPage();
const pages = (await readdir(join(root, 'daylight/pages'))).filter((f) => f.endsWith('.html') && !f.startsWith('mockup-'));

await page.goto(`http://127.0.0.1:${port}/daylight/pages/${pages[0]}`, { waitUntil: 'load' });
const installed = await page.evaluate(() => {
    const c = document.createElement('canvas').getContext('2d');
    const w = (font) => { c.font = font; return c.measureText('Verdana is wide 0123').width; };
    return w('100px Verdana, monospace') !== w('100px monospace');
});
if (!installed) {
    console.error('Verdana is not installed in this browser; see the comment at the top.');
    await browser.close(); server.close(); process.exit(1);
}

// Width of every text node set in the body font, in Atkinson and in Verdana,
// split as the browser picks Verdana's faces: up to 549 regular, from 550 bold.
const sums = {};
for (const file of pages) {
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}`, { waitUntil: 'load' });
    const part = await page.evaluate(async () => {
        for (const s of ['normal 400', 'italic 400', 'normal 700', 'italic 700']) await document.fonts.load(`${s} 16px "Atkinson Hyperlegible Next"`);
        const c = document.createElement('canvas').getContext('2d');
        const out = {};
        const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        for (let n = walk.nextNode(); n; n = walk.nextNode()) {
            const text = n.data.replace(/\s+/g, ' ').trim();
            if (!text) continue;
            const cs = getComputedStyle(n.parentElement);
            if (!cs.fontFamily.startsWith('"Atkinson Hyperlegible Next"')) continue;
            const weight = Number(cs.fontWeight);
            const key = weight >= 550 ? 'bold' : 'regular';
            c.font = `${cs.fontStyle} ${weight} 100px "Atkinson Hyperlegible Next"`;
            const web = c.measureText(text).width;
            c.font = `${cs.fontStyle} ${weight} 100px Verdana`;
            const verdana = c.measureText(text).width;
            out[key] ??= { web: 0, verdana: 0, chars: 0 };
            out[key].web += web; out[key].verdana += verdana; out[key].chars += text.length;
        }
        return out;
    });
    for (const [key, x] of Object.entries(part)) {
        sums[key] ??= { web: 0, verdana: 0, chars: 0 };
        sums[key].web += x.web; sums[key].verdana += x.verdana; sums[key].chars += x.chars;
    }
}

// Line metrics as the browser uses them, in em.
const lines = await page.evaluate(() => {
    const c = document.createElement('canvas').getContext('2d');
    c.font = '400 100px "Atkinson Hyperlegible Next"';
    const m = c.measureText('H');
    return { ascent: m.fontBoundingBoxAscent / 100, descent: m.fontBoundingBoxDescent / 100 };
});

console.log(`Atkinson Hyperlegible Next: ascent ${lines.ascent}, descent ${lines.descent}\n`);
for (const key of ['regular', 'bold']) {
    const x = sums[key];
    const size = x.web / x.verdana;
    const pct = (v) => `${(v * 100).toFixed(1)}%`;
    console.log(`${key} (${x.chars} characters): size-adjust: ${pct(size)}; ascent-override: ${pct(lines.ascent / size)}; `
        + `descent-override: ${pct(lines.descent / size)}; line-gap-override: 0%;`);
}
await browser.close();
server.close();
