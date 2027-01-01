// The parts of a page stand 32 px apart, on every page and width (the user,
// 2026-12-19). Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_sections.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { chromium } from '@playwright/test';

const pages = new URL('../daylight/pages/', import.meta.url).href;
let browser;

before(async () => { browser = await chromium.launch(); });
after(() => browser.close());

// A part is named by its heading: from its top edge to the bottom of what
// stands above it.
const gaps = () => [...document.querySelectorAll('main > *, .team-cols ~ *')]
    .filter((part) => part.offsetWidth && part.matches('section, :has(> .section-head)') && part.previousElementSibling?.offsetWidth
        && !part.previousElementSibling.matches('.breadcrumb, .page-head'))
    .map((part) => `${part.className || part.id}: ${Math.round(part.getBoundingClientRect().top - part.previousElementSibling.getBoundingClientRect().bottom)}`);

for (const width of [375, 1280]) {
    test(`the parts of a page stand 32 px apart at ${width} px`, async () => {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        for (const name of ['home', 'players', 'match', 'team', 'player-many-matches', 'player-self', 'player-admin']) {
            await page.goto(`${pages}${name}.html`);
            const found = await page.evaluate(gaps);
            assert.ok(found.length, `${name} has parts`);
            assert.deepEqual(found.filter((gap) => !gap.endsWith(': 32')), [], name);
        }
        await page.close();
    });
}

test('the sentence under a heading stands 12 px below it', async () => {
    const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    for (const name of ['players', 'player-many-matches']) {
        await page.goto(`${pages}${name}.html`);
        const found = await page.locator('main :is(.section-title, .section-head) + .section-lede').evaluateAll((all) => all.map((lede) =>
            Math.round(lede.getBoundingClientRect().top - lede.previousElementSibling.getBoundingClientRect().bottom)));
        assert.ok(found.length, name);
        assert.deepEqual([...new Set(found)], [12], name);
    }
    await page.close();
});

// Small print has 14 px at least, the tab bar's words too; and the way back is
// as tall a target as in the app.
test('the zone of the times is a small line in the footer, its link blue', async () => {
    const page = await browser.newPage({ viewport: { width: 1024, height: 800 } });
    try {
        await page.goto(`${pages}players.html`);
        const zone = page.locator('.footer-meta__zone');
        assert.equal(await zone.evaluate((line) => getComputedStyle(line).fontSize), '15px');
        assert.equal(await zone.locator('a').evaluate((link) => getComputedStyle(link).color), 'rgb(45, 62, 201)');
    } finally {
        await page.close();
    }
});

test('the paragraphs of a news entry stand apart', async () => {
    const page = await browser.newPage({ viewport: { width: 1024, height: 800 } });
    try {
        await page.goto(`${pages}news.html`);
        const gaps = await page.locator('.news-item .user-content > :not(h2, h3, h4, h5, h6) + *').evaluateAll((parts) => parts.map((part) => parseFloat(getComputedStyle(part).marginBlockStart)));
        assert.ok(gaps.length > 0);
        assert.deepEqual(gaps.filter((gap) => gap < 12), []);
    } finally {
        await page.close();
    }
});

test('a list in written text has one indent on every page', async () => {
    const page = await browser.newPage({ viewport: { width: 375, height: 800 } });
    try {
        for (const [name, text] of [['home', '.news-entry__text'], ['news', '.news-item .user-content'], ['team-captain', '.description']]) {
            await page.goto(`${pages}${name}.html`);
            const indents = await page.locator(text).first().evaluate((el) => {
                el.innerHTML = '<ul><li>One</li></ul><ol><li>One</li></ol>';
                return [...el.children].map((list) => parseFloat(getComputedStyle(list).paddingInlineStart) / parseFloat(getComputedStyle(list).fontSize));
            });
            assert.deepEqual(indents, [1.25, 1.25], name);
        }
    } finally {
        await page.close();
    }
});

test('a quote in a news entry has a line at its side', async () => {
    const page = await browser.newPage({ viewport: { width: 375, height: 800 } });
    try {
        await page.goto(`${pages}news.html`);
        const quote = page.locator('.news-item .user-content blockquote').first();
        assert.deepEqual(await quote.evaluate((el) => {
            const style = getComputedStyle(el);
            return [style.borderInlineStartWidth, style.paddingInlineStart, style.marginInlineStart];
        }), ['4px', '16px', '0px']);
    } finally {
        await page.close();
    }
});

