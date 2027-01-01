// The team list in a browser: the sentence that explains Activity shows
// exactly where the Activity column does (wide screens), not on phones.
// Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_teams.mjs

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
const port = 8137;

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

async function teams(width) {
    const page = await (await browser.newContext({ viewport: { width, height: 800 } })).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/teams.html`, { waitUntil: 'load' });
    return page;
}

test('on a phone neither the Activity column nor its explanation shows', async () => {
    const page = await teams(390);
    assert.equal(await page.locator('table.standings thead th', { hasText: 'Activity' }).isVisible(), false);
    assert.equal(await page.locator('.tab-lede .wide-only').isVisible(), false);
});

test('on a wide screen the Activity column and its explanation show', async () => {
    const page = await teams(1280);
    assert.equal(await page.locator('table.standings thead th', { hasText: 'Activity' }).isVisible(), true);
    assert.equal(await page.locator('.tab-lede .wide-only').isVisible(), true);
});

// The rating in a team's facts ("1200 rank 6 of 17", "1260 rank 1 of 16"): the
// number sits on the same line as the words after it. The rank picture is
// the rating's first item, so without care the line takes its bottom edge
// as the baseline and lifts the number by about 5 px (the user, 2026-10-28).
for (const [file, width] of [['team', 390], ['team', 1280], ['team-new', 390], ['team-new', 1280]]) {
    test(`${file} at ${width} px: the rating number and its words share a baseline`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        const gap = await page.evaluate(() => {
            const dd = [...document.querySelectorAll('.datalist dd')].find((x) => x.querySelector('.rating') && x.querySelector('.muted'));
            const bottom = (el) => { const r = document.createRange(); r.selectNodeContents(el); return r.getBoundingClientRect().bottom; };
            return Math.abs(bottom(dd.querySelector('.rating__num')) - bottom(dd.querySelector('.muted')));
        });
        assert.ok(gap <= 1.5, `number and words ${gap.toFixed(1)} px apart`);
    });
}

// Removing a member lives under Edit (the user, 2026-10-28): on the smallest
// phone the list fits, so no button is cut off at the right edge.
for (const width of [320, 390]) {
    test(`team-edit at ${width} px: the members list fits`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/team-edit.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        const [buttons, cut] = await page.evaluate(() => {
            const all = [...document.querySelectorAll('.members .person .btn')];
            return [all.length, all.filter((b) => b.getBoundingClientRect().right > document.documentElement.clientWidth).length];
        });
        assert.equal(buttons, 7, 'every member but the captain has Remove');
        assert.equal(cut, 0);
        // The names keep room to read: the button never squeezes them.
        const narrowest = await page.evaluate(() => Math.min(...[...document.querySelectorAll('.members .person__text')]
            .map((x) => x.getBoundingClientRect().width)));
        assert.ok(narrowest >= 160, `names squeezed to ${Math.round(narrowest)} px`);
    });
}

// The description preview follows the typing (the user, 2026-10-28): a
// script shows it, so without JavaScript the Edit page has no preview box.
test('team-edit: the preview shows with JavaScript', async () => {
    const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/team-edit.html`, { waitUntil: 'load' });
    assert.equal(await page.locator('section.preview').isVisible(), true);
});

