// Theme screenshot generator.
//
// Renders a set of pages once per theme by setting the `theme` cookie before
// navigation (the same cookie theme_controller.js writes), so the server renders
// the page fully consistently — including the theme switcher's selected entry.
// Permission-gated pages are covered too: prefix a page with a fixture persona
// from DefaultUsersStory and the tool logs in as that persona first via the
// test-only login route (src/Security/TestLoginAuthenticator.php), e.g.
// `player1@/teams/create`. Without this, a broken team-create form would never
// show up in the shots, because anonymous visitors never see it.
// Stores a full-page screenshot per theme and page, plus a composite grid
// image per theme when multiple pages are captured. Useful for quick visual QA
// of all themes after style changes.
//
// The app is mobile-first, so every run captures two viewport tiers, each into
// its own directory below the output dir with one composite per theme:
//   desktop  the xl step from assets/styles/utilities/_breakpoints.scss —
//            full row nav, container-xl classic layout
//   mobile   an emulated iPhone 14 (isMobile + hasTouch) — burger nav,
//            stacked table cards, and no hover-capable styles, because phones
//            cannot hover
//
// Run inside the playwright container (uses the compose-internal nginx host):
//   docker compose exec playwright node tests/e2e/tools/theme-shots.mjs
//
// Options (environment variables — pass them into the container with
// `docker compose exec -e NAME=value`):
//   THEME_SHOTS_BASE      base URL (default: http://nginx)
//   THEME_SHOTS_PATHS     comma-separated pages to capture, optionally
//                         persona-prefixed (default: public pages + gated pages)
//   THEME_SHOTS_URL       capture a single full URL instead (overrides BASE/PATHS)
//   THEME_SHOTS_DIR       output directory (default: var/theme-shots)
//   THEME_SHOTS_VIEWPORTS comma-separated tiers to capture (default: desktop,mobile)
//   THEME_SHOTS_WIDTH     desktop viewport width (default: the xl step)
//   THEME_SHOTS_HEIGHT    desktop viewport height (default: 900)
//
// Keep the theme list in sync with src/Enum/ThemeEnum.php.

import { mkdir, readFile } from 'node:fs/promises';
import { chromium, devices } from '@playwright/test';

const themes = ['skyblue', 'snow', 'white', 'eggshell', 'cream', 'simple-orange', 'fabulous', 'blossom', 'daylight', 'dark', '42', '6x7'];
const base = process.env.THEME_SHOTS_BASE ?? 'http://nginx';
const outDir = process.env.THEME_SHOTS_DIR ?? 'var/theme-shots';

// Tier widths stay coupled to the design system: `md` is the mobile/desktop
// boundary (iPad portrait counts as desktop) and `xl` defines the desktop
// tier. Only the mixin NAMES in _breakpoints.scss are API, so this extraction
// is best-effort: if the file format ever changes, the tool warns loudly and
// falls back to the built-in defaults instead of breaking.
const steps = {};
try {
    const breakpoints = await readFile('assets/styles/utilities/_breakpoints.scss', 'utf8');
    for (const step of ['md', 'xl']) {
        const match = breakpoints.match(new RegExp(`@mixin\\s+${step}\\s*{\\s*@media\\s*\\(width\\s*>=\\s*(\\d+)px\\)`));
        if (match) steps[step] = Number(match[1]);
    }
} catch {
    // unreadable or moved — the defaults below apply
}
if (!steps.md || !steps.xl) {
    console.warn('could not extract the md/xl steps from assets/styles/utilities/_breakpoints.scss — using 768/1280; verify the tiers still hit their breakpoint ranges');
    steps.md ??= 768;
    steps.xl ??= 1280;
}

const desktopWidth = Number(process.env.THEME_SHOTS_WIDTH ?? steps.xl);
const desktopHeight = Number(process.env.THEME_SHOTS_HEIGHT ?? 900);
if (desktopWidth < steps.md) {
    throw new Error(`desktop tier width ${desktopWidth}px is below the md step (${steps.md}px) — it would shoot the mobile layout; use a width >= md`);
}

const mobileDescriptor = devices['iPhone 14'];
if (!mobileDescriptor || !mobileDescriptor.isMobile || !mobileDescriptor.hasTouch) {
    throw new Error('the "iPhone 14" device descriptor is unavailable or unsuitable — pick another phone descriptor');
}
if (mobileDescriptor.viewport.width >= steps.md) {
    throw new Error(`mobile tier width ${mobileDescriptor.viewport.width}px is not below the md step (${steps.md}px) — it would shoot the desktop layout`);
}

