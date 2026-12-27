// The player list in a browser: Activity on tablets and desktops, Joined on
// desktops only, neither on phones; Activity apart from Joined, and its
// header in the headers' font. Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_players.mjs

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
const port = 8151;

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

async function players(width) {
    const page = await (await browser.newContext({ viewport: { width, height: 800 } })).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/players.html`, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    return page;
}

const header = (page, text) => page.locator('table.players-table thead th', { hasText: text });

for (const [width, activity, joined] of [[390, false, false], [1024, true, false], [1280, true, true]]) {
    test(`at ${width} px Activity ${activity ? 'shows' : 'hides'} and Joined ${joined ? 'shows' : 'hides'}`, async () => {
        const page = await players(width);
        assert.equal(await header(page, 'Activity').isVisible(), activity);
        assert.equal(await header(page, 'Joined').isVisible(), joined);
    });
}

for (const [width, columns] of [[390, false], [768, false], [1024, true]]) {
    test(`at ${width} px team and country ${columns ? 'have columns' : 'stand under the callsign'}`, async () => {
        const page = await players(width);
        for (const text of ['Team', 'Country']) {
            assert.equal(await header(page, text).isVisible(), columns, text);
        }
        assert.equal(await page.locator('.players-table .row-meta').first().isVisible(), !columns);
    });
}

test('on a tablet the table fits without a sideways scroll', async () => {
    const page = await players(1024);
    const wrap = await page.evaluate(() => {
        const box = document.querySelector('.players-table').closest('.table-wrap');
        return box.scrollWidth - box.clientWidth;
    });
    assert.equal(wrap, 0);
});

test('Activity stands clearly apart from Joined', async () => {
    const page = await players(1280);
    const gap = await page.evaluate(() => {
        const row = document.querySelector('.players-table tbody tr');
        const text = (td) => { const r = document.createRange(); r.selectNodeContents(td); return r.getBoundingClientRect(); };
        return text(row.querySelector('.col-joined')).left - text(row.querySelector('.col-activity')).right;
    });
    assert.ok(gap >= 32, `gap ${gap}`);
});

test("Activity's header is set in the font of the other headers", async () => {
    const page = await players(1280);
    const font = (text) => header(page, text).evaluate((th) => getComputedStyle(th).fontFamily);
    assert.equal(await font('Activity'), await font('Rating'));
});

test("on a phone the cards in \"Online now\" name the team", async () => {
    const page = await players(390);
    assert.equal(await page.locator('section.online .player-chip__team').first().isVisible(), true);
});

test('in "Online now" the name looks like a link, and the whole card is its target', async () => {
    for (const width of [390, 1280]) {
        const page = await players(width);
        const chip = page.locator('section.online .player-chip').first();
        const name = chip.locator('a.player-chip__name');
        assert.match(await name.evaluate((a) => getComputedStyle(a).textDecorationLine), /underline/);
        const hit = await chip.evaluate((el) => {
            const box = el.getBoundingClientRect();
            const at = document.elementFromPoint(box.right - 6, box.bottom - 6);
            return at?.closest('a')?.className;
        });
        assert.equal(hit, 'player-chip__name', `at ${width} px`);
        await page.close();
    }
});

// "Online now" while it loads (the user, 2026-10-29): a turning spinner next
// to the text; with reduced motion no spinner at all, the text alone.
async function loading(reducedMotion) {
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, reducedMotion });
    const page = await context.newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/players-loading.html`, { waitUntil: 'load' });
    return page;
}

test('players-loading: the spinner turns next to the text', async () => {
    const page = await loading('no-preference');
    assert.equal(await page.locator('.loading-line').isVisible(), true);
    assert.equal(await page.locator('.loading-line .spinner').isVisible(), true);
    const name = await page.evaluate(() => getComputedStyle(document.querySelector('.loading-line .spinner')).animationName);
    assert.notEqual(name, 'none');
});

