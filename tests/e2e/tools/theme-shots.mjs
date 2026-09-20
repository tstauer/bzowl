// Theme screenshot generator.
//
// Renders a set of pages once per theme by setting the `theme` cookie before
// navigation (the same cookie theme_controller.js writes), so the server renders
// the page fully consistently — including the theme switcher's selected entry.
// Permission-gated pages are covered too: prefix a page with a fixture persona
// from DefaultUsersStory and the tool logs in as that persona first via the
// test-only login route (src/Security/TestLoginAuthenticator.php), e.g.
// `player@/teams/create`. Without this, a broken team-create form would never
// show up in the shots, because anonymous visitors never see it.
// Stores a screenshot per theme and page, plus a composite grid image per theme
// when multiple pages are captured. Useful for quick visual QA of all themes
// after style changes.
//
// Run inside the playwright container (uses the compose-internal nginx host):
//   docker compose exec playwright node tests/e2e/tools/theme-shots.mjs
//
// Options (environment variables):
//   THEME_SHOTS_BASE   base URL (default: http://nginx)
//   THEME_SHOTS_PATHS  comma-separated pages to capture, optionally
//                      persona-prefixed (default: public pages + gated pages)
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
const viewport = {
    width: Number(process.env.THEME_SHOTS_WIDTH ?? 1280),
    height: Number(process.env.THEME_SHOTS_HEIGHT ?? 900),
};

// Anonymous pages first (their labels keep the historical naming so existing
// shots stay comparable), then one group per persona so gated areas appear in
// every theme.
//
// A `*` segment is a wildcard: the tool loads the page before the wildcard
// (e.g. `/matches` for `/matches/*/show`) and shoots the first link that
// matches the pattern. Fixture ids change with every db-reset, so detail
// pages like the match view must be discovered, never hardcoded.
const defaultPaths = [
    '/news',
    '/teams',
    '/matches',
    '/matches/*/show',
    '/users',
    'player@/messages',
    'player@/teams/create',
    'referee@/matches/create',
    'admin@/servers',
];

const pages = process.env.THEME_SHOTS_URL
    ? [{ label: 'page', url: process.env.THEME_SHOTS_URL, persona: null }]
    : (process.env.THEME_SHOTS_PATHS ?? defaultPaths.join(','))
          .split(',')
          .map((p) => p.trim())
          .filter(Boolean)
          .map((entry) => {
              const at = entry.indexOf('@');
              const persona = at === -1 ? null : entry.slice(0, at);
              const path = persona ? entry.slice(at + 1) : entry;
              const label = (path.includes('*') ? path.replace('/*', '') : path)
                  .replaceAll('/', '-')
                  .replace(/^-/, '') || 'home';
              return {
                  label: persona ? `${label}_${persona}` : label,
                  url: `${base}${path}`,
                  persona,
              };
          });

await mkdir(outDir, { recursive: true });

const browser = await chromium.launch();

// Resolve wildcard pages once, before the theme loop: the discovered id is
// fixture data, not theme state, so every theme reuses the same URL.
const escapeRegex = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
const wildcards = pages.filter((page) => page.url.includes('*'));
if (wildcards.length > 0) {
    const discoveryContext = await browser.newContext();
    const discoveryPage = await discoveryContext.newPage();
    for (const page of wildcards) {
        const [prefix, suffix] = page.url.split('*');
        const pattern = `^${escapeRegex(prefix.slice(base.length))}[^/]+${escapeRegex(suffix)}$`;

        await discoveryPage.goto(prefix, { waitUntil: 'networkidle' });
        const href = await discoveryPage.evaluate((source) => {
            const regex = new RegExp(source);
            for (const anchor of document.querySelectorAll('a[href]')) {
                const href = anchor.getAttribute('href');
                if (href && regex.test(href)) {
                    return href;
                }
            }
            return null;
        }, pattern);

        if (href) {
            page.url = `${base}${href}`;
        } else {
            console.error(`no link matches ${pattern} on ${prefix} — skipping that page`);
            pages.splice(pages.indexOf(page), 1);
        }
    }
    await discoveryContext.close();
}

// Anonymous pages and every persona run in separate contexts: session state
// must never leak between them — a "player" shot must not show admin controls,
// and public pages must stay truly anonymous.
const groups = new Map();
for (const page of pages) {
    const key = page.persona ?? '';
    groups.set(key, [...(groups.get(key) ?? []), page]);
}

const compositeContext = await browser.newContext();

for (const theme of themes) {
    const shots = [];

    for (const [persona, groupPages] of groups) {
        const context = await browser.newContext({ viewport });
        await context.addCookies(groupPages.map(({ url }) => ({ name: 'theme', value: theme, url, sameSite: 'Lax' })));

        const page = await context.newPage();

        if (persona) {
            await page.goto(`${base}/login/test/${persona}`);
            // The layout greeting is the visible proof that the login worked;
            // keep capturing anyway so the shot shows the failure state.
            let greeted = false;
            try {
                await page.locator('.nav__user').filter({ hasText: `Hello ${persona}!` }).waitFor({ timeout: 5000 });
                greeted = true;
            } catch {
                greeted = false;
            }
            if (!greeted) {
                console.error(`theme ${theme}: login as "${persona}" failed — check APP_TEST_LOGIN and the fixture personas`);
            }
        }

        for (const { label, url } of groupPages) {
            await page.goto(url, { waitUntil: 'networkidle' });
            const file = `${outDir}/theme_${theme}_${label}.png`;
            await page.screenshot({ path: file });
            shots.push({ file, label });
        }

        await context.close();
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
        const comp = await compositeContext.newPage();
        await comp.setViewportSize({ width: 1600, height: 1250 });
        await comp.setContent(html);
        await comp.screenshot({ path: `${outDir}/composite_${theme}.png`, fullPage: true });
        await comp.close();
    }

    console.log('captured', theme);
}

await compositeContext.close();
await browser.close();