// The tiers of one run. The mobile tier keeps the descriptor's viewport but
// overrides deviceScaleFactor: DPR 1 matches the desktop tier, keeps the tall
// full-page phone shots at a third of the descriptor's pixel count, and shows
// text at exactly CSS-pixel scale when reviewed at 100%.
const tiers = (process.env.THEME_SHOTS_VIEWPORTS ?? 'desktop,mobile')
    .split(',')
    .map((name) => name.trim())
    .filter(Boolean)
    .map((name) => {
        switch (name) {
            case 'desktop':
                return { dir: 'desktop', context: { viewport: { width: desktopWidth, height: desktopHeight } } };
            case 'mobile':
                return { dir: 'mobile', context: { ...mobileDescriptor, deviceScaleFactor: 1 } };
            default:
                throw new Error(`unknown viewport tier "${name}" — use desktop and/or mobile`);
        }
    });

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
    '/seasons',
    '/users',
    'player1@/messages',
    'player1@/messages/*/show',
    'player1@/teams/create',
    'referee1@/matches/create',
    'admin1@/servers',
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

        // Gated lists (e.g. `player1@/messages/*/show`) only link their
        // details for the persona that owns them, so discover as that persona.
        if (page.persona) {
            await discoveryPage.goto(`${base}/login/test/${page.persona}`);
        }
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
// must never leak between them — a "player1" shot must not show admin controls,
// and public pages must stay truly anonymous.
const groups = new Map();
for (const page of pages) {
    const key = page.persona ?? '';
    groups.set(key, [...(groups.get(key) ?? []), page]);
}

const compositeContext = await browser.newContext();

for (const tier of tiers) {
    const tierDir = `${outDir}/${tier.dir}`;
    await mkdir(tierDir, { recursive: true });
    // Composites show shots near 1:1: desktop keeps the familiar 1600px grid
    // (cells downscale the 1280px shots), mobile pairs ~410px cells with the
    // 390px shots. Overview cells cap the displayed page height — long
    // fixture pages (the users list at phone width is ~40k CSS px) would
    // otherwise turn the grid into an unusable strip. Every theme grid also
    // contains short pages whose full footers still show, and the uncropped
    // full-page shots sit next to each composite.
    const compositeWidth = tier.dir === 'desktop' ? 1600 : 840;
    const cellCap = tier.dir === 'desktop' ? 4000 : 2500;

    for (const theme of themes) {
        const shots = [];

        for (const [persona, groupPages] of groups) {
            const context = await browser.newContext(tier.context);
            await context.addCookies(groupPages.map(({ url }) => ({ name: 'theme', value: theme, url, sameSite: 'Lax' })));

            const page = await context.newPage();

            if (persona) {
                await page.goto(`${base}/login/test/${persona}`);
                // The layout greeting proves that the login worked. Wait for
                // "attached", not "visible": on the mobile tier the nav — and
                // with it .nav__user — is hidden behind the burger toggle.
                // Keep capturing anyway so the shot shows the failure state.
                let greeted = false;
                try {
                    await page.locator('.nav__user').filter({ hasText: `Hello ${persona}!` }).waitFor({ state: 'attached', timeout: 5000 });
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
                const file = `${tierDir}/theme_${theme}_${label}.png`;
                // fullPage: a viewport crop would hide everything below the
                // fold — especially the long stacked pages on mobile.
                await page.screenshot({ path: file, fullPage: true });
                shots.push({ file, label });
            }

            await context.close();
        }

        if (shots.length > 1) {
            const cells = await Promise.all(
                shots.map(async ({ file, label }) => {
                    const b64 = (await readFile(file)).toString('base64');
                    return `<div class="cell"><h3>${label}</h3><div class="frame"><img src="data:image/png;base64,${b64}"></div></div>`;
                }),
            );
            const html = `<html><body style="margin:0;background:#888;font-family:sans-serif">
              <p style="margin:0;padding:4px 8px;color:#eee;font-size:13px">cells show the top ${cellCap}px; full pages: the theme_* shots next to this composite</p>
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;padding:8px">${cells.join('')}</div>
              <style>.frame{max-height:${cellCap}px;overflow:hidden}img{width:100%;display:block;border:1px solid #333}h3{margin:2px}</style></body></html>`;
            const comp = await compositeContext.newPage();
            await comp.setViewportSize({ width: compositeWidth, height: 1250 });
            await comp.setContent(html);
            await comp.screenshot({ path: `${tierDir}/composite_${theme}.png`, fullPage: true });
            await comp.close();
        }

        console.log('captured', theme, tier.dir);
    }
}

await compositeContext.close();
await browser.close();