test('team-edit: without JavaScript there is no preview box', async () => {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 }, javaScriptEnabled: false });
    const page = await context.newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/team-edit.html`, { waitUntil: 'load' });
    assert.equal(await page.locator('section.preview').isVisible(), false);
    assert.equal(await page.locator('#description').isVisible(), true);
});

// Sorting, before the tapped order arrives (the user, 2026-10-29): a small
// spinner beside the arrow on "Played"; with reduced motion the arrow alone.
// The spinner takes no room, so nothing in the heading row is squeezed or
// moves when it goes. A phone has no column "Played"; the narrowest is a tablet.
async function sorting(name, options) {
    const page = await (await browser.newContext(options)).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    return page;
}

// The spinner is measured standing still: turned, its box grows with the angle.
const head = (page) => page.evaluate(() => {
    const th = document.querySelector('.matches-table th.col-played');
    const spinner = th.querySelector('.spinner');
    const turning = spinner ? getComputedStyle(spinner).animationName : null;
    if (spinner) spinner.getAnimations().forEach((a) => a.cancel());
    const box = (el) => (el ? el.getBoundingClientRect() : null);
    return { row: box(th.parentElement).height, link: box(th.querySelector('.sort')), arrow: box(th.querySelector('.sort__icon')), spinner: box(spinner),
             turning, sideways: document.documentElement.scrollWidth > document.documentElement.clientWidth };
});

for (const [kind, options] of [['desktop', { viewport: { width: 1280, height: 900 } }], ['tablet', { viewport: { width: 744, height: 1133 } }]]) {
    test(`team-sorting (${kind}): a small spinner turns beside the arrow on "Played"`, async () => {
        const now = await head(await sorting('team-sorting', options));
        assert.notEqual(now.turning, 'none');
        assert.ok(now.spinner.height > 0 && now.spinner.height <= now.arrow.height, `spinner ${now.spinner.height} px, arrow ${now.arrow.height} px`);
        assert.ok(Math.abs(now.spinner.width - now.spinner.height) < 0.5, 'the spinner is round');
        assert.ok(now.spinner.left >= now.arrow.right, 'the spinner sits after the arrow');
        assert.equal(now.sideways, false, 'the page scrolls sideways');
    });

    test(`team-sorting (${kind}): beside "No." the spinner leaves the next heading free`, async () => {
        const page = await sorting('team-sorting', options);
        const gap = await page.evaluate(() => {
            const [no, ...others] = document.querySelectorAll('.matches-table thead th');
            const played = document.querySelector('.matches-table th.col-played');
            const link = no.querySelector('.sort');
            link.append(played.querySelector('.sort__icon'), played.querySelector('.spinner'));
            const spinner = link.querySelector('.spinner');
            spinner.getAnimations().forEach((a) => a.cancel());
            const words = document.createRange();
            words.selectNodeContents(others.find((th) => th.getClientRects().length));
            return words.getBoundingClientRect().left - spinner.getBoundingClientRect().right;
        });
        assert.ok(gap >= 1, `${gap} px`);
    });

    test(`team-sorting (${kind}): the spinner takes no room in the heading`, async () => {
        const now = await head(await sorting('team-sorting', options));
        const then = await head(await sorting('team-sorted', options));
        assert.equal(now.row, then.row);
        assert.equal(now.link.width, then.link.width, '"Played" is as wide as once sorted');
        assert.equal(now.arrow.width, then.arrow.width, 'the arrow keeps its size');
    });

    test(`team-sorting (${kind}): with reduced motion only the arrow shows`, async () => {
        const page = await sorting('team-sorting', { ...options, reducedMotion: 'reduce' });
        assert.equal(await page.locator('.matches-table th.col-played .sort__icon').isVisible(), true);
        assert.equal(await page.locator('.matches-table th.col-played .spinner').isVisible(), false);
    });
}

// A long callsign in the roster (the user, 2026-10-31): the roster keeps
// every rating in view on a phone, and a callsign breaks at its own seams
// ("candido. / herzog") where it has them.
async function rosterAt(file, width) {
    const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}.html`, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    return page;
}

for (const [file, width] of [['team', 320], ['team-roster-17', 320], ['team-roster-17', 375]]) {
    test(`${file} at ${width} px: the roster fits its frame, every rating in view`, async () => {
        const page = await rosterAt(file, width);
        const { rest, role, cut } = await page.evaluate(() => {
            const frame = document.querySelector('table.roster').parentElement;
            const right = frame.getBoundingClientRect().right;
            const cut = [...frame.querySelectorAll('tbody .col-rating')].filter((td) => td.getBoundingClientRect().right > right + 0.5).length;
            return { rest: frame.scrollWidth - frame.clientWidth, role: frame.getAttribute('role'), cut };
        });
        assert.ok(rest <= 1, `scrolls by ${rest} px`);
        assert.equal(role, null, 'the frame became a scrolling region');
        assert.equal(cut, 0, `${cut} ratings cut off`);
        await page.close();
    });
}