test('at 1024 px every entry of the menu stays on one line', async () => {
    const page = await browser.newPage({ viewport: { width: 1024, height: 800 } });
    try {
        await page.goto(`${pages}players.html`);
        const lines = await page.locator('.site-nav__link').evaluateAll((links) => links.filter((link) => link.offsetWidth).map((link) => {
            const range = document.createRange();
            range.selectNodeContents(link.lastChild);
            return range.getClientRects().length;
        }));
        assert.equal(lines.length, 6);
        assert.deepEqual(lines, lines.map(() => 1));
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), 1024);
    } finally {
        await page.close();
    }
});

test('the buttons of a form stand 32 px under its last part', async () => {
    const page = await browser.newPage({ viewport: { width: 375, height: 800 } });
    try {
        for (const name of ['message-compose', 'team-edit', 'email-notifications-off', 'email-notifications-sent']) {
            await page.goto(`${pages}${name}.html`);
            assert.equal(await page.locator('main .form-actions').evaluate((actions) => Math.round(
                actions.firstElementChild.getBoundingClientRect().top - actions.previousElementSibling.getBoundingClientRect().bottom)), 32, name);
        }
    } finally {
        await page.close();
    }
});

test('the teams of the match form stand 32 px apart, as every part of a page', async () => {
    const page = await browser.newPage({ viewport: { width: 375, height: 800 } });
    try {
        await page.goto(`${pages}match-edit-limit.html`);
        assert.equal(await page.locator('.side-form').evaluateAll(([a, b]) => Math.round(b.getBoundingClientRect().top - a.getBoundingClientRect().bottom)), 32);
    } finally {
        await page.close();
    }
});

test('a long name without a space breaks in the breadcrumb at 320 px', async () => {
    const page = await browser.newPage({ viewport: { width: 320, height: 800 } });
    try {
        await page.goto(`${pages}team-edit.html`);
        assert.equal(await page.locator('.breadcrumb a').last().evaluate((link) => {
            link.textContent = 'x'.repeat(50);
            return document.documentElement.scrollWidth;
        }), 320);
    } finally {
        await page.close();
    }
});

test('the tab bar has words of 14 px that fit, and the breadcrumb 40 px links', async () => {
    for (const width of [320, 375]) {
        const page = await browser.newPage({ viewport: { width, height: 800 } });
        await page.goto(`${pages}player-many-matches.html`);
        const words = await page.locator('.site-nav__item--primary .site-nav__link, .site-nav__toggle').evaluateAll((all) => all.filter((link) => link.offsetWidth).map((link) => ({
            size: getComputedStyle(link).fontSize, fits: link.scrollWidth <= link.clientWidth, lines: Math.round(link.getBoundingClientRect().height),
        })));
        assert.equal(words.length, 5);
        for (const word of words) assert.deepEqual(word, { size: '14px', fits: true, lines: 64 }, `at ${width} px`);
        assert.equal(await page.locator('.breadcrumb a').first().evaluate((link) => link.getBoundingClientRect().height), 40);
        await page.close();
    }
});

// What the app had right (2026-12-19).
test('search labels, notes, and choices keep the distances of every form', async () => {
    const page = await browser.newPage({ viewport: { width: 375, height: 800 } });
    const gap = (above, below) => page.evaluate(([a, b]) => Math.round(document.querySelector(b).getBoundingClientRect().top - document.querySelector(a).getBoundingClientRect().bottom), [above, below]);
    for (const name of ['matches-search-none', 'players-search-none']) {
        await page.goto(`${pages}${name}.html`);
        const label = await page.locator('main form label').first().evaluate((el) => [getComputedStyle(el).fontSize, getComputedStyle(el).fontWeight]);
        assert.deepEqual(label, ['15px', '500'], name);
        assert.equal(await gap('main h2', 'main h2 + p'), 12, name);
    }
    await page.goto(`${pages}player-invite.html`);
    assert.equal(await gap('.confirm__list', 'label[for=note]'), 32);
    assert.equal(await gap('#note-hint', 'main button[type=submit]'), 24);
    assert.ok(await page.locator('#note').evaluate((el) => el.offsetHeight) < 110, 'three lines');
    await page.goto(`${pages}match-create.html`);
    assert.equal(await gap('.choice-row legend', '.choice-row .color-choices'), 8);
    await page.goto(`${pages}message.html`);
    assert.equal(await gap('.message__subject', '.message__meta'), 12);
    await page.setViewportSize({ width: 320, height: 800 });
    assert.ok(await page.locator('.recipient__kind').first().evaluate((el) => el.offsetHeight) < 30, '"team" stays one word at 320 px');
    await page.close();
});

