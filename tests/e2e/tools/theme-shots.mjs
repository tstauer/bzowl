// Theme screenshot generator.
//
// Renders a page once per theme (by toggling the `data-theme` attribute the same
// way theme_controller.js does) and stores a full-page screenshot per theme.
// Useful for quick visual QA of all themes after style changes.
//
// Run inside the playwright container (uses the compose-internal nginx host):
//   docker compose exec playwright node tests/e2e/tools/theme-shots.mjs
//
// Options (environment variables):
//   THEME_SHOTS_URL  page to capture (default: http://nginx/news)
//   THEME_SHOTS_DIR  output directory (default: var/theme-shots)
//
// Keep the theme list in sync with src/Enum/ThemeEnum.php.

import { mkdir } from 'node:fs/promises';
import { chromium } from '@playwright/test';

const themes = ['skyblue', 'snow', 'white', 'eggshell', 'simple-orange', 'fabulous', 'dark', '42', '6x7'];
const url = process.env.THEME_SHOTS_URL ?? 'http://nginx/news';
const outDir = process.env.THEME_SHOTS_DIR ?? 'var/theme-shots';

await mkdir(outDir, { recursive: true });

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
await page.goto(url, { waitUntil: 'networkidle' });

for (const theme of themes) {
    await page.evaluate((t) => document.documentElement.setAttribute('data-theme', t), theme);
    await page.waitForTimeout(300);
    await page.screenshot({ path: `${outDir}/theme_${theme}.png`, fullPage: true });
    console.log('captured', theme);
}

await browser.close();
