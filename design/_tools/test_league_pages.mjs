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