// README "Actions: the red one's distance when the row wraps" (2026-12-17).
test('a red action on a line of its own starts at the left edge', async () => {
    const page = await browser.newPage({ viewport: { width: 320, height: 800 } });
    for (const [name, row] of [['message', '.message__actions'], ['match-admin', '.match__actions']]) {
        await page.goto(`${pages}${name}.html`);
        const [indent, gap] = await page.locator(row).evaluate((actions) => {
            const red = actions.querySelector('.btn--danger');
            return [parseFloat(getComputedStyle(red).marginInlineStart), parseFloat(getComputedStyle(red.previousElementSibling).marginInlineEnd)];
        });
        assert.deepEqual([indent, gap], [0, 12], name);
    }
    await page.close();
});

test('a hint stands 8 px under its choices, a sentence 24 px above the first field', async () => {
    const page = await browser.newPage({ viewport: { width: 375, height: 800 } });
    const gap = (above, below) => page.evaluate(([a, b]) => Math.round(document.querySelector(b).getBoundingClientRect().top - document.querySelector(a).getBoundingClientRect().bottom), [above, below]);
    await page.goto(`${pages}match-create.html`);
    assert.equal(await gap('.choice-cards', '.choice-cards + .field__hint'), 8);
    await page.goto(`${pages}player-edit-admin.html`);
    assert.equal(await gap('.form-section > .section-lede', '.section-lede + .field'), 24);
    await page.close();
});

test('the arrow of the quoted message stands beside its text, however long the subject', async () => {
    const page = await browser.newPage({ viewport: { width: 320, height: 800 } });
    await page.goto(`${pages}message-reply.html`);
    const beside = await page.locator('.quoted__summary').evaluate((summary) => {
        summary.querySelector('.quoted__subject').textContent = 'A subject so long that it takes more than one line on a phone';
        const [box, arrow, subject] = [summary, summary.querySelector('.quoted__toggle'), summary.querySelector('.quoted__subject')].map((el) => el.getBoundingClientRect());
        return [Math.round((arrow.top + arrow.bottom) / 2 - (box.top + box.bottom) / 2), subject.right <= arrow.left, Math.round(box.right - arrow.right)];
    });
    assert.deepEqual(beside, [0, true, 20]);
    await page.close();
});

test('a search\'s fields are as tall as its button, as in the app', async () => {
    for (const width of [320, 1280]) {
        const page = await browser.newPage({ viewport: { width, height: 800 } });
        for (const name of ['players-search', 'matches-search-team']) {
            await page.goto(`${pages}${name}.html`);
            const heights = await page.locator(':is(.player-search, .match-search) :is(.input, .select, .btn)').evaluateAll((all) => all.map((el) => Math.round(el.getBoundingClientRect().height)));
            assert.deepEqual([...new Set(heights)], [52], `${name} at ${width}`);
        }
        await page.close();
    }
});

// The user, 2026-12-26: on phones and tablets "Your team" is short, and its
// room is kept while it loads, with or without a team.
test('"Latest results" stays in place while "Your team" loads', async () => {
    for (const width of [320, 375, 390, 412, 768, 1000]) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        const tops = [];
        for (const name of ['home-loading', 'home', 'home-admin']) {
            await page.goto(`${pages}${name}.html`);
            tops.push(await page.evaluate(() => Math.round(document.querySelector('.home-results').getBoundingClientRect().top
                - document.querySelector('.home-your-team').getBoundingClientRect().top)));
        }
        assert.deepEqual(new Set(tops).size, 1, `at ${width}: ${tops}`);
        await page.close();
    }
});

