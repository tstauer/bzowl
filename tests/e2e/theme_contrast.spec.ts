import { test, expect, type Locator, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { loginAs } from './helpers/auth';
import { previousSeason } from './helpers/season';

// Readability contract for the themes: text must keep enough contrast to be
// readable, in every theme, on every key surface. axe-core runs the WCAG
// color-contrast rule so "unlesbar" becomes a red test instead of something
// nobody notices until eleven theme screenshots are reviewed by hand.
//
// Keep the theme list in sync with src/Enum/ThemeEnum.php.
const themes = ['skyblue', 'snow', 'white', 'eggshell', 'cream', 'simple-orange', 'fabulous', 'blossom', 'daylight', 'dark', '42', '6x7'];

// One representative surface per layout family: CMS page, dense table, form,
// messaging, match detail. Gated pages log in as a fixture persona first —
// forms and admin controls are exactly where themes tend to break readability.
const surfaces: Array<{ label: string; path: string; persona?: string; follow?: string }> = [
    { label: 'home', path: '/' },
    { label: 'users', path: '/users' },
    // The heading, the count and its link on the page band.
    { label: 'users-search', path: '/users?q=e&show=without' },
    // The search on the page band, open, and a year with its months.
    { label: 'matches-search', path: '/matches?team=e&when=2026' },
    // Folder tabs with neutral counts.
    { label: 'teams', path: '/teams' },
    { label: 'team-create', path: '/teams/create', persona: 'player1' },
    // Choice cards and the color choices, each with one checked.
    { label: 'match-create', path: '/matches/create', persona: 'referee1' },
    { label: 'messages', path: '/messages', persona: 'player1' },
    // Tick boxes with a text each.
    { label: 'email-notifications', path: '/email-notifications', persona: 'player1' },
    // The match detail page is the densest styled surface in the app (summary
    // card, ranked results, rating column). Its id depends on fixture data, so
    // every theme follows the first match link (the linked timestamp) from the
    // match list — the /matches/ prefix keeps team-show links out of the selector.
    // A match of the demo data: the newest may be another test's, gone a moment later.
    { label: 'match-show', path: '/matches', follow: '.match-table tbody:has(a:text-is("Win Team A")) a[href*="/matches/"][href$="/show"]' },
    // Headings and sentences on the page band, facts, figures and tables on surfaces.
    { label: 'team-show', path: '/teams', follow: '.table--ranking .col-name a:text-is("Captain Team")' },
    { label: 'player-show', path: '/users', persona: 'captain1', follow: 'main th a[href^="/users/"]' },
    // The match list: date rows with labels, winner tiles, and the rating after
    // each match (rank image, number, change).
    { label: 'match-list', path: '/matches' },
    // Rankings: two tables with second lines, figures, and the season pager on the page band.
    { label: 'seasons', path: '/seasons' },
    { label: 'a season with matches', path: previousSeason() },
    // The league's own pages: the overview with its second lines, a text beside its preview, the footer's links.
    { label: 'pages', path: '/pages', persona: 'admin1' },
    { label: 'maps', path: '/matches/maps', persona: 'referee1' },
    { label: 'page-edit', path: '/pages/edit/Rules/', persona: 'admin1' },
];

// The record pie's colours per theme (--outcome-won, --outcome-drawn,
// --outcome-lost): approved 2026-10-24 for 3:1 on the card and for staying
// apart under colour vision deficiency (docs/design/daylight.md, "Record pie").
const outcomeColours: Record<string, [string, string, string]> = {
    'daylight': ['#137a3a', '#8a8fa8', '#8e2c74'],
    'snow': ['#15803d', '#8b93a1', '#86198f'],
    'white': ['#15803d', '#8b93a1', '#86198f'],
    'skyblue': ['#15803d', '#8b93a1', '#86198f'],
    'dark': ['#4ade80', '#7f8794', '#f0abfc'],
    'eggshell': ['#18794e', '#8b93a1', '#86198f'],
    'cream': ['#1d7a45', '#868e9b', '#86198f'],
    'simple-orange': ['#15803d', '#8b93a1', '#86198f'],
    'fabulous': ['#137a3a', '#8a8fa8', '#8e2c74'],
    'blossom': ['#2f7a4f', '#9a8a95', '#4c3a8c'],
    '42': ['#15803d', '#8b93a1', '#86198f'],
    '6x7': ['#15803d', '#8b93a1', '#86198f'],
};

// The warning symbol of a failed send (components/_send-lines.scss): amber in
// every theme, in the theme's own amber where it has one, a light amber where
// the theme is dark (the user, 2026-11-14). Others take Daylight's #8a5a00.
const warningColours: Record<string, string> = {
    'cream': '#a05e2c',
    'dark': '#f5b544',
};

// WCAG relative luminance contrast of two CSS rgb() colours.
const contrast = (a: string, b: string): number => {
    const luminance = (rgb: string): number => {
        const [r, g, bl] = (rgb.match(/[\d.]+/g) ?? []).slice(0, 3).map((c) => {
            const v = Number(c) / 255;
            return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
        });
        return 0.2126 * r + 0.7152 * g + 0.0722 * bl;
    };
    const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
};

const hexToRgb = (hex: string): string => {
    const n = parseInt(hex.slice(1), 16);
    return `rgb(${n >> 16}, ${(n >> 8) & 255}, ${n & 255})`;
};

// axe-core is injected as a page script, which the strict CSP would otherwise
// block; the test browser context opts out (the app's own policy is untouched).
test.use({ bypassCSP: true });

// Report the offending elements right in the assertion message.
const expectReadable = (results: Awaited<ReturnType<AxeBuilder['analyze']>>): void => {
    const summary = results.violations
        .flatMap((violation) => violation.nodes.map((node) => `${violation.id}: ${node.target}`))
        .join('; ');
    expect(results.violations, summary).toEqual([]);
};

// The line around whatever the keyboard has reached: on the page, on a light
// surface (only where the page is dark), and in a field that has its own.
const focusColours: Record<string, string[]> = {
    'skyblue': ['#0369a1'],
    'snow': ['#0284c7'],
    'white': ['#0284c7'],
    'eggshell': ['#5f6f52'],
    'cream': ['#3e2f1c'],
    'simple-orange': ['#1a1a1a'],
    'fabulous': ['#6d28d9', '#8b5cf6'],
    'blossom': ['#78294f', '#422b40'],
    'daylight': ['#1f2c99', '#ffffff'],
    'dark': ['#38bdf8'],
    '42': ['#ffffff', '#333333'],
    '6x7': ['#4a9eff', '#0284c7'],
};

// Focuses one stop of the page after the other and reads its line. A wrapper
// may draw it for a control inside, e.g. the card around a radio button.
const focusLines = (page: Page): Promise<Array<{ kind: string; name: string; style: string; line: string; ground: string; cut: number }>> =>
    page.evaluate(() => {
        const pixel = document.createElement('canvas').getContext('2d')!;
        const painted = (colours: string[]): string => {
            for (const colour of ['white', ...colours]) {
                pixel.fillStyle = colour;
                pixel.fillRect(0, 0, 1, 1);
            }
            return `rgb(${[...pixel.getImageData(0, 0, 1, 1).data].slice(0, 3).join(', ')})`;
        };
        const stops = [...document.querySelectorAll<HTMLElement>('a[href], button, input, select, textarea, summary, [tabindex="0"]')]
            .filter((el) => !el.closest('.sf-toolbar') && !el.matches(':disabled') && el.checkVisibility({ visibilityProperty: true }));
        return stops.flatMap((el) => {
            el.focus({ focusVisible: true } as FocusOptions);
            if (document.activeElement !== el) {
                return [];
            }
            let ring: Element = el;
            while (getComputedStyle(ring).outlineStyle !== 'solid' && ring.parentElement) {
                ring = ring.parentElement;
            }
            const drawn = getComputedStyle(ring).outlineStyle === 'solid';
            const style = getComputedStyle(drawn ? ring : el);
            const under: string[] = [];
            for (let part: Element | null = parseFloat(style.outlineOffset) < 0 ? ring : ring.parentElement; part; part = part.parentElement) {
                under.unshift(getComputedStyle(part).backgroundColor);
            }
            const box = ring.getBoundingClientRect();
            if (style.position === 'fixed') {
                // It lies over the page, not on its parents: Daylight's menu button on the bottom bar.
                const below = document.elementsFromPoint(box.x + box.width / 2, box.y + box.height / 2).filter((part) => !el.contains(part) && !part.closest('.sf-toolbar'));
                under.push(...below.reverse().map((part) => getComputedStyle(part).backgroundColor));
            }
            // How far a box with hidden overflow cuts into the line.
            const reach = parseFloat(style.outlineOffset) + parseFloat(style.outlineWidth);
            let cut = 0;
            for (let part = ring.parentElement; part && part !== document.body; part = part.parentElement) {
                const { overflowX, overflowY } = getComputedStyle(part);
                const edge = part.getBoundingClientRect();
                if (/hidden|clip/.test(overflowX)) {
                    cut = Math.max(cut, edge.left - box.left + reach, box.right + reach - edge.right);
                }
                if (/hidden|clip/.test(overflowY)) {
                    cut = Math.max(cut, edge.top - box.top + reach, box.bottom + reach - edge.bottom);
                }
            }
            const place = el.closest('header, footer')?.tagName.toLowerCase() ?? 'main';
            const kind = el.matches('.btn') ? 'button' : el.matches('input, select, textarea') ? 'field' : el.matches('a') ? 'link' : 'other';
            return [{
                kind: `${place} ${kind}`,
                name: `${el.className || el.tagName} "${(el.textContent ?? '').trim().slice(0, 20)}"`,
                style: drawn ? 'solid' : style.outlineStyle,
                line: painted([style.outlineColor]),
                ground: painted(under),
                cut,
            }];
        });
    });

// The colours of every visible field, as painted: a frame is a share of the ink.
const fieldColours = (page: Page): Promise<Array<{ kind: string; name: string; frame: string; inside: string; arrow: string | null; typed: string; example: string | null }>> =>
    page.evaluate(() => {
        const pixel = document.createElement('canvas').getContext('2d')!;
        const painted = (colours: string[]): string => {
            for (const colour of ['white', ...colours]) {
                pixel.fillStyle = colour;
                pixel.fillRect(0, 0, 1, 1);
            }
            return `rgb(${[...pixel.getImageData(0, 0, 1, 1).data].slice(0, 3).join(', ')})`;
        };
        const kinds = ['form-input', 'form-select', 'form-textarea', 'ts-control'];
        return [...document.querySelectorAll('.form-input, .form-select, .form-textarea, .ts-control, .theme-switcher select')]
            .filter((el) => el.checkVisibility({ visibilityProperty: true, opacityProperty: true }) && el.getBoundingClientRect().width > 4)
            .map((el) => {
                const boxes: string[] = [];
                for (let part: Element | null = el; part; part = part.parentElement) {
                    boxes.unshift(getComputedStyle(part).backgroundColor);
                }
                const style = getComputedStyle(el);
                const stroke = style.backgroundImage.match(/stroke='%23([0-9a-f]{6})'/)?.[1];
                return {
                    kind: kinds.find((kind) => el.classList.contains(kind)) ?? 'theme-switcher',
                    name: el.id || el.className,
                    frame: painted([...boxes, style.borderTopColor]),
                    inside: painted(boxes),
                    arrow: stroke ? painted([`#${stroke}`]) : null,
                    typed: painted([...boxes, style.color]),
                    example: el.getAttribute('placeholder') ? painted([...boxes, getComputedStyle(el, '::placeholder').color]) : null,
                };
            });
    });

// How far apart two colours look (CIE Lab), also to eyes with a red-green
// deficiency: Machado et al. 2009, https://doi.org/10.1109/TVCG.2009.113
const eyesOf: Record<string, number[]> = {
    'full colour vision': [1, 0, 0, 0, 1, 0, 0, 0, 1],
    protanomaly: [0.385450, 0.769005, -0.154455, 0.100526, 0.829802, 0.069673, -0.007442, -0.022190, 1.029632],
    deuteranomaly: [0.498864, 0.674741, -0.173604, 0.205199, 0.754872, 0.039929, -0.011131, 0.030969, 0.980162],
};
const difference = (a: string, b: string, matrix: number[]): number => {
    const lab = (rgb: string): number[] => {
        const linear = (rgb.match(/[\d.]+/g) ?? []).slice(0, 3).map((c) => {
            const v = Number(c) / 255;
            return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
        });
        const [r, g, bl] = [0, 3, 6].map((row) => Math.min(1, Math.max(0, linear.reduce((sum, v, at) => sum + v * matrix[row + at], 0))));
        const [x, y, z] = [(0.4124 * r + 0.3576 * g + 0.1805 * bl) / 0.9505, 0.2126 * r + 0.7152 * g + 0.0722 * bl, (0.0193 * r + 0.1192 * g + 0.9505 * bl) / 1.089]
            .map((v) => (v > 0.008856 ? Math.cbrt(v) : 7.787 * v + 16 / 116));
        return [116 * y - 16, 500 * (x - y), 200 * (y - z)];
    };
    const other = lab(b);

    return Math.hypot(...lab(a).map((v, at) => v - other[at]));
};

const useTheme = (page: Page, theme: string): Promise<void> =>
    page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);

