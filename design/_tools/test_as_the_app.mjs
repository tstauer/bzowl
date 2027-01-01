// What was decided in the app and had not come here (the user, 2027-01-01: an
// alignment goes both ways). Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_as_the_app.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { chromium } from '@playwright/test';

const pages = new URL('../daylight/pages/', import.meta.url).href;
let browser;

before(async () => { browser = await chromium.launch(); });
after(() => browser.close());

async function on(name, width, look) {
    const page = await browser.newPage({ viewport: { width, height: 900 } });
    try {
        await page.goto(`${pages}${name}.html`);
        return await look(page);
    } finally {
        await page.close();
    }
}

for (const name of ['team-edit', 'team-edit-empty', 'team-edit-preview-failed']) {
    test(`the members under ${name} are as wide as the other parts, 48rem`, async () => {
        assert.equal(await on(name, 1280, (page) => page.locator('.members').evaluate((box) => box.offsetWidth)), 768);
        assert.equal(await on(name, 390, (page) => page.locator('.members').evaluate((box) => box.offsetWidth)), 358);
    });
}

for (const width of [390, 1280]) {
    test(`what follows the note of a late entry stands 32 px below it at ${width} px`, async () => {
        assert.equal(await on('match-late', width, (page) => page.locator('.match > .alert').evaluate((note) =>
            Math.round(note.nextElementSibling.getBoundingClientRect().top - note.getBoundingClientRect().bottom))), 32);
    });

    test(`the folded rank images are one line at ${width} px`, async () => {
        const [closed, open] = await on('teams', width, async (page) => {
            const fold = page.locator('.legend');
            const height = () => fold.evaluate((box) => box.offsetHeight);
            const before = await height();
            await page.locator('.legend__summary').click();
            return [before, await height()];
        });
        assert.equal(closed, 46);
        assert.ok(open > 400, `${open}`);
    });
}

test('a page of the league on two lines stands close in the list, the small lines under it as elsewhere', async () => {
    const heights = (page, selector) => page.locator(selector).evaluateAll((all) => [...new Set(all.map((line) => {
        const style = getComputedStyle(line);
        return Math.round(100 * parseFloat(style.lineHeight) / parseFloat(style.fontSize)) / 100;
    }))]);
    assert.deepEqual(await on('pages', 390, (page) => heights(page, '.league-pages tbody th')), [1.3]);
    for (const name of ['pages', 'maps']) {
        assert.deepEqual(await on(name, 390, (page) => heights(page, '.league-pages tbody :is(.row-meta, .league-pages__state)')), [1.6], name);
    }
});

test('the first news stand 16 px under the title, which has no sentence', async () => {
    for (const width of [390, 1280]) {
        assert.equal(await on('news', width, (page) => page.locator('.news-list').evaluate((list) =>
            Math.round(list.getBoundingClientRect().top - list.previousElementSibling.getBoundingClientRect().bottom))), 16);
    }
});

// Outside and round: inside, its square corners cross those of the card.
test('the focus frame of the folded rank images goes around the card', async () => {
    const found = await on('teams', 1280, async (page) => {
        await page.keyboard.press('Tab');
        await page.locator('.legend__summary').focus();
        return page.locator('.legend__summary').evaluate((line) => {
            const style = getComputedStyle(line);
            return [style.outlineStyle, style.outlineWidth, style.outlineOffset, style.borderRadius, getComputedStyle(line.parentElement).borderRadius];
        });
    });
    assert.deepEqual(found, ['solid', '3px', '2px', '22px', '22px']);
});

test('the rank images in the overview start under their heading', async () => {
    const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
    try {
        await page.goto(new URL('../index.html', pages).href);
        const list = page.locator(':not(.legend) > .legend__list');
        assert.equal(await list.count(), 1);
        assert.equal(await list.evaluate((all) => all.querySelector('.rank').getBoundingClientRect().left - all.getBoundingClientRect().left), 0);
    } finally {
        await page.close();
    }
});

for (const [width, gap] of [[1024, 16], [1279, 16], [1280, 24]]) {
    test(`the menu stands ${gap} px after the logo at ${width} px`, async () => {
        assert.equal(await on('home', width, (page) => page.evaluate(() =>
            Math.round(document.querySelector('.site-nav').getBoundingClientRect().left - document.querySelector('.brand').getBoundingClientRect().right))), gap);
    });
}

// As wide as a click hits; before, a click far right of the word chose it too.
test('the focus frame of a ban length goes around the button and its text', async () => {
    const found = await on('player-ban', 1280, async (page) => {
        await page.locator('.ban-lengths input').first().focus();
        await page.keyboard.press('ArrowDown');
        return page.locator('.ban-lengths .check:has(:focus)').evaluate((choice) => {
            const style = getComputedStyle(choice);
            return { frame: `${style.outlineStyle} ${style.outlineWidth} ${style.outlineOffset} ${style.borderRadius}`,
                button: getComputedStyle(choice.querySelector('input')).outlineStyle, narrow: choice.offsetWidth < 160 };
        });
    });
    assert.deepEqual(found, { frame: 'solid 3px 2px 8px', button: 'none', narrow: true });
});

// 43rem of room in the box, as the app asks it; there the window is 722 px wide.
// Below, the date stands under the match (the user, 2027-01-01).
for (const name of ['team', 'player', 'player-many-matches']) {
    for (const [width, columns] of [[320, 2], [390, 2], [721, 2], [722, 5], [768, 5]]) {
        test(`the matches of ${name} have ${columns} columns at ${width} px`, async () => {
            const found = await on(name, width, (page) => page.evaluate(() => ({
                columns: [...document.querySelectorAll('.matches-table thead th')].filter((head) => head.offsetWidth).length,
                rows: document.querySelectorAll('.matches-table tbody tr').length > 0,
                // How many lines a row has under the result, and how often it says when.
                under: [...new Set([...document.querySelectorAll('.matches-table tbody tr')].map((row) => [...row.querySelectorAll('.mt__when, .mt__meta')].filter((line) => line.offsetWidth).length))],
                when: [...new Set([...document.querySelectorAll('.matches-table tbody tr')].map((row) => [...row.querySelectorAll('.col-played time, .mt__when time')].filter((time) => time.offsetWidth).length))],
                wider: document.querySelector('.matches-table').parentElement.scrollWidth - document.querySelector('.matches-table').parentElement.clientWidth,
            })));
            assert.deepEqual(found, { columns, rows: true, under: [columns === 2 ? 2 : 0], when: [1], wider: 0 });
        });
    }
}

test('the example text in an empty field is the grey of controls', async () => {
    // No page here has one; the app's "Create a team" does.
    assert.equal(await on('team-edit', 1280, (page) => page.locator('input.input').first().evaluate((field) => {
        field.value = '';
        field.placeholder = 'think of a good name';
        return getComputedStyle(field, '::placeholder').color;
    })), 'rgb(107, 113, 144)');
});
