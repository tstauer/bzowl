// Form fields stay inside their card on a phone: no field reaches into the
// card's padding or past its edge, whatever its content wants (the date field
// at 320 px did, 2026-11-05). Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_forms.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile, readdir } from 'node:fs/promises';
import { extname, join, normalize } from 'node:path';
import { chromium, webkit } from '@playwright/test';

const root = new URL('..', import.meta.url).pathname;
const types = { '.html': 'text/html', '.css': 'text/css', '.js': 'text/javascript', '.svg': 'image/svg+xml', '.png': 'image/png', '.woff2': 'font/woff2' };
let server;
let browser;
const port = 8176;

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

// Each field's right edge against the content edge of the nearest box that
// draws itself (a border or a background): its card.
const pastTheCard = () => {
    const out = [];
    for (const field of document.querySelectorAll('input:not([type=hidden]), select, textarea')) {
        const r = field.getBoundingClientRect();
        if (!r.width) continue;
        let card = field.parentElement;
        for (; card && card !== document.body; card = card.parentElement) {
            const cs = getComputedStyle(card);
            if (cs.borderRightWidth !== '0px' || cs.backgroundColor !== 'rgba(0, 0, 0, 0)') break;
        }
        if (!card || card === document.body) continue;
        const cs = getComputedStyle(card);
        const edge = card.getBoundingClientRect().right - parseFloat(cs.borderRightWidth) - parseFloat(cs.paddingRight);
        if (r.right > edge + 0.5) out.push(`${field.name || field.id || field.type} +${Math.round(r.right - edge)} px`);
    }
    return out;
};

const pages = (await readdir(join(root, 'daylight/pages'))).filter((f) => f.endsWith('.html') && !f.startsWith('mockup-'));

for (const width of [320, 375]) {
    test(`at ${width} px every form field stays inside its card`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
        const bad = [];
        for (const file of pages) {
            await page.goto(`http://127.0.0.1:${port}/daylight/pages/${file}`, { waitUntil: 'load' });
            await page.evaluate(() => document.fonts.ready);
            for (const field of await page.evaluate(pastTheCard)) bad.push(`${file}: ${field}`);
        }
        assert.deepEqual(bad, []);
        await page.close();
    });
}

// Fields look as in the app (the user, 2026-12-16, after nine AI-played
// roles split 5 to 4 for the bolder look): labels at the hint's size in
// medium weight, 1 px Control borders, a Control-grey arrow, 8 px between
// label, field and hint, 24 px before the next label.
for (const width of [375, 1280]) {
    test(`at ${width} px fields look as in the app`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/team-edit.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        const got = await page.evaluate(() => {
            const r = (e) => e.getBoundingClientRect();
            const [name, captain] = [document.getElementById('name'), document.getElementById('captain')];
            const label = document.querySelector('label[for=name]');
            const hint = name.closest('.field').querySelector('.field__hint');
            const next = document.querySelector('label[for=captain]');
            return {
                label: `${getComputedStyle(label).fontSize} ${getComputedStyle(label).fontWeight}`,
                border: getComputedStyle(name).borderTopWidth,
                arrowIsUltramarine: getComputedStyle(captain).backgroundImage.includes('2d3ec9'),
                labelToField: Math.round(r(name).top - r(label).bottom),
                fieldToHint: Math.round(r(hint).top - r(name).bottom),
                hintToNextLabel: Math.round(r(next).top - r(hint).bottom),
            };
        });
        assert.deepEqual(got, { label: '15px 500', border: '1px', arrowIsUltramarine: false, labelToField: 8, fieldToHint: 8, hintToNextLabel: 24 });
        await page.close();
    });
}