// Where a callsign breaks, each new line starts at a seam (<wbr>), never in
// the middle of a word; checked where every piece fits.
for (const [file, width] of [['team', 320], ['team-roster-17', 375], ['team-roster-17', 1280]]) {
    test(`${file} at ${width} px: callsigns break at their seams only`, async () => {
        const page = await rosterAt(file, width);
        const bad = await page.evaluate(() => {
            const wrong = [];
            for (const link of document.querySelectorAll('table.roster .player-cell__name')) {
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
            return wrong;
        });
        assert.deepEqual(bad, []);
        await page.close();
    });
}

// Outside the match headline and result a hyphenated team name stays on one
// line (2026-10-31). Not in the record against each opponent (2026-12-28).
test('team-captain at 320 px: hyphenated team names in the list of matches stay on one line', async () => {
    const page = await rosterAt('team-captain', 320);
    const names = await page.evaluate(() => document.querySelectorAll('.matches-table .nobr').length);
    assert.ok(names > 0, 'no hyphenated name in the list of matches');
    const broken = await page.evaluate(() => [...document.querySelectorAll('td .nobr, th .nobr')].filter((span) => !span.closest('.team-opponents')).filter((span) => {
        const r = document.createRange(); r.selectNodeContents(span);
        return new Set([...r.getClientRects()].map((x) => Math.round(x.top))).size > 1;
    }).map((span) => span.textContent));
    assert.deepEqual(broken, []);
    await page.close();
});

// The record against each opponent (2026-12-28): a name breaks in its cell,
// after a space or its own hyphen, so the table fits the smallest phone.
test('team-captain at 320 px: the record against each opponent fits its frame, names break in their cells', async () => {
    const page = await rosterAt('team-captain', 320);
    const r = await page.evaluate(() => {
        const table = document.querySelector('table.team-opponents');
        const cut = [];
        for (const link of table.querySelectorAll('tbody th a')) {
            const walker = document.createTreeWalker(link, NodeFilter.SHOW_TEXT);
            for (let text; (text = walker.nextNode());) {
                const tall = (from, to) => { const range = document.createRange(); range.setStart(text, from); range.setEnd(text, to); return range.getBoundingClientRect().height; };
                // A word, or the part up to a hyphen, is cut when it stands on two lines.
                for (const part of text.data.matchAll(/[^\s-]+-?/g)) {
                    if (tall(part.index, part.index + part[0].length) > 1.5 * tall(part.index, part.index + 1)) cut.push(part[0]);
                }
            }
        }
        const lines = (el) => { const range = document.createRange(); range.selectNodeContents(el); return new Set([...range.getClientRects()].map((x) => Math.round(x.top))).size; };
        return { over: table.parentElement.scrollWidth - table.parentElement.clientWidth, cut, broken: [...table.querySelectorAll('tbody th a')].filter((a) => lines(a) > 1).length };
    });
    assert.ok(r.over <= 1, `the table is ${r.over} px wider than its frame`);
    assert.deepEqual(r.cut, []);
    assert.ok(r.broken > 0, 'no name takes two lines, so the page shows no break');
    await page.close();
});

// A long record leaves the names less room (2027-01-01).
for (const width of [344, 360]) {
    test(`team-captain at ${width} px: beside a long record the longest word of a name stays whole`, async () => {
        const page = await rosterAt('team-captain', width);
        const seen = await page.locator('table.team-opponents').evaluate((table) => {
            for (const row of [table.tBodies[0].rows[0], table.tFoot.rows[0]]) {
                ['44', '10', '36'].forEach((number, at) => { row.querySelectorAll('td')[at].textContent = number; });
                row.querySelector('.delta').lastChild.data = '−238';
            }
            table.tFoot.querySelector('th').textContent = '11 opponents';
            const link = table.tBodies[0].querySelector('th a');
            link.textContent = 'Oberbrunner';
            const range = document.createRange();
            range.selectNodeContents(link);
            return { lines: range.getClientRects().length, over: table.parentElement.scrollWidth - table.parentElement.clientWidth };
        });
        assert.equal(seen.lines, 1);
        assert.ok(seen.over <= 1, `the table is ${seen.over} px wider than its frame`);
        await page.close();
    });
}

// The ledger of a long-running team (team-many-rated-20, 2026-11-05): "Rows
// per page" with its select on one line inside the panel, the select at the
// form height of 48 px, and the page links inside the panel too.
for (const width of [320, 375, 1280]) {
    test(`team-many-rated-20 at ${width} px: the rows choice and the page links fit the panel`, async () => {
        const page = await rosterAt('team-many-rated-20', width);
        const r = await page.evaluate(() => {
            const panel = document.querySelector('.team-rating').getBoundingClientRect();
            const box = (sel) => document.querySelector(sel).getBoundingClientRect();
            const label = box('.ledger-size__label'), select = box('.ledger-size__select'), nav = box('#team-ledger nav');
            return {
                inside: [label, select, nav].every((b) => b.left >= panel.left - 0.5 && b.right <= panel.right + 0.5),
                sameLine: Math.abs((label.top + label.bottom) / 2 - (select.top + select.bottom) / 2) < 2,
                height: select.height,
                over: document.documentElement.scrollWidth - document.documentElement.clientWidth,
            };
        });
        assert.ok(r.inside, 'something stands outside the panel');
        assert.ok(r.sameLine, 'label and select are not on one line');
        assert.ok(r.height >= 48, `the select is ${r.height} px high`);
        assert.ok(r.over <= 0, `the page scrolls sideways by ${r.over} px`);
        await page.close();
    });
}

// The league table with ratings from 1735 down to 1060 (teams-big-numbers,
// 2026-11-05): every rating and its rank image in view, the page never
// scrolls sideways.
for (const width of [320, 375, 1280]) {
    test(`teams-big-numbers at ${width} px: every rating in view`, async () => {
        const page = await rosterAt('teams-big-numbers', width);
        const r = await page.evaluate(() => {
            const frame = document.querySelector('table.standings').parentElement.getBoundingClientRect();
            const cut = [...document.querySelectorAll('table.standings tbody .col-rating .rating')]
                .filter((el) => el.getBoundingClientRect().right > frame.right + 0.5).map((el) => el.textContent);
            return { cut, over: document.documentElement.scrollWidth - document.documentElement.clientWidth };
        });
        assert.deepEqual(r.cut, []);
        assert.ok(r.over <= 0, `the page scrolls sideways by ${r.over} px`);
        await page.close();
    });
}

// Revoke as in the app (the user, 2026-12-16): the text keeps at least
// 10rem; where the button does not fit beside it, it goes under the text,
// at the row's start, instead of squeezing the text to two words a line.
for (const [width, under] of [[320, true], [375, true], [1280, false]]) {
    test(`team-captain at ${width} px: Revoke ${under ? 'under' : 'beside'} the invitation`, async () => {
        const page = await rosterAt('team-captain', width);
        const r = await page.evaluate(() => {
            for (let e = document.querySelector('.person--invitation'); e; e = e.parentElement) e.hidden = false;
            const box = (e) => e.getBoundingClientRect();
            const li = document.querySelector('.person--invitation');
            const [text, btn, avatar] = ['.person__text', 'button', '.avatar'].map((s) => box(li.querySelector(s)));
            return { under: btn.top >= text.bottom, start: Math.round(btn.left - avatar.left) };
        });
        assert.equal(r.under, under);
        if (under) assert.equal(r.start, 0, 'Revoke does not start at the row\'s start');
        await page.close();
    });
}

// A long name breaks rather than hide the numbers beside it at 320 px.
test('team-deactivate at 320 px: the longest name leaves rating and members in view', async () => {
    const page = await rosterAt('team-deactivate', 320);
    const over = await page.locator('.deactivate .table-wrap').evaluate((box) => {
        box.querySelector('tbody th').textContent = 'Cummerata, Jaskolski and Schinner of the Far North';
        return box.scrollWidth - box.clientWidth;
    });
    assert.equal(over, 0);
    await page.close();
});

// Title, tabs, what the tab shows, and the table stand close, as in the app
// (the user, 2026-12-18).
for (const file of ['teams', 'teams-inactive']) {
    for (const width of [375, 1280]) {
        test(`${file} at ${width} px: 16 px around the tabs and their text`, async () => {
            const page = await rosterAt(file, width);
            const gaps = await page.evaluate(() => {
                const boxes = ['.page-head', '.team-tabs', '.tab-lede', '.table-wrap'].map((part) => document.querySelector(part).getBoundingClientRect());
                return boxes.slice(1).map((box, i) => Math.round(box.top - boxes[i].bottom));
            });
            assert.deepEqual(gaps, [16, 16, 16]);
            await page.close();
        });
    }
}

// The notice shares nothing with the rows of "Pending invitations".
for (const width of [1280, 375, 320]) {
    test(`team-invited at ${width} px: the notice's text stands beside its icon, its title in the text's size`, async () => {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/team-invited.html`);
        const m = await page.evaluate(() => {
            const r = (s) => document.querySelector(s).getBoundingClientRect();
            const size = (s) => getComputedStyle(document.querySelector(s)).fontSize;
            return { gap: r('.alert__body').left - r('.alert__icon').right, top: r('.alert__title').top - r('.alert__icon').bottom, title: size('.alert__title'), text: size('.alert__body p') };
        });
        assert.equal(Math.round(m.gap), 12);
        assert.ok(m.top < 0, 'on one line');
        assert.equal(m.title, m.text);
        await page.close();
    });
}

// Numbers stand at the right edge of their column, as in every table (the
// user, 2026-10-09).
for (const file of ['teams', 'teams-inactive', 'teams-deactivated', 'players', 'players-search']) {
    test(`${file}: the rating ends where its heading ends`, async () => {
        const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}.html`, { waitUntil: 'load' });
        const aligned = await page.locator('table:is(.standings, .players-table) .col-rating').evaluateAll((cells) => [...new Set(cells.map((cell) => getComputedStyle(cell).textAlign))]);
        assert.deepEqual(aligned, ['end']);
    });
}