test('"Your team" is short beside nothing, and full beside "Latest results"', async () => {
    const page = await browser.newPage();
    await page.goto(`${pages}home.html`);
    for (const [width, short] of [[320, true], [1023, true], [1024, false], [1280, false]]) {
        await page.setViewportSize({ width, height: 900 });
        assert.deepEqual([await page.locator('.your-team__summary').isVisible(), await page.locator('.your-team__details').isVisible()], [short, !short], `at ${width}`);
    }
    await page.close();
});

// The user, 2026-12-28: the link beside a heading is a tall target, and does
// not push the heading.
test('a link beside a heading does not move it', async () => {
    for (const width of [320, 402, 768, 1024, 1280]) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        await page.goto(`${pages}home.html`);
        const heads = await page.locator('main .section-head').evaluateAll((all) => all.map((head) => {
            const title = head.querySelector('.section-head__title').getBoundingClientRect();
            const next = head.nextElementSibling.getBoundingClientRect();
            const link = head.querySelector('.section-head__more')?.getBoundingClientRect();
            return { top: title.top, below: next.top - title.bottom, tall: link?.height ?? 44, over: link ? link.bottom - next.top : 0 };
        }));
        assert.equal(heads.length, 3);
        for (const { below, tall, over } of heads) {
            assert.ok(Math.abs(below - 12) <= 1.5, `${below} px under a heading at ${width}`);
            assert.ok(tall >= 44 && over <= 1, `the target at ${width}: ${tall} px, ${over} px over the content`);
        }
        if (width >= 1024) assert.ok(Math.abs(heads[1].top - heads[2].top) <= 1, `one height at ${width}`);
        await page.close();
    }
});

test('nothing covers the frame of a focused link beside a heading', async () => {
    const page = await browser.newPage({ viewport: { width: 402, height: 900 } });
    await page.goto(`${pages}home.html`);
    const link = page.locator('.news-strip .section-head__more');
    await page.locator('main .home-intro__actions a').last().focus();
    await page.keyboard.press('Tab');
    assert.ok(await link.evaluate((el) => el === document.activeElement));
    const box = await link.boundingBox();
    const [offset, width] = await link.evaluate((el) => [getComputedStyle(el).outlineOffset, getComputedStyle(el).outlineWidth].map(parseFloat));
    const clip = { x: box.x + 12, y: box.y + box.height + offset, width: box.width - 24, height: width };
    const seen = await page.screenshot({ clip });
    await page.locator('.news-feed').evaluate((feed) => { feed.style.visibility = 'hidden'; });
    assert.ok(seen.equals(await page.screenshot({ clip })));
    await page.close();
});

test('the heading of a form card stands 16 px above its first field', async () => {
    const page = await browser.newPage({ viewport: { width: 768, height: 900 } });
    for (const name of ['match-create-start', 'match-edit-3', 'team-edit']) {
        await page.goto(`${pages}${name}.html`);
        const found = await page.locator('main :is(.form-section__legend, .side-form__legend)').evaluateAll((all) => all.map((legend) =>
            `${legend.textContent.trim()}: ${Math.round(legend.nextElementSibling.getBoundingClientRect().top - legend.getBoundingClientRect().bottom)}`));
        assert.ok(found.length, name);
        assert.deepEqual(found.filter((gap) => !gap.endsWith(': 16')), [], name);
    }
    await page.close();
});

// At 768 px the sentence of the first card breaks, so the second is stretched.
test('the sentence of a choice stays under its title when the card beside it is taller', async () => {
    const page = await browser.newPage({ viewport: { width: 768, height: 900 } });
    await page.goto(`${pages}match-create-start.html`);
    const gaps = await page.locator('.choice-card').evaluateAll((all) => all.map((card) => {
        const [title, text] = ['.choice-card__title', '.choice-card__text'].map((part) => {
            const words = document.createRange();
            words.selectNodeContents(card.querySelector(part));
            return words.getBoundingClientRect();
        });
        return Math.round(text.top - title.bottom);
    }));
    assert.equal(gaps.length, 2);
    assert.equal(gaps[1], gaps[0]);
    await page.close();
});

