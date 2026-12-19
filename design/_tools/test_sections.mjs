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