for (const theme of themes) {
    test.describe(`theme ${theme}`, () => {
        for (const surface of surfaces) {
            test(`keeps text readable on ${surface.label}${surface.persona ? ` (as ${surface.persona})` : ''}`, async ({ page }) => {
                await useTheme(page, theme);

                if (surface.persona) {
                    await loginAs(page, surface.persona);
                }

                await page.goto(surface.path, { waitUntil: 'networkidle' });

                if (surface.follow) {
                    await page.locator(surface.follow).first().click();
                    await page.waitForURL(/\/\d+\/show/);
                    await page.waitForLoadState('networkidle');
                }

                // The Symfony web debug toolbar ships with every dev page but is
                // upstream tooling, not app UI — its contrast is not ours to fix.
                const results = await new AxeBuilder({ page })
                    .exclude('.sf-toolbar')
                    .exclude('.sf-toolbarreset')
                    .withRules(['color-contrast'])
                    .analyze();

                expectReadable(results);
            });
        }

        // A dark page with white boxes (42, 6x7): the page's white headings are lost in a box.
        test('a heading in a box is readable', async ({ page }) => {
            await useTheme(page, theme);
            await loginAs(page, 'admin1');
            const readable = async (heading: Locator, box: string): Promise<void> => {
                const [ink, ground] = await heading.evaluate((el, of) => {
                    // As painted: a box can be a shade of the one around it.
                    const pixel = document.createElement('canvas').getContext('2d')!;
                    const painted = (colours: string[]): string => {
                        for (const colour of colours) {
                            pixel.fillStyle = colour;
                            pixel.fillRect(0, 0, 1, 1);
                        }
                        return `rgb(${[...pixel.getImageData(0, 0, 1, 1).data].slice(0, 3).join(', ')})`;
                    };
                    const boxes: string[] = [];
                    for (let part: Element | null = el.closest(of); part; part = part.parentElement) {
                        boxes.unshift(getComputedStyle(part).backgroundColor);
                    }
                    return [painted([getComputedStyle(el).color]), painted(boxes)];
                }, box);
                expect(contrast(ink, ground), `${box}: ${await heading.textContent()}`).toBeGreaterThanOrEqual(4.5);
            };

            await page.goto('/news');
            await page.locator('.news-entry__title a').first().click();
            await page.waitForURL(/\/news\/\d+$/);
            await readable(page.locator('h1.news-entry__title'), '.news-entry');
            await page.locator('.news-entry__text').evaluate((text) => text.insertAdjacentHTML('beforeend', '<h2>Rules</h2>'));
            await readable(page.locator('.news-entry__text h2').last(), '.news-entry');

            await page.goto('/teams/11/edit');
            await readable(page.locator('.members h2'), '.form-section');
            // A box in the box.
            await expect(page.locator('.preview')).toBeVisible();
            await page.locator('.preview').evaluate((box) => box.insertAdjacentHTML('beforeend', '<p class="preview-blocked"><span>A picture</span></p>'));
            for (const words of ['.preview__title', '.preview__note', '.preview-blocked']) {
                await readable(page.locator(words).last(), '.preview');
            }
            await page.locator('.preview__body:not([hidden])').evaluate((text) => text.insertAdjacentHTML('beforeend', '<h2>Rules</h2>'));
            await readable(page.locator('.preview__body h2').last(), '.preview__body');
        });

        // The line is all that tells a quote from the text around it.
        test('a quote has a visible line at its side', async ({ page }) => {
            await useTheme(page, theme);
            await page.goto('/news');
            await page.locator('.news-entry__text').first().evaluate((text) => {
                text.innerHTML = '<p>Before.</p><blockquote><p>One.</p><p>Two.</p></blockquote><p>After.</p>';
            });
            const quote = page.locator('.news-entry__text blockquote');
            await expect(quote).toHaveCSS('border-inline-start-width', '4px');
            await expect(quote).toHaveCSS('padding-inline-start', '16px');
            await expect(quote.locator('p').last()).toHaveCSS('margin-block-end', '0px');
            const [line, ground] = await quote.evaluate((el) => {
                // As painted: the line is a share of the ink.
                const pixel = document.createElement('canvas').getContext('2d')!;
                const box = getComputedStyle(el.closest('.news-entry')!).backgroundColor;
                return [[box, getComputedStyle(el).borderInlineStartColor], [box]].map((colours) => {
                    for (const colour of colours) {
                        pixel.fillStyle = colour;
                        pixel.fillRect(0, 0, 1, 1);
                    }
                    return `rgb(${[...pixel.getImageData(0, 0, 1, 1).data].slice(0, 3).join(', ')})`;
                });
            });
            expect(contrast(line, ground)).toBeGreaterThanOrEqual(3);
        });

        test('a field shows its frame and its arrow', async ({ page }) => {
            await useTheme(page, theme);
            await loginAs(page, 'player1');
            const seen: string[] = [];
            for (const path of ['/teams/create', '/messages/create', '/users?q=e']) {
                await page.goto(path);
                if (path === '/messages/create') {
                    await expect(page.locator('.ts-control').first()).toBeVisible();
                }
                for (const field of await fieldColours(page)) {
                    seen.push(field.kind);
                    expect.soft(contrast(field.frame, field.inside), `${path}: frame of ${field.name}`).toBeGreaterThanOrEqual(3);
                    if (field.kind === 'form-select' || field.kind === 'theme-switcher') {
                        expect.soft(field.arrow, `${path}: ${field.name} draws its arrow itself`).not.toBeNull();
                    }
                    if (field.arrow) {
                        expect.soft(contrast(field.arrow, field.inside), `${path}: arrow of ${field.name}`).toBeGreaterThanOrEqual(3);
                    }
                }
            }
            expect([...new Set(seen)].sort()).toEqual(['form-input', 'form-select', 'form-textarea', 'theme-switcher', 'ts-control']);
        });

        // The browser draws the symbol, so only the painted picture tells.
        test('the calendar symbol of a date shows', async ({ page, browserName }) => {
            test.skip(browserName === 'webkit', 'WebKit draws no symbol');
            await useTheme(page, theme);
            await loginAs(page, 'referee1');
            await page.goto('/matches/create');
            const date = page.locator('input[type="datetime-local"]').first();
            await expect(date).toBeVisible();
            const picture = (await date.screenshot({ animations: 'disabled' })).toString('base64');
            const [symbol, inside] = await page.evaluate(async (data) => {
                const image = new Image();
                image.src = `data:image/png;base64,${data}`;
                await image.decode();
                const canvas = document.createElement('canvas');
                [canvas.width, canvas.height] = [image.width, image.height];
                const context = canvas.getContext('2d')!;
                context.drawImage(image, 0, 0);
                // The last 50 px without the frame: the symbol and the field behind it.
                const { data: dots } = context.getImageData(image.width - 50, 6, 44, image.height - 12);
                const colours = new Map<string, number>();
                for (let i = 0; i < dots.length; i += 4) {
                    const colour = `rgb(${dots[i]}, ${dots[i + 1]}, ${dots[i + 2]})`;
                    colours.set(colour, (colours.get(colour) ?? 0) + 1);
                }
                return [...colours].sort((a, b) => b[1] - a[1]).map(([colour]) => colour).slice(0, 2).reverse();
            }, picture);
            expect(contrast(symbol, inside), `${symbol} on ${inside}`).toBeGreaterThanOrEqual(3);
        });

        test('the example in an empty field can be read and does not look typed', async ({ page }) => {
            await useTheme(page, theme);
            await loginAs(page, 'player1');
            await page.goto('/teams/create');
            const fields = (await fieldColours(page)).filter((field) => field.example !== null);
            expect(fields.map((field) => field.name)).toEqual(['team_create_name']);
            const { example, typed, inside } = fields[0];
            expect(contrast(example!, inside)).toBeGreaterThanOrEqual(4.5);
            expect(contrast(typed, inside) / contrast(example!, inside)).toBeGreaterThanOrEqual(1.5);
        });

        test('the field in use has a line around it that is not like an error', async ({ page }) => {
            await useTheme(page, theme);
            await loginAs(page, 'player1');
            await page.goto('/teams/create');
            const name = page.locator('input.form-input').first();
            await name.focus();
            await expect(name).toHaveCSS('outline-style', 'solid');
            await expect(name).toHaveCSS('outline-offset', '2px');
            await expect(name).toHaveCSS('outline-width', theme === 'daylight' ? '3px' : '2px');
            await expect(name).toHaveCSS('box-shadow', 'none');
            const [line, card, error] = await name.evaluate((el) => {
                const probe = document.createElement('i');
                probe.style.color = 'var(--input-error-border-color, #dc2626)';
                el.parentElement!.append(probe);
                const red = getComputedStyle(probe).color;
                probe.remove();
                return [getComputedStyle(el).outlineColor, getComputedStyle(el.closest('.form-section')!).backgroundColor, red];
            });
            expect(contrast(line, card), `${line} on ${card}`).toBeGreaterThanOrEqual(3);
            for (const [eyes, matrix] of Object.entries(eyesOf)) {
                expect.soft(difference(line, error, matrix), `${line} and the error's ${error}, ${eyes}`).toBeGreaterThanOrEqual(23);
            }
        });

        test('whatever the keyboard reaches has the line of the theme around it', async ({ page }) => {
            await useTheme(page, theme);
            await loginAs(page, 'player1');
            const seen = new Set<string>();
            const faults = new Set<string>();
            const allowed = focusColours[theme].map(hexToRgb);
            for (const width of [1200, 390]) {
                await page.setViewportSize({ width, height: 900 });
                for (const path of ['/', '/teams', '/teams/create', '/users?q=e', '/matches', '/messages', '/seasons', previousSeason()]) {
                    await page.goto(path);
                    await page.addStyleTag({ content: '* { transition: none !important; }' });
                    for (const { kind, name, style, line, ground, cut } of await focusLines(page)) {
                        seen.add(kind);
                        if (style !== 'solid' || !allowed.includes(line) || contrast(line, ground) < 3 || cut > 1) {
                            faults.add(`${kind} ${name}: ${style} ${line} on ${ground}, ${Math.round(cut)}px cut off, ${path} at ${width}`);
                        }
                    }
                }
            }
            expect([...faults]).toEqual([]);
            for (const kind of ['header link', 'main link', 'main button', 'main field', 'footer link', 'footer field']) {
                expect([...seen]).toContain(kind);
            }
        });

        test('a field with an error keeps its red while in use', async ({ page }) => {
            await useTheme(page, theme);
            await loginAs(page, 'player1');
            await page.goto('/messages/create');
            const picker = page.locator('.ts-control').first();
            await expect(picker).toBeVisible();
            for (const [field, focused] of [[page.locator('input.form-input').first(), null], [picker, picker.locator('> input')]] as const) {
                const input = focused ?? field;
                await input.evaluate((el) => el.setAttribute('aria-invalid', 'true'));
                await input.focus();
                const red = await field.evaluate((el) => {
                    const probe = document.createElement('i');
                    probe.style.color = 'var(--input-error-border-color, #dc2626)';
                    el.parentElement!.append(probe);
                    const colour = getComputedStyle(probe).color;
                    probe.remove();
                    return colour;
                });
                await expect(field).toHaveCSS('border-top-color', red);
                await expect(field).toHaveCSS('outline-style', 'solid');
            }
        });

        // 42 has no such lines, Daylight sets head and foot apart by their own surfaces.
        if (!['42', 'daylight'].includes(theme)) {
            test('the lines under the header and above the footer are visible', async ({ page }) => {
                await page.setViewportSize({ width: 1600, height: 900 });
                await useTheme(page, theme);
                await page.goto('/seasons');
                // As painted, beside the content: some themes have a pattern on the page.
                const seen = async (part: string, edge: 'top' | 'bottom'): Promise<number> => {
                    const y = await page.locator(part).evaluate((el, side) => {
                        el.scrollIntoView({ block: 'center' });
                        const box = el.getBoundingClientRect();
                        return Math.round(side === 'top' ? box.top : box.bottom - 1);
                    }, edge);
                    const picture = await page.screenshot({ clip: { x: 0, y: y - 6, width: 100, height: 13 } });
                    const rows = await page.evaluate(async (base64) => {
                        const image = await createImageBitmap(new Blob([Uint8Array.from(atob(base64), (sign) => sign.charCodeAt(0))]));
                        const canvas = document.createElement('canvas');
                        [canvas.width, canvas.height] = [image.width, image.height];
                        const context = canvas.getContext('2d')!;
                        context.drawImage(image, 0, 0);
                        return [...Array(image.height).keys()].map((row) => {
                            const { data } = context.getImageData(0, row, image.width, 1);
                            return [0, 1, 2].map((channel) => data.reduce((sum, value, at) => (at % 4 === channel ? sum + value : sum), 0) / image.width);
                        });
                    }, picture.toString('base64'));
                    const colour = (of: number[][]): string => `rgb(${[0, 1, 2].map((at) => Math.round(of.reduce((sum, row) => sum + row[at], 0) / of.length)).join(', ')})`;
                    const line = colour([rows[6]]);

                    return Math.min(contrast(line, colour(rows.slice(0, 4))), contrast(line, colour(rows.slice(9))));
                };
                // Fabulous has a darker band there.
                expect.soft(await seen('.site-header', 'bottom'), 'under the header').toBeGreaterThanOrEqual(1.45);
                expect.soft(await seen('.site-footer', 'top'), 'above the footer').toBeGreaterThanOrEqual(1.5);
            });
        }

        // axe cannot judge text on a patterned page (42, 6x7): links there
        // need a colour of their own, the cards' is too dark.
        test('a link on the page itself is readable', async ({ page }) => {
            await useTheme(page, theme);
            await page.goto('/users?show=without', { waitUntil: 'networkidle' });
            const background = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
            const colour = (selector: string): Promise<string> => page.locator(selector).evaluate((element) => getComputedStyle(element).color);

            expect(contrast(await colour('.page-kicker'), background), 'the word above the title').toBeGreaterThanOrEqual(4.5);
            expect(contrast(await colour('.player-search__found a'), background), 'the link').toBeGreaterThanOrEqual(4.5);
            expect(contrast(await colour('.search-fold__toggle'), background), 'the line that opens the search').toBeGreaterThanOrEqual(4.5);
            expect(contrast(await colour('.page-foot a'), background), 'the link below the list').toBeGreaterThanOrEqual(4.5);
            for (const link of ['.player-search__found a', '.page-foot a']) {
                await page.locator(link).hover();
                await page.waitForTimeout(400);
                expect(contrast(await colour(link), background), `${link} under the mouse`).toBeGreaterThanOrEqual(4.5);
            }

            for (const status of [401, 403, 404, 500]) {
                await page.goto(`/_error/${status}`, { waitUntil: 'networkidle' });
                const home = page.locator('main > p a, main .page-foot a').last();
                expect(contrast(await home.evaluate((link) => getComputedStyle(link).color), background), `the way out of a ${status}`).toBeGreaterThanOrEqual(4.5);
            }
        });

        // axe leaves text over a gradient undecided (42, blossom): what stands
        // on the page band takes an ink of the band: the sentence's or the title's.
        test('the line under a team\'s name takes an ink of the page band', async ({ page }) => {
            await useTheme(page, theme);
            await page.goto('/teams', { waitUntil: 'networkidle' });
            await page.locator('.table--ranking .col-name a').first().click();
            const inks = await page.locator('.team-head__meta').evaluate((meta) => {
                const probe = document.createElement('p');
                probe.className = 'tab-lede';
                meta.after(probe);
                const band = [probe, document.querySelector('main h1')!].map((el) => getComputedStyle(el).color);
                probe.remove();
                return [...new Set([meta, ...meta.querySelectorAll('.rating__num')].map((el) => getComputedStyle(el).color))].filter((ink) => !band.includes(ink));
            });
            expect(inks).toEqual([]);
        });

        // The same gradient hides a tag in a page's head from axe: 42 wrote
        // "Running" and "Official" in dark ink on its dark page.
        test('a tag in the head of a page is readable', async ({ page }) => {
            await useTheme(page, theme);
            const readable = async (tag: Locator): Promise<void> => {
                const [ink, fill] = await tag.evaluate((el) => [getComputedStyle(el).color, getComputedStyle(el).backgroundColor]);
                expect(fill, 'a fill of its own, whatever the page shows behind it').toMatch(/^rgb\(/);
                expect(contrast(ink, fill), `${ink} on ${fill}`).toBeGreaterThanOrEqual(4.5);
            };
            await page.goto('/seasons');
            await readable(page.locator('.season-header .badge'));
            await page.goto('/matches');
            await page.locator('.match-table tbody:has(a:text-is("Win Team A")) a[href$="/show"]').first().click();
            await readable(page.locator('.match-head .badge'));
        });

        // Nor does axe report white on white: 42 and 6x7 wrote the headings of
        // every form's boxes in the ink of their dark page.
        test('the boxes of a form and the notices bring an ink of their own', async ({ page }) => {
            await useTheme(page, theme);
            await loginAs(page, 'player1');
            await page.goto('/email-notifications');
            const pairs = await page.evaluate(() => {
                const form = document.querySelector('main .sectioned-form')!;
                for (const kind of ['info', 'success', 'warning']) {
                    form.insertAdjacentHTML('beforeend', `<div class="alert alert--${kind}"><div class="alert__body"><p class="alert__title">${kind}</p></div></div>`);
                }
                return [...form.querySelectorAll('.form-section__legend, .form-section__state, .form-option__title, .alert__title')].map((text) => ({
                    text: text.textContent!.trim(),
                    ink: getComputedStyle(text).color,
                    fill: getComputedStyle(text.closest('.form-section, .alert')!).backgroundColor,
                }));
            });
            expect(pairs).toHaveLength(8);
            for (const { text, ink, fill } of pairs) {
                expect(fill, text).toMatch(/^rgb\(/);
                expect(contrast(ink, fill), `${text}: ${ink} on ${fill}`).toBeGreaterThanOrEqual(4.5);
            }
        });

        // The envelope is the only way to the messages, so every theme shows
        // it, on phones too: 3:1 for the symbol, 4.5:1 for the count and the "?".
        test('the envelope in the header shows and is readable', async ({ page }) => {
            await useTheme(page, theme);
            await loginAs(page, 'player1');
            for (const width of [320, 768, 1280]) {
                await page.setViewportSize({ width, height: 800 });
                await page.goto('/teams', { waitUntil: 'networkidle' });
                const envelope = page.locator('.site-header__inbox');
                await expect(envelope).toBeVisible();
                const box = (await envelope.boundingBox())!;
                expect(Math.min(box.width, box.height)).toBeGreaterThanOrEqual(44);
                const brand = (await page.locator('.site-brand').boundingBox())!;
                expect(box.y, 'in the row of the brand').toBeLessThan(brand.y + brand.height);
                expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);

                // Under the mouse and with the keyboard's focus it stays readable on its tile.
                for (const point of [() => envelope.hover(), () => envelope.focus()]) {
                    await point();
                    await expect.poll(() => envelope.evaluate((el) => el.getAnimations({ subtree: true }).length)).toBe(0);
                    const [icon, tile] = await envelope.evaluate((el) => {
                        let node: Element | null = el;
                        while (node && /rgba\(.*, 0(\.\d+)?\)/.test(window.getComputedStyle(node).backgroundColor)) node = node.parentElement;
                        return [window.getComputedStyle(el.querySelector('svg')!).color, node ? window.getComputedStyle(node).backgroundColor : 'rgb(255, 255, 255)'];
                    });
                    expect(contrast(icon, tile), `pointed at: envelope ${icon} on ${tile}`).toBeGreaterThanOrEqual(3);
                    await page.mouse.move(0, 400);
                }

                for (const state of ['', ' site-header__count--unknown']) {
                    const colours = await envelope.evaluate((el, modifier) => {
                        el.querySelector('.site-header__count')?.remove();
                        el.insertAdjacentHTML('beforeend', `<span class="site-header__count${modifier}">3</span>`);
                        const behind = (node: Element | null): string => {
                            while (node && window.getComputedStyle(node).backgroundColor === 'rgba(0, 0, 0, 0)') node = node.parentElement;
                            return node ? window.getComputedStyle(node).backgroundColor : 'rgb(255, 255, 255)';
                        };
                        const badge = el.querySelector('.site-header__count')!;
                        return { icon: window.getComputedStyle(el.querySelector('svg')!).color, header: behind(el), text: window.getComputedStyle(badge).color, badge: behind(badge) };
                    }, state);
                    expect(contrast(colours.icon, colours.header), `envelope ${colours.icon} on ${colours.header}`).toBeGreaterThanOrEqual(3);
                    expect(contrast(colours.text, colours.badge), `count${state} ${colours.text} on ${colours.badge}`).toBeGreaterThanOrEqual(4.5);
                }
            }
        });

        // A link's own hover colour is made for the page; the header needs its own.
        test('the brand and the menu stay readable under the mouse', async ({ page }) => {
            await useTheme(page, theme);
            await page.setViewportSize({ width: 1280, height: 800 });
            await page.goto('/teams', { waitUntil: 'networkidle' });
            for (const link of await page.locator('.site-brand, #main-navigation-menu a').all()) {
                await link.hover();
                await expect.poll(() => link.evaluate((el) => el.getAnimations({ subtree: true }).length)).toBe(0);
                const [ink, behind] = await link.evaluate((el) => {
                    let node: Element | null = el;
                    while (node && /rgba\(.*, 0(\.\d+)?\)/.test(window.getComputedStyle(node).backgroundColor)) node = node.parentElement;
                    return [window.getComputedStyle(el).color, node ? window.getComputedStyle(node).backgroundColor : 'rgb(255, 255, 255)'];
                });
                expect(contrast(ink, behind), `${await link.textContent()}: ${ink} on ${behind}`).toBeGreaterThanOrEqual(4.5);
            }
        });

        // A notice has a ground of its own, so the link colour of the page is
        // not sure to be readable there. No page shows every kind.
        test('a link in a notice is readable', async ({ page }) => {
            await useTheme(page, theme);
            await page.goto('/teams', { waitUntil: 'networkidle' });
            for (const kind of ['info', 'success', 'warning', 'error']) {
                const link = await page.locator('main').evaluateHandle((main, kind) => {
                    main.insertAdjacentHTML('afterbegin', `<div class="alert alert--${kind}"><div class="alert__body"><p>Text <a href="/bans">All bans</a></p></div></div>`);
                    return main.querySelector(`.alert--${kind} a`)!;
                }, kind);
                const [ink, behind] = await link.evaluate((el) => {
                    let node: Element | null = el.closest('.alert');
                    while (node && /rgba\(.*, 0(\.\d+)?\)/.test(window.getComputedStyle(node).backgroundColor)) node = node.parentElement;
                    return [window.getComputedStyle(el).color, node ? window.getComputedStyle(node).backgroundColor : 'rgb(255, 255, 255)'];
                });
                expect.soft(contrast(ink, behind), `${kind}: ${ink} on ${behind}`).toBeGreaterThanOrEqual(4.5);
            }
        });

        // No ban runs in the test data, so the markup stands in (BanListPageTest keeps it).
        test('the state of a ban is readable', async ({ page }) => {
            await useTheme(page, theme);
            await page.goto('/bans', { waitUntil: 'networkidle' });
            await page.locator('main').evaluate((main) => main.insertAdjacentHTML('beforeend', '<article class="news-entry ban-entry"><h2 class="news-entry__title"><span class="ban-tag ban-tag--running">Running</span> <span class="ban-tag">Ended</span></h2></article>'));
            for (const tag of await page.locator('.ban-tag').all()) {
                const [ink, behind] = await tag.evaluate((el) => [getComputedStyle(el).color, getComputedStyle(el).backgroundColor]);
                expect.soft(contrast(ink, behind), `${await tag.textContent()}: ${ink} on ${behind}`).toBeGreaterThanOrEqual(4.5);
            }
        });

        // The warning symbol of a failed send is amber in every theme, a light
        // amber on dark ones, and stands out from what is behind it (3:1 for
        // a symbol; the words beside it say the same).
        test('the warning symbol of a failed send is amber and stands out', async ({ page }) => {
            await useTheme(page, theme);
            await loginAs(page, 'player1');
            await page.goto('/messages');
            const href = await page.locator('main a[href$="/show"]').first().getAttribute('href');
            const path = href!.replace(/\/show$/, '/delete');
            await page.goto(path);
            await page.route(`**${path}`, (route) => (route.request().method() === 'POST'
                ? route.abort('internetdisconnected') : route.continue()));

            await page.locator('main button[type="submit"]').click();

            const icon = page.locator('main .send-lines [role="alert"] svg');
            await expect(icon).toBeVisible();
            const [colour, behind] = await icon.evaluate((el) => {
                let node: Element | null = el.parentElement;
                let background = 'rgba(0, 0, 0, 0)';
                while (node && background === 'rgba(0, 0, 0, 0)') {
                    background = window.getComputedStyle(node).backgroundColor;
                    node = node.parentElement;
                }
                return [window.getComputedStyle(el).color, background];
            });
            expect(colour).toBe(hexToRgb(warningColours[theme] ?? '#8a5a00'));
            expect(contrast(colour, behind), `${colour} on ${behind}`).toBeGreaterThanOrEqual(3);
        });

        // The record pie on a team page: Captain Team won 3 and lost 1, so it
        // has a won and a lost slice and a swatch for every outcome.
        test("record pie slices take the theme's outcome colours", async ({ page }) => {
            await useTheme(page, theme);
            await page.goto('/teams', { waitUntil: 'networkidle' });
            await page.getByRole('link', { name: 'Captain Team', exact: true }).first().click();
            await page.waitForURL(/\/teams\/\d+\/show/);

            const card = page.locator('section[aria-labelledby="team-stats-title"] .card');
            const cardColour = await card.evaluate((el) => window.getComputedStyle(el).backgroundColor);
            const expected = outcomeColours[theme].map(hexToRgb);

            const swatches = await card.locator('.stats__swatch').evaluateAll((els) => els.map((el) => window.getComputedStyle(el).backgroundColor));
            expect(swatches).toEqual(expected);
            expect(new Set(swatches).size, 'three different colours').toBe(3);
            for (const colour of swatches) {
                expect(contrast(colour, cardColour), `${colour} on the card ${cardColour}`).toBeGreaterThanOrEqual(3);
            }

            const slices = await card.locator('.record-pie__slice').evaluateAll((els) => els.map((el) => window.getComputedStyle(el).stroke));
            expect(slices).toEqual([expected[0], expected[2]]);
        });

        // The match list tints the team row under the pointer, and the whole
        // match that holds the keyboard focus. Names, numbers, and the rating
        // change a theme may colour must stay readable on the tint.
        test('keeps the match list readable on the row tint', async ({ page }) => {
            await useTheme(page, theme);
            await page.goto('/matches', { waitUntil: 'networkidle' });

            const list = (): Promise<Awaited<ReturnType<AxeBuilder['analyze']>>> =>
                new AxeBuilder({ page }).include('table.match-table').withRules(['color-contrast']).analyze();
            const tinted = (locator: Locator): Promise<boolean> =>
                locator.evaluate((el) => window.getComputedStyle(el).backgroundColor !== 'rgba(0, 0, 0, 0)');

            // Links change colour over a short transition; measure the end state.
            const settled = (locator: Locator): Promise<unknown> =>
                locator.evaluate((el) => Promise.all(el.getAnimations({ subtree: true }).map((animation) => animation.finished)));

            const match = page.locator('table.match-table tbody').filter({ has: page.locator('.rating-cell--down') }).first();
            const row = match.locator('tr').filter({ has: page.locator('.rating-cell--down') });
            await row.locator('.match-table__score').hover();
            await settled(match);
            expect(await tinted(row)).toBe(true);
            expectReadable(await list());

            await page.mouse.move(0, 0);
            await row.locator('.match-table__team a').focus();
            await settled(match);
            expect(await tinted(match)).toBe(true);
            expectReadable(await list());
        });
    });
}
