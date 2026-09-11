// Theme screenshot generator.
//
// Renders one or more pages once per theme by setting the `theme` cookie before
// navigation (the same cookie theme_controller.js writes), so the server renders
// the page fully consistently — including the theme switcher's selected entry.
// Stores a screenshot per theme and page, plus a composite grid image per theme
// when multiple pages are captured. Useful for quick visual QA of all themes
// after style changes.
//
// Run inside the playwright container (uses the compose-internal nginx host):
//   docker compose exec playwright node tests/e2e/tools/theme-shots.mjs
//
// Options (environment variables):
//   THEME_SHOTS_BASE   base URL (default: http://nginx)
//   THEME_SHOTS_PATHS  comma-separated paths to capture (default: /news,/teams,/matches,/users)
//   THEME_SHOTS_URL    capture a single full URL instead (overrides BASE/PATHS)
//   THEME_SHOTS_DIR    output directory (default: var/theme-shots)
//   THEME_SHOTS_WIDTH  viewport width (default: 1280)
//   THEME_SHOTS_HEIGHT viewport height (default: 900)
//
// Keep the theme list in sync with src/Enum/ThemeEnum.php.

import { mkdir, readFile } from 'node:fs/promises';
import { chromium } from '@playwright/test';

const themes = ['skyblue', 'snow', 'white', 'eggshell', 'cream', 'simple-orange', 'fabulous', 'blossom', 'dark', '42', '6x7'];
const base = process.env.THEME_SHOTS_BASE ?? 'http://nginx';
const outDir = process.env.THEME_SHOTS_DIR ?? 'var/theme-shots';

const urls = process.env.THEME_SHOTS_URL
    ? [{ label: 'page', url: process.env.THEME_SHOTS_URL }]
    : (process.env.THEME_SHOTS_PATHS ?? '/news,/teams,/matches,/users')
          .split(',')
          .map((p) => p.trim())
          .filter(Boolean)
          .map((p) => ({ label: p.replaceAll('/', '-').replace(/^-/, '') || 'home', url: `${base}${p}` }));

await mkdir(outDir, { recursive: true });

const browser = await chromium.launch();
const context = await browser.newContext({
    viewport: {
        width: Number(process.env.THEME_SHOTS_WIDTH ?? 1280),
        height: Number(process.env.THEME_SHOTS_HEIGHT ?? 900),
    },
});
const page = await context.newPage();

for (const theme of themes) {
    await context.clearCookies({ name: 'theme' });
    await context.addCookies(urls.map(({ url }) => ({ name: 'theme', value: theme, url, sameSite: 'Lax' })));

    const shots = [];
    for (const { label, url } of urls) {
        await page.goto(url, { waitUntil: 'networkidle' });
        const file = `${outDir}/theme_${theme}_${label}.png`;
        await page.screenshot({ path: file });
        shots.push({ file, label });
    }

    if (shots.length > 1) {
        const cells = await Promise.all(
            shots.map(async ({ file, label }) => {
                const b64 = (await readFile(file)).toString('base64');
                return `<div><h3>${label}</h3><img src="data:image/png;base64,${b64}"></div>`;
            }),
        );
        const html = `<html><body style="margin:0;background:#888;font-family:sans-serif">
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;padding:8px">${cells.join('')}</div>
          <style>img{width:100%;display:block;border:1px solid #333}h3{margin:2px}</style></body></html>`;
        const comp = await context.newPage();
        await comp.setViewportSize({ width: 1600, height: 1250 });
        await comp.setContent(html);
        await comp.screenshot({ path: `${outDir}/composite_${theme}.png`, fullPage: true });
        await comp.close();
    }

    console.log('captured', theme);
}

await browser.close();