// A section heading stands 16 px above its first field, closer than the
// 24 px between fields, as in the app (the user, 2026-12-17).
for (const width of [375, 1280]) {
    test(`at ${width} px a section heading stands 16 px above its first field`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/team-edit.html`, { waitUntil: 'load' });
        await page.evaluate(() => document.fonts.ready);
        const gap = await page.evaluate(() => {
            const section = document.querySelector('fieldset.form-section');
            return Math.round(section.querySelector('label').getBoundingClientRect().top - section.querySelector('legend').getBoundingClientRect().bottom);
        });
        assert.equal(gap, 16);
        await page.close();
    });
}

// The title stands 16 px under the breadcrumb and 16 px above the form at
// every width, as in the app (the user, 2026-12-17).
for (const width of [320, 375, 1280]) {
    test(`at ${width} px a page title has 16 px above and below`, async () => {
        const page = await (await browser.newContext({ viewport: { width, height: 900 } })).newPage();
        for (const name of ['match-create', 'message-compose', 'player-edit', 'team-deactivate', 'match-delete', 'message-reply']) {
            await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
            await page.evaluate(() => document.fonts.ready);
            const got = await page.evaluate(() => {
                const box = (el) => el.getBoundingClientRect();
                const title = document.querySelector('main h1');
                return [box(title).top - box(document.querySelector('main .breadcrumb')).bottom,
                    box(title.closest('.page-head').nextElementSibling).top - box(title).bottom].map(Math.round);
            });
            assert.deepEqual(got, [16, 16], name);
        }
        await page.close();
    });
}

// Browsers draw square corners around a round button, and the whole card is
// what a click hits (the user, 2026-12-19).
test('match-create: a choice has the focus frame around its whole card', async () => {
    const page = await (await browser.newContext({ viewport: { width: 320, height: 800 } })).newPage();
    await page.goto(`http://127.0.0.1:${port}/daylight/pages/match-create.html`, { waitUntil: 'load' });
    for (const card of ['.choice-card', '.color-choice']) {
        await page.keyboard.press('Tab');
        await page.locator(`${card} input`).first().focus();
        const [frame, own] = await page.locator(card).first().evaluate((label) => [label, label.querySelector('input')].map((element) => {
            const style = getComputedStyle(element);
            return `${style.outlineStyle} ${style.outlineWidth} ${style.outlineOffset}`;
        }));
        assert.equal(frame, 'solid 3px 2px', card);
        assert.match(own, /^none/, card);
    }
});

// Safari drops the float of a legend in a grid, and puts the legend on the
// frame of its card.
test('the heading of a form card stands in the card, not on its frame, in Safari too', async () => {
    const safari = await webkit.launch();
    try {
        for (const name of ['player-edit-admin', 'match-create', 'team-reactivate']) {
            const page = await safari.newPage();
            await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
            const tops = await page.locator('.form-section > legend, .side-form > legend')
                .evaluateAll((legends) => legends.map((legend) => Math.round(legend.getBoundingClientRect().top - legend.parentElement.getBoundingClientRect().top)));
            assert.ok(tops.length > 0, name);
            assert.deepEqual(tops.filter((top) => top < 20), [], name);
        }
    } finally {
        await safari.close();
    }
});

test('the field for a picture is as high as the other fields', async () => {
    for (const width of [402, 1280]) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        for (const name of ['player-edit-admin', 'team-edit']) {
            await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
            const height = (field) => page.locator(field).first().evaluate((input) => input.getBoundingClientRect().height);
            assert.equal(await height('input[type="file"]'), await height('input.input:not([type="file"])'), `${name}, ${width} px`);
        }
        await page.close();
    }
});

// A phone's keyboard writes "Cap" for "cap" and turns a callsign it does not
// know into a word.
test('the keyboard leaves a name as it is typed', async () => {
    const page = await browser.newPage();
    for (const [name, field] of [['message-compose', '#to'], ['match-create', '#players1'], ['match-create-map', '#map-name'], ['player-edit-admin', '#username'], ['players', '#player-q'], ['matches', '#match-team'], ['matches', '#match-against']]) {
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
        const got = await page.locator(field).evaluate((input) => ['autocapitalize', 'autocorrect', 'spellcheck'].map((attribute) => input.getAttribute(attribute)));
        assert.deepEqual(got, ['none', 'off', 'false'], `${name} ${field}`);
    }
    await page.close();
});

// An iPhone draws its own date field, which adds its padding to the width and
// runs out of the card. No browser here does, so the test asks for the rule.
test('a date field is drawn like the other fields', async () => {
    const page = await browser.newPage();
    for (const [name, field] of [['match-create', '#when'], ['player-ban', '#last-day']]) {
        await page.goto(`http://127.0.0.1:${port}/daylight/pages/${name}.html`, { waitUntil: 'load' });
        assert.equal(await page.locator(field).evaluate((input) => getComputedStyle(input).appearance), 'none', name);
    }
    await page.close();
});