test('the way off a deactivated team is as wide as its words, 12 px under them', async () => {
    for (const width of [320, 1280]) {
        const page = await browser.newPage({ viewport: { width, height: 800 } });
        await page.goto(`${pages}home-team-deactivated.html`);
        const [gap, narrower] = await page.locator('.your-team--deactivated').evaluate((box) => {
            const [text, button] = [box.querySelector('p'), box.querySelector('.btn')].map((el) => el.getBoundingClientRect());
            return [Math.round(button.top - text.bottom), button.width < text.width];
        });
        assert.deepEqual([gap, narrower], [12, true], `at ${width}`);
        await page.close();
    }
});

test('the column "Last rating" keeps its name on one line', async () => {
    const page = await browser.newPage({ viewport: { width: 320, height: 800 } });
    await page.goto(`${pages}teams-deactivated.html`);
    const [lines, wide] = await page.locator('th.col-rating').evaluate((th) => {
        const range = document.createRange();
        range.selectNodeContents(th);
        return [range.getClientRects().length, document.documentElement.scrollWidth];
    });
    assert.deepEqual([lines, wide], [1, 320]);
    await page.close();
});

test('the groups of "Online now" have as much room above their line as below', async () => {
    const page = await browser.newPage({ viewport: { width: 375, height: 800 } });
    await page.goto(`${pages}players.html`);
    const rooms = await page.locator('.online-group').evaluateAll((groups) => groups.slice(1).map((group, i) => Math.round(group.getBoundingClientRect().top - groups[i].getBoundingClientRect().bottom)));
    assert.deepEqual([...new Set(rooms)], [0]);
    await page.close();
});

test('under "Members" pictures stand below the heading, "Captain" below the name', async () => {
    for (const width of [375, 1280]) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        try {
            await page.goto(`${pages}team-edit.html`);
            const found = await page.locator('.members').evaluate((box) => {
                const at = (part) => box.querySelector(part).getBoundingClientRect();
                return {
                    indent: Math.round(at('.avatar').left - at('h2').left),
                    captain: Math.round(at('.tag--captain').left - at('.person__name').left),
                    note: Math.round(at('.members__note').top - at('h2').bottom),
                    list: Math.round(at('.people').top - at('.members__note').bottom),
                };
            });
            if (width > 375) delete found.captain; // at the end of the line there
            assert.deepEqual(found, { indent: 0, ...(width > 375 ? {} : { captain: 0 }), note: 16, list: 8 }, `${width} px`);
        } finally {
            await page.close();
        }
    }
});

// The window is low, so no page is shorter than it; a link's line is up to
// 3 px higher than its letters.
for (const width of [375, 1280]) {
    test(`the footer stands 64 px under the page, whatever comes last, at ${width} px`, async () => {
        const page = await browser.newPage({ viewport: { width, height: 300 } });
        try {
            const off = [];
            for (const name of ['home', 'news', 'teams', 'team', 'team-edit', 'team-deactivate', 'players', 'player-admin', 'player-edit-admin', 'matches', 'match',
                'match-create', 'match-delete', 'messages', 'message', 'message-compose', 'bans', 'bans-none', 'invitations', 'email-notifications-start',
                'invitations-none', 'matches-search-none']) {
                await page.goto(`${pages}${name}.html`);
                const room = await page.evaluate(() => {
                    const main = document.querySelector('main');
                    const last = Math.max(...[...main.querySelectorAll('*')].filter((el) => {
                      const { position, borderBottomWidth, backgroundColor } = getComputedStyle(el);
                      return el.checkVisibility({ visibilityProperty: true }) && !['absolute', 'fixed'].includes(position) && !el.closest('.visually-hidden')
                        && !el.parentElement.closest('.table-wrapper, .table-wrap') && (!el.children.length || borderBottomWidth !== '0px' || backgroundColor !== 'rgba(0, 0, 0, 0)');
                    }).map((el) => el.getBoundingClientRect().bottom));
                    return Math.round(document.querySelector('.site-footer').getBoundingClientRect().top - last);
                });
                if (Math.abs(room - 64) > 3) off.push(`${name}: ${room}`);
            }
            assert.deepEqual(off, []);
        } finally {
            await page.close();
        }
    });
}