// Upright tablets (2026-12-28): both dates of the matches stand on two lines,
// the line broken between a date's two parts. The checks go by the place of a
// part in the page, never by its name: another language may put the clock
// first, or run from right to left.
const dateFaults = (page) => page.evaluate(() => {
    const faults = [];
    for (const time of document.querySelectorAll('.matches-table :is(td.col-played, td.col-entered) time')) {
        const rtl = getComputedStyle(time).direction === 'rtl';
        // Where the words of a part stand; its element also holds the drawn break.
        const words = [...time.querySelectorAll('.when__part')].map((part) => {
            const range = document.createRange();
            range.selectNodeContents(part);
            return { lines: new Set([...range.getClientRects()].map((box) => Math.round(box.top))).size, box: range.getBoundingClientRect() };
        });
        const text = time.textContent;
        if (words.length !== 2) {
            faults.push(`${text}: ${words.length} parts`);
        } else if (words.some((part) => part.lines !== 1)) {
            faults.push(`${text}: a part breaks inside`);
        } else if (words[1].box.top < words[0].box.bottom - 1) {
            faults.push(`${text}: on one line`);
        } else if (words[1].box.top - words[0].box.bottom > words[0].box.height / 2) {
            faults.push(`${text}: an empty line between the parts`);
        } else if (Math.abs((rtl ? words[1].box.right - words[0].box.right : words[1].box.left - words[0].box.left)) > 1) {
            faults.push(`${text}: the parts start at different edges`);
        }
        // Its words from left to right in the order written: an English part
        // read from right to left would say "UTC+2 20:00".
        for (const part of time.querySelectorAll('.when__part')) {
            const node = part.firstChild;
            const lefts = [...node.data.matchAll(/[^\s\u00a0]+/g)].map((word) => {
                const range = document.createRange();
                range.setStart(node, word.index);
                range.setEnd(node, word.index + word[0].length);
                return range.getBoundingClientRect().left;
            });
            if (lefts.some((left, at) => at > 0 && left <= lefts[at - 1])) faults.push(`${part.textContent}: not in the order written`);
        }
    }
    return faults;
});