test('players-loading: with reduced motion there is no spinner, only the text', async () => {
    const page = await loading('reduce');
    assert.equal(await page.locator('.loading-line').isVisible(), true);
    assert.equal(await page.locator('.loading-line .spinner').isVisible(), false);
});

test('home-loading: with reduced motion "Your team" has no spinner either', async () => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, reducedMotion: 'reduce' });
    const page = await context.newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/home-loading.html`, { waitUntil: 'load' });
    assert.equal(await page.locator('.home-your-team .loading-line').isVisible(), true);
    assert.equal(await page.locator('.home-your-team .spinner').isVisible(), false);
});

// "Online now", "Your team", the head buttons, the invitations and the
// preview when they could not load (the user, 2026-10-29), and "Online now"
// without a connection or after losing it (2026-10-30): one quiet line with
// "Try again".
// Where the button wraps (phones) it starts at the line's edge.
for (const [name, width] of ['players-failed', 'players-offline', 'players-stale', 'home-failed', 'team-actions-failed', 'team-invitations-failed', 'team-edit-preview-failed'].flatMap((n) => [1280, 375, 320].map((w) => [n, w]))) {
    test(`${name} (${width} px): "Try again" sits beside the words or starts the next row at their edge`, async () => {
        const context = await browser.newContext({ viewport: { width, height: 800 } });
        const page = await context.newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        const { line, button } = await page.evaluate(() => {
            const p = document.querySelector('.failed-line');
            const r = (el) => el.getBoundingClientRect().toJSON();
            return { line: r(p), button: r(p.querySelector('button')) };
        });
        const wrapped = button.top > line.top + 4;
        if (wrapped) assert.ok(Math.abs(button.left - line.left) < 1, `indented by ${button.left - line.left} px`);
        assert.ok(button.right <= line.right + 0.5, 'the button sticks out of the line');
    });
}

// A callsign without a league account (the user, 2026-10-30): its card has
// nothing to open, so it does not light up as the others do; its "?" is grey.
test('players-guest: the card without a league account stays still on hover and its "?" is grey', async () => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const page = await context.newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/players-guest.html`, { waitUntil: 'load' });
    const look = (card) => card.evaluate((el) => { const s = getComputedStyle(el); return [s.borderColor, s.backgroundColor]; });
    const league = page.locator('#server-3 ~ .chip-list .player-chip').first();
    const guest = page.locator('.player-chip--guest');
    const leagueBefore = await look(league);
    await league.hover();
    assert.notDeepEqual(await look(league), leagueBefore, 'a league card should light up');
    const guestBefore = await look(guest);
    await guest.hover();
    assert.deepEqual(await look(guest), guestBefore);
    const background = (card) => card.locator('.avatar').evaluate((el) => getComputedStyle(el).backgroundColor);
    const unknown = await background(guest);
    assert.notEqual(unknown, await background(league), 'the "?" looks like an initial');
    const [r, g, b] = unknown.match(/\d+/g).map(Number);
    assert.ok(Math.max(r, g, b) - Math.min(r, g, b) < 40, `not grey: ${unknown}`);
    await context.close();
});

// The header when the unread count could not load (the user, 2026-10-29):
// a grey "?", never the orange of a count.
test('home-unread-failed: the "?" is grey, not the orange of a count', async () => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 800 } });
    const colour = async (name) => {
        const page = await context.newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
        return page.evaluate(() => getComputedStyle(document.querySelector('.account__count')).backgroundColor);
    };
    const unknown = await colour('home-unread-failed');
    const count = await colour('home');
    assert.notEqual(unknown, count);
    const [r, g, b] = unknown.match(/\d+/g).map(Number);
    assert.ok(Math.max(r, g, b) - Math.min(r, g, b) < 40, `not grey: ${unknown}`);
});