test('a list in written text has the same marks on every page, also where the entries are a list themselves', async () => {
    const page = await browser.newPage();
    for (const name of ['home', 'news']) {
        await page.goto(`${pages}${name}.html`);
        const marks = await page.locator('main .user-content ul').evaluateAll((lists) => lists.map((list) => getComputedStyle(list).listStyleType));
        assert.ok(marks.length, name);
        assert.deepEqual([...new Set(marks)], ['disc'], name);
    }
    await page.close();
});

test('a callsign of 31 characters without a space stays inside its card on the narrowest phone', async () => {
    const page = await browser.newPage({ viewport: { width: 320, height: 800 } });
    for (const [name, place] of [['player', '.card__title > span'], ['team', '.person--invitation .person__also .nobr'], ['players', '.player-chip__name']]) {
        await page.goto(`${pages}${name}.html`);
        const past = await page.locator(place).first().evaluate((el) => {
            [...el.childNodes].find((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim()).textContent = 'W'.repeat(31);
            const range = document.createRange();
            range.selectNodeContents(el);
            const card = el.closest('.player-chip, .card, .team-panel');
            return Math.round(range.getBoundingClientRect().right - card.getBoundingClientRect().right + parseFloat(getComputedStyle(card).paddingRight));
        });
        assert.ok(past <= 0, `${name}: ${past} px past the edge`);
    }
    await page.close();
});

test('the rating a match led to ends at the right edge of its column, under its heading', async () => {
    const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    for (const name of ['team', 'player-many-matches']) {
        await page.goto(`${pages}${name}.html`);
        const sides = await page.locator('.matches-table .col-change').evaluateAll((all) => [...new Set(all.map((cell) => getComputedStyle(cell).textAlign))]);
        assert.deepEqual(sides, ['end'], name);
    }
    await page.close();
});

test('"Skip to content" shows as a button in the corner', async () => {
    const page = await browser.newPage({ viewport: { width: 375, height: 800 } });
    await page.goto(`${pages}teams.html`);
    const link = page.locator('.skip-link');
    assert.ok((await link.boundingBox()).y < -40, 'out of sight without the focus');
    await page.keyboard.press('Tab');
    const box = await link.boundingBox();
    assert.deepEqual([box.x, box.y, box.height], [8, 8, 44]);
    assert.deepEqual(await link.evaluate((el) => { const { backgroundColor, textDecorationLine, fontWeight } = getComputedStyle(el); return [backgroundColor, textDecorationLine, fontWeight]; }), ['rgb(255, 140, 36)', 'none', '700']);
    await page.close();
});

test('the tags are equally bold, a subject is as large as its sender, and an invitation keeps to the edge', async () => {
    const page = await browser.newPage({ viewport: { width: 1280, height: 800 } });
    const look = (part, property) => page.locator(part).first().evaluate((el, name) => getComputedStyle(el)[name], property);
    await page.goto(`${pages}players.html`);
    assert.equal(await look('.you-tag', 'fontWeight'), '700');
    await page.goto(`${pages}messages.html`);
    assert.equal(await look('.message-item__subject', 'fontSize'), await look('.message-item__from', 'fontSize'));
    await page.goto(`${pages}team-admin.html`);
    assert.equal(await look('.person--invitation', 'paddingInlineStart'), '0px');
    await page.close();
});

// In the app a tap on a time shows it in UTC; in a link, and for an age, it does not.
test('a time has a dotted line, but not in a link, and not as an age', async () => {
    const page = await browser.newPage({ viewport: { width: 1280, height: 800 } });
    const line = (part) => page.locator(part).first().evaluate((el) => { const { textDecorationLine, textDecorationStyle } = getComputedStyle(el); return textDecorationLine === 'none' ? 'none' : textDecorationStyle; });
    for (const [name, part, expected] of [
        ['matches', '.match-table time', 'none'],
        ['player', '[aria-labelledby="player-matches-title"] td time', 'dotted'],
        ['players', '.players-table td time', 'dotted'],
        ['team-visitor', '.ago time', 'none'],
        ['team-admin', '.person--invitation time', 'none'],
        ['messages', '.message-item time', 'none'],
        ['home', '.news-entry__meta time', 'dotted'],
    ]) {
        await page.goto(`${pages}${name}.html`);
        assert.equal(await line(part), expected, name);
    }
    await page.close();
});

test('on phones the date a match was played has one line, under the match', async () => {
    const page = await browser.newPage({ viewport: { width: 375, height: 800 } });
    await page.goto(`${pages}team.html`);
    const lines = await page.locator('.matches-table .mt__when time').evaluateAll((times) => times.map((time) => {
        const range = document.createRange();
        range.selectNodeContents(time);
        return new Set([...range.getClientRects()].map((r) => Math.round(r.top))).size;
    }));
    assert.ok(lines.length > 0);
    assert.deepEqual([...new Set(lines)], [1]);
    await page.close();
});

test('the theme select in the footer is easy to hit, as in the app', async () => {
    const page = await browser.newPage({ viewport: { width: 390, height: 900 } });
    await page.goto(`${pages}teams.html`);
    const { height } = await page.locator('.theme-picker select').boundingBox();
    assert.ok(height >= 44, `${height} px high`);
    await page.close();
});

test('the page of a season keeps the distances and columns of the app', async () => {
    const page = await browser.newPage({ viewport: { width: 1200, height: 900 } });
    await page.goto(`${pages}seasons.html`);
    const widths = (table) => page.locator(`.${table} thead th`).evaluateAll((all) => Object.fromEntries(all.map((th) => [th.textContent, Math.round(th.getBoundingClientRect().width)])));
    const teams = await widths('season-standings');
    assert.deepEqual([teams.W, teams.D, teams.L], [104, 104, 104]);
    assert.ok(teams.Points < 80 && teams.Played < 80, JSON.stringify(teams));
    for (const table of ['season-maps', 'season-players']) {
        const { Official, Fun } = await widths(table);
        assert.ok(Official < 80 && Fun < 60, `${table}: ${Official}, ${Fun}`);
    }
    // A card without a title inside, as the record of a team.
    const [card, figures] = [await page.locator('.season-stats').boundingBox(), await page.locator('.season-stats .stats').boundingBox()];
    assert.equal(Math.round(figures.x - card.x), 21);
    assert.equal(Math.round(card.height - figures.height), 37);
    // Two lines of a name belong together.
    const line = (part) => page.locator(part).first().evaluate((el) => { const s = getComputedStyle(el); return Math.round(10 * parseFloat(s.lineHeight) / parseFloat(s.fontSize)) / 10; });
    assert.equal(await line('.season-standings tbody .col-name'), 1.3);
    await page.close();
});

for (const width of [320, 402, 768, 1280]) {
    test(`the footer has 24 px above and below what it says at ${width} px`, async () => {
        const page = await browser.newPage({ viewport: { width, height: 800 } });
        await page.goto(`${pages}teams.html`);
        const room = await page.locator('.site-footer').evaluate((footer) => {
            const link = footer.querySelector('.site-footer__pages a');
            const letters = document.createRange();
            letters.selectNodeContents(link);
            const [box, words, theme] = [footer, letters, footer.querySelector('select')].map((el) => el.getBoundingClientRect());
            return { above: words.top - box.top - footer.clientTop, below: Math.round(box.bottom - theme.bottom), target: Math.round(link.getBoundingClientRect().height) };
        });
        assert.deepEqual([room.below, room.target], [24, 44]);
        // From the edge to the letters, not to the taller touch target.
        assert.ok(Math.abs(room.above - 24) <= 2, `${room.above} px above the links`);
        await page.close();
    });
}

test('the sentence of an empty list stands 16 px under a title without a sentence, as a list does', async () => {
    const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    await page.goto(`${pages}maps-none.html`);
    const [head, empty] = [await page.locator('.page-head').boundingBox(), await page.locator('.site-main > .empty').boundingBox()];
    assert.equal(Math.round(empty.y - head.y - head.height), 16);
    await page.close();
});

test('the tab bar is not printed', async () => {
    const page = await browser.newPage({ viewport: { width: 794, height: 1000 } });
    await page.goto(`${pages}teams.html`);
    assert.equal(await page.locator('.site-nav').isVisible(), true);
    await page.emulateMedia({ media: 'print' });
    assert.deepEqual([await page.locator('.site-nav').isVisible(), await page.locator('main h1').isVisible()], [false, true]);
    assert.equal(await page.evaluate(() => getComputedStyle(document.body).paddingBottom), '0px', 'no room left for it');
    await page.close();
});