// A callsign that breaks at its seams took the whole width of the column, and
// "by" before it came on top: the name reached out of its cell.
test('player-many-matches on an upright tablet: who entered a match stays in its column', async () => {
    const page = await rosterAt('player-many-matches', 768);
    for (const [name, lines] of [['maximiliane.<wbr>oberbrunner.<wbr>kuhlman', 2], ['demetris.<wbr>botsford', 1]]) {
        const seen = await page.locator('.mt__by a').evaluateAll((links, name) => {
            for (const link of links) link.innerHTML = name;
            return links.map((link) => {
                const range = document.createRange();
                range.selectNodeContents(link);
                return { past: Math.round(range.getBoundingClientRect().right - link.closest('td').getBoundingClientRect().right), lines: new Set([...range.getClientRects()].map((box) => Math.round(box.top))).size };
            });
        }, name);
        assert.ok(seen.length > 0, 'the list names who entered a match');
        assert.ok(seen.every((by) => by.past <= 0), `${name} reaches out of its cell by ${Math.max(...seen.map((by) => by.past))} px`);
        assert.ok(seen.every((by) => by.lines === lines), `${name} on ${seen[0].lines} lines`);
    }
    await page.close();
});

for (const file of ['team-captain', 'player-many-matches']) {
    test(`${file} on an upright tablet: both dates of the matches stand on two lines`, async () => {
        const page = await rosterAt(file, 768);
        const sideways = () => page.evaluate(() => { const wrap = document.querySelector('.matches-table').closest('.table-wrap'); return wrap.scrollWidth - wrap.clientWidth; });
        for (const width of [722, 768, 820, 880, 990]) {
            await page.setViewportSize({ width, height: 900 });
            await page.waitForTimeout(100);
            assert.deepEqual(await dateFaults(page), [], `at ${width} px`);
            assert.ok(await sideways() <= 0, `scrolls sideways at ${width} px`);
        }

        // From there on the played date has its one line.
        await page.setViewportSize({ width: 1000, height: 900 });
        const tops = await page.evaluate(() => [...document.querySelectorAll('.matches-table td.col-played time')].map((time) => [...time.querySelectorAll('.when__part')].map((part) => Math.round(part.getBoundingClientRect().top))));
        assert.ok(tops.length > 0 && tops.every(([first, second]) => first === second), 'played on two lines at 1000 px');

        // The rule knows no order: with the clock first, and from right to left.
        await page.setViewportSize({ width: 768, height: 900 });
        await page.evaluate(() => document.querySelectorAll('.matches-table td time').forEach((time) => {
            const parts = time.querySelectorAll('.when__part');
            if (parts.length === 2) {
                parts[0].before(parts[1], ' ');
            }
        }));
        assert.deepEqual(await dateFaults(page), [], 'the clock first');
        await page.evaluate(() => { document.documentElement.dir = 'rtl'; });
        assert.deepEqual(await dateFaults(page), [], 'from right to left');
        await page.close();
    });
}