// "Online now" on a busy evening (the user after the nine, 2026-11-04): above
// 12 people every group is closed; its whole first line opens and closes it,
// and a search in the page opens the group it finds.
async function crowd(width) {
    const page = await (await browser.newContext({ viewport: { width, height: 812 } })).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/players-crowd.html`, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    return page;
}

test('players-crowd: on a phone the player list starts a screen and a bit below the folded search', async () => {
    const page = await crowd(375);
    const below = await page.evaluate(() => (
        document.getElementById('all-players').getBoundingClientRect().top - document.querySelector('.search-fold').getBoundingClientRect().bottom
    ));
    assert.ok(below < 700, `All players ${below} px below the search`);
    assert.equal(await page.locator('section.online .player-chip').first().isVisible(), false);
});

test('players-crowd: a tap on the group opens it, a second one closes it', async () => {
    const page = await crowd(375);
    const button = page.locator('section.online button.online-group__toggle').first();
    const list = page.locator('#' + await button.getAttribute('aria-controls'));
    await button.click();
    assert.equal(await button.getAttribute('aria-expanded'), 'true');
    assert.equal(await list.locator('.player-chip').count(), 13);
    assert.equal(await list.locator('.player-chip').first().isVisible(), true);
    await button.click();
    assert.equal(await button.getAttribute('aria-expanded'), 'false');
    assert.equal(await list.getAttribute('hidden'), 'until-found');
    assert.equal(await list.locator('.player-chip').first().isVisible(), false);
});

test('players-crowd: the whole first line of a group is its button', async () => {
    for (const width of [375, 1280]) {
        const page = await crowd(width);
        const sizes = await page.evaluate(() => [...document.querySelectorAll('section.online .online-group')].map((group) => {
            const b = group.querySelector('button.online-group__toggle').getBoundingClientRect();
            return [b.width / group.getBoundingClientRect().width, b.height];
        }));
        assert.equal(sizes.length, 4, `${sizes.length} groups at ${width} px`);
        for (const [share, height] of sizes) {
            assert.ok(share > 0.95, `button ${Math.round(share * 100)}% of the line at ${width} px`);
            assert.ok(height >= 44, `button ${height} px tall at ${width} px`);
        }
        await page.close();
    }
});

test('players-crowd: a search in the page that finds a name marks its group open', async () => {
    const page = await crowd(1280);
    const button = page.locator('section.online button.online-group__toggle').nth(1);
    await page.evaluate((id) => document.getElementById(id).dispatchEvent(new Event('beforematch', { bubbles: true })),
        await button.getAttribute('aria-controls'));
    assert.equal(await button.getAttribute('aria-expanded'), 'true');
});

// A callsign in an "Online now" card breaks as in the roster (the user,
// 2026-11-04): no card reaches past the box, and a new line starts at a seam.
for (const width of [320, 375, 1280]) {
    test(`players-long-callsign at ${width} px: no card reaches past the box, callsigns break at their seams`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/players-long-callsign.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        const { past, wrong, found } = await page.evaluate(() => {
            const box = document.querySelector('section.online');
            const edge = box.getBoundingClientRect().right;
            const links = [...box.querySelectorAll('.player-chip__name')];
            const wrong = [];
            for (const link of links) {
                let top = null;
                for (const node of link.childNodes) {
                    if (node.nodeType !== Node.TEXT_NODE) continue;
                    for (let i = 0; i < node.length; i++) {
                        const r = document.createRange(); r.setStart(node, i); r.setEnd(node, i + 1);
                        const y = Math.round(r.getBoundingClientRect().top);
                        if (top !== null && y > top + 2 && i > 0) wrong.push(`${link.textContent} at ${node.data.slice(0, i)}|${node.data.slice(i)}`);
                        top = y;
                    }
                }
            }
            return {
                past: [...box.querySelectorAll('.player-chip')].map((c) => Math.round(c.getBoundingClientRect().right - edge)).filter((d) => d > 0),
                wrong,
                found: links.some((a) => a.textContent === 'xX_ThunderPyramidTeleporter_Xx'),
            };
        });
        assert.ok(found, 'the long callsign is not on the page');
        assert.deepEqual(past, []);
        assert.deepEqual(wrong, []);
        await page.close();
    });
}

// The last resort: a callsign of 30 characters without a seam breaks in the
// middle of the word rather than push its card past the box (2026-11-04).
for (const width of [320, 375]) {
    test(`players-long-callsign at ${width} px: a callsign without seams breaks rather than run over`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/players-long-callsign.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        const past = await page.evaluate(() => {
            const links = [...document.querySelectorAll('section.online .player-chip__name')];
            links.find((a) => a.textContent.startsWith('xX_')).textContent = 'wilkinsonswiftandfadelassociat';
            links.find((a) => a.textContent === 'referee').textContent = 'treutelolsonmarquardtassociate';
            const edge = document.querySelector('section.online').getBoundingClientRect().right;
            return [...document.querySelectorAll('section.online .player-chip')].map((c) => Math.round(c.getBoundingClientRect().right - edge)).filter((d) => d > 0);
        });
        assert.deepEqual(past, []);
        await page.close();
    });
}

for (const [width, name] of [[320, 'matches-month'], [360, 'matches-month'], [375, 'matches-month'], [320, 'matches']]) {
    test(`${name} at ${width} px: every choice of When is shown whole`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 800 } })).newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        const room = await page.locator('#match-when').evaluate(async (select) => {
            select.closest('details').open = true;
            const style = getComputedStyle(select);
            const inner = select.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            const probe = document.createElement('span');
            // Out of the page's flow: a stretched flex item would measure the page.
            Object.assign(probe.style, { position: 'absolute', whiteSpace: 'nowrap', fontFamily: style.fontFamily, fontSize: style.fontSize, fontWeight: style.fontWeight });
            document.body.append(probe);
            const widest = Math.max(...[...select.options].map((option) => { probe.textContent = option.text; return probe.getBoundingClientRect().width; }));
            probe.remove();
            return inner - widest;
        });
        assert.ok(room >= 0, `${-room} px cut`);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    });
}

test('the line that opens a search has the colour of a link', async () => {
    const page = await players(390);
    const colour = (selector) => page.locator(selector).first().evaluate((element) => getComputedStyle(element).color);
    assert.equal(await colour('.search-fold__toggle'), await colour('main a[href]:not(.btn)'));
});

// The red action keeps its extra distance on one line; wrapped onto its own
// line it starts at the row's left edge (the user's expert panel, 2026-12-17).
for (const [width, wrapped] of [[320, true], [1280, false]]) {
    test(`player-admin at ${width} px: Delete ${wrapped ? 'starts at the left edge' : 'stands 24 px apart'}`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 800 } })).newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/player-admin.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        const got = await page.locator('.page-head__actions').first().evaluate((row) => {
            const kids = [...row.children].map((k) => k.getBoundingClientRect());
            const red = row.querySelector('.btn--danger').getBoundingClientRect();
            const before = kids[kids.length - 2];
            return { wrapped: red.top > before.bottom - 1, indent: Math.round(red.left - kids[0].left), gap: Math.round(red.left - before.right) };
        });
        assert.equal(got.wrapped, wrapped);
        if (wrapped) assert.equal(got.indent, 0);
        else assert.equal(got.gap, 24);
        await page.close();
    });
}

// The ban pages: one width for every form, and room between its parts.
for (const width of [320, 1280]) {
    test(`at ${width} px the ban pages fit and keep their distances`, async () => {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        for (const name of ['player-ban', 'player-ban-error', 'player-ban-lift', 'player-ban-already', 'player-ban-placed', 'player-banned-self', 'bans', 'bans-none']) {
            await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width, `${name} fits`);
            const box = page.locator('main .confirm');
            if (await box.count()) assert.equal(Math.round((await box.boundingBox()).width), Math.min(width - 32, 768), name);
        }
        for (const [name, first] of [['bans', '.news-list'], ['bans-none', '.empty']]) {
            await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
            const gap = await page.evaluate((q) => document.querySelector(`main > ${q}`).getBoundingClientRect().top
                - document.querySelector('main .page-head').getBoundingClientRect().bottom, first);
            assert.equal(Math.round(gap), 32, `${name}: under the lede`);
        }
        for (const name of ['player-ban', 'player-ban-error']) {
            await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
            const gaps = await page.evaluate(() => {
                const edge = (q, side) => document.querySelector(q).getBoundingClientRect()[side];
                return [edge('fieldset', 'top') - edge('#reason-hint', 'bottom'),
                    edge('label[for="last-day"]', 'top') - edge(document.querySelector('#length-error') ? '#length-error' : '.ban-lengths', 'bottom'),
                    edge('.confirm .form-actions .btn', 'top') - edge('fieldset', 'bottom')].map(Math.round);
            });
            assert.equal(gaps[0], 24, `${name}: between the two questions`);
            assert.equal(gaps[1], 20, `${name}: above "Last day"`);
            assert.equal(gaps[2], 24, `${name}: above the button`);
            const rows = await page.locator('.ban-lengths .check').evaluateAll((all) => all.map((el) => el.getBoundingClientRect().height));
            assert.ok(rows.length === 6 && rows.every((h) => h >= 44), `${name}: every length can be hit`);
        }
        await page.close();
    });
}

test('the number beside a group under "Online now" is not smaller than 14 px', async () => {
    const page = await players(1280);
    const sizes = await page.locator('.online-group .count').evaluateAll((all) => all.map((count) => parseFloat(getComputedStyle(count).fontSize)));
    assert.ok(sizes.length > 0 && Math.min(...sizes) >= 14, String(sizes));
});

// Long names (2026-12-27): a name never widens the list. The test writes the
// names itself, the page's own are too short to show it. How many lines a name
// takes is free.
const ONE_WORD_TEAM = 'Ateamnameofonesinglewordwithfiftylettersinarow1234';

async function withNames(width, { team = null, callsigns = [] }) {
    const page = await players(width);
    return page.evaluate(({ team, callsigns }) => {
        const table = document.querySelector('table.players-table');
        const rows = [...table.tBodies[0].rows];
        if (team) {
            rows[0].querySelector('.col-team a').textContent = team;
            rows[0].querySelector('.row-meta').textContent = `${team} · Germany`;
        }
        const names = callsigns.map((callsign, i) => {
            const name = rows[i + 1].querySelector('.player-cell__name');
            name.textContent = callsign;
            return name;
        });
        const box = table.closest('.table-wrap');
        // A box without width is no line of its own.
        const lines = (name) => new Set([...name.getClientRects()].filter((r) => r.width > 0).map((r) => Math.round(r.top))).size;
        return { sideways: box.scrollWidth - box.clientWidth, cut: names.filter((name) => lines(name) > 1).map((name) => name.textContent) };
    }, { team, callsigns });
}

for (const width of [320, 375, 768, 960, 1024]) {
    test(`at ${width} px a team name in one word stays in the list's box`, async () => {
        assert.equal((await withNames(width, { team: ONE_WORD_TEAM })).sideways, 0);
    });
}

for (const width of [320, 375]) {
    test(`at ${width} px a callsign of 31 letters without a seam stays in the list's box`, async () => {
        assert.equal((await withNames(width, { callsigns: ['averylongcallsignwithoutbreaks1'] })).sideways, 0);
    });
}

test('at 960 px a callsign of nine letters stays in one piece beside a team name in one word', async () => {
    const list = await withNames(960, { team: ONE_WORD_TEAM, callsigns: ['GrumpyCow', 'MadMaxx99', 'Tankwomen'] });
    assert.deepEqual(list.cut, []);
    assert.equal(list.sideways, 0);
});
