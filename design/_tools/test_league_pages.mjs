// The league's own pages follow the rules of every page (docs/design/daylight.md).
// Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_league_pages.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { chromium } from '@playwright/test';

const pages = new URL('../daylight/pages/', import.meta.url).href;
let browser;

before(async () => { browser = await chromium.launch(); });
after(() => browser.close());

const each = async (names, look, widths = [375, 1280]) => {
    for (const width of widths) {
        const page = await browser.newPage({ viewport: { width, height: 900 } });
        for (const name of names) {
            await page.goto(`${pages}${name}.html`);
            await look(page, `${name} at ${width} px`, width);
        }
        await page.close();
    }
};

test('what a title names stands 16 px under it', async () => {
    await each(['pages', 'rules', 'rules-admin', 'rules-edit', 'rules-edit-first', 'rules-edit-conflict', 'rules-version', 'rules-version-old', 'home-text-edit', 'page-add'], async (page, name) => {
        assert.equal(await page.evaluate(() => {
            const head = document.querySelector('main .page-head');
            return Math.round(head.nextElementSibling.getBoundingClientRect().top - head.getBoundingClientRect().bottom);
        }), 16, name);
    });
});

test('a form with plain fields is 48rem wide at most, alone or without a preview', async () => {
    await each(['page-add', 'page-add-taken', 'page-rename', 'rules-rename', 'rules-edit'], async (page, name) => {
        await page.evaluate(() => document.querySelectorAll('.text-edit__beside').forEach((box) => { box.hidden = true; }));
        assert.equal(await page.locator('.form-section').first().evaluate((box) => box.getBoundingClientRect().width), 768, name);
    }, [1280]);
});

test('the name of a page is bold in its row, and the lines under it are alike', async () => {
    await each(['pages'], async (page, name, width) => {
        assert.equal(await page.locator('tbody th > a').first().evaluate((link) => getComputedStyle(link).fontWeight), '700', name);
        const lines = await page.locator(width < 768 ? '.league-pages__state, tbody .row-meta' : '.league-pages__state').evaluateAll((all) => all.map((line) => getComputedStyle(line).fontSize));
        assert.deepEqual([...new Set(lines)], ['14px'], name);
    });
});

test('an error under a field has its icon', async () => {
    await each(['page-add-taken'], async (page, name) => {
        assert.equal(await page.locator('.field__error svg').count(), 1, name);
        assert.equal(await page.locator('#address').evaluate((input) => getComputedStyle(input).borderTopColor), 'rgb(196, 43, 43)', name);
    });
});

test('the text stands on a card like every other', async () => {
    await each(['rules', 'rules-admin'], async (page, name, width) => {
        assert.equal(await page.locator('.league-page').evaluate((card) => getComputedStyle(card).padding), width < 768 ? '20px' : '28px', name);
    });
});

test('a heading in the welcome text belongs to what follows it, and the preview looks the same', async () => {
    const look = (box) => [...box.querySelectorAll('h2')].map((heading) => {
        const { fontSize, color } = getComputedStyle(heading);
        const { top, bottom } = heading.getBoundingClientRect();
        return [fontSize, color, Math.round(top - heading.previousElementSibling.getBoundingClientRect().bottom), Math.round(heading.nextElementSibling.getBoundingClientRect().top - bottom)];
    });
    await each(['home-own-text', 'home-admin', 'home-text-edit'], async (page, name) => {
        const text = page.locator('.home-intro__text').first();
        assert.equal(await text.evaluate((box) => getComputedStyle(box).color), 'rgb(78, 84, 112)', name);
        await text.evaluate((box) => { box.innerHTML = '<p>We play all year.</p><h2>How to play</h2><p>Join a team.</p>'; });
        assert.deepEqual(await text.evaluate(look), [['20px', 'rgb(23, 26, 43)', 24, 8]], name);
    });
});

test('a heading in every written text stands 24 px under the part before it and 8 px above its own', async () => {
    await each(['home', 'news', 'bans', 'team', 'team-edit', 'rules', 'home-own-text'], async (page, name) => {
        assert.deepEqual(await page.locator('main .user-content').first().evaluate((box) => {
            box.innerHTML = '<p>Before.</p><h2>One</h2><p>After.</p><h3>Two</h3><ul><li>One</li></ul><h4>Three</h4><h5>Four</h5><p>After.</p><h6>Five</h6><p>Last.</p>';
            return [...box.querySelectorAll('h2, h3, h4, h5, h6')].map((heading) => {
                const { top, bottom } = heading.getBoundingClientRect();
                return [Math.round(top - heading.previousElementSibling.getBoundingClientRect().bottom), Math.round(heading.nextElementSibling.getBoundingClientRect().top - bottom)];
            });
        }), [[24, 8], [24, 8], [24, 8], [8, 8], [24, 8]], name);
    });
});

test('a heading in news and descriptions is never smaller than the text, and smaller than the title above it', async () => {
    await each(['home', 'news', 'team', 'team-edit'], async (page, name) => {
        const [text, sizes] = await page.locator('main .user-content').first().evaluate((box) => {
            const size = (part) => parseFloat(getComputedStyle(part).fontSize);
            box.innerHTML = '<p>Text.</p><h3>One</h3><h4>Two</h4><h5>Three</h5><h6>Four</h6>';
            return [size(box.firstChild), [...box.querySelectorAll('h3, h4, h5, h6')].map(size)];
        });
        assert.ok(sizes.every((size) => size >= text && size <= 18), `${name}: ${sizes} beside ${text}`);
    });
});

test('the welcome text is as far from the title for an admin as for everybody', async () => {
    await each(['home-own-text', 'home-admin'], async (page, name, width) => {
        const [title, button, text] = await page.evaluate(() => ['h1', 'h1 + .btn', '.home-intro__text'].map((part) => document.querySelector(`.home-intro ${part}`)?.getBoundingClientRect()));
        if (width < 640 && button) {
            assert.deepEqual([Math.round(button.top - title.bottom), Math.round(text.top - button.bottom)], [12, 16], name);
        } else {
            assert.equal(Math.round(text.top - Math.max(title.bottom, button?.bottom ?? 0)), 8, name);
        }
    });
});

test('the columns of a table in a text stand apart, each under its heading', async () => {
    await each(['rules', 'news', 'rules-edit'], async (page, name) => {
        const gap = await page.locator('.user-content').first().evaluate((text) => {
            text.innerHTML = '<table><thead><tr><th>Team</th><th>Points</th></tr></thead><tbody><tr><td>Corwin Ltd</td><td>9</td></tr></tbody></table>';
            const words = (cell) => { const range = document.createRange(); range.selectNodeContents(cell); return range.getBoundingClientRect(); };
            const [[team, points], [corwin, nine]] = [...text.querySelectorAll('tr')].map((row) => [...row.cells].map(words));
            return [nine.left - corwin.right, Math.round(team.left - corwin.left), Math.round(points.left - nine.left)];
        });
        // A column takes whole pixels.
        assert.ok(gap[0] >= 16 && gap[0] <= 17, `${name}: ${gap[0]} px`);
        assert.deepEqual(gap.slice(1), [0, 0], name);
    });
});
