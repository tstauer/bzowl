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

// Small sizes, measured in the app's Daylight theme (the user, 2027-01-01).
const style = (page, selector, ...names) => page.locator(selector).evaluateAll((all, wanted) => {
    const seen = all.filter((el) => el.getClientRects().length).map((el) => {
        const own = getComputedStyle(el);
        const size = parseFloat(own.fontSize);
        return wanted.map((name) => name === 'line'
            ? Math.round(100 * parseFloat(own.lineHeight) / size) / 100
            : name === 'height' ? Math.round(10 * el.getBoundingClientRect().height) / 10 : own[name]).join(' ');
    });
    return [...new Set(seen)];
}, names);

for (const [name, selector, line] of [
    ['teams', 'h1', '1.15'],
    ['message', 'h1', '1.15'],
    ['match', 'h1', '1.15'],
    ['home', 'h1', '1.15'],
    ['news', '.news-item__title', '1.15'],
    ['home', '.news-entry__title', '1.3'],
    ['home', '.section-head__title', '1.25'],
    ['match', '.widget__title', '1.25'],
    ['match', '.section-title', '1.25'],
    ['match', '.lineup__title', '1.25'],
    ['players', '.online__title', '1.25'],
    ['player', '.card__title', '1.25'],
    ['../index', 'p.page-head__title', '1.15'],
    ['../index', '.cms-hero__title', '1.05'],
    ['message', '.thread h2', '1.25'],
    ['team-captain', '.ledger tbody th', '1.3'],
    ['team-edit', 'h2.form-section__legend', '1.25'],
    ['team-deactivate', '.widget__title', '1.25'],
    ['rules', '.league-text h2', '1.25'],
    ['team', '.description h3', '1.25'],
    ['news', '.news-item :is(h4, h5, h6)', '1.3'],
    ['home', '.news-entry__text :is(h4, h5, h6)', '1.3'],
]) {
    test(`the lines of ${selector} under ${name} stand ${line} apart`, async () => {
        assert.deepEqual(await on(name, 1280, (page) => style(page, selector, 'line')), [line]);
    });
}

test('a heading below the third in a text has lines 1.25 apart', async () => {
    assert.deepEqual(await on('rules', 1280, async (page) => {
        await page.locator('.league-text').first().evaluate((text) => text.insertAdjacentHTML('beforeend', '<h4>Fourth</h4><h5>Fifth</h5><h6>Sixth</h6>'));
        return style(page, '.league-text :is(h4, h5, h6)', 'line');
    }), ['1.25']);
});

test('a tag is 23.6 px high, 2 px more with a frame', async () => {
    for (const [name, selector] of [['matches', '.tag'], ['match', '.tag--official'], ['team', '.tag--captain']]) {
        assert.deepEqual(await on(name, 390, (page) => style(page, selector, 'height')), ['23.6'], name);
    }
    assert.deepEqual(await on('team-deactivated', 390, (page) => style(page, '.tag--quiet', 'height')), ['25.6']);
});

test('the state of a ban is lower than a tag: 19.3 px, 21.3 px with a frame', async () => {
    assert.deepEqual(await on('bans', 1280, (page) => style(page, '.tag--running', 'height')), ['19.3']);
    assert.deepEqual(await on('bans', 1280, (page) => style(page, '.tag--quiet', 'height')), ['21.3']);
});

test('"You" is as high as the line it stands in asks', async () => {
    assert.deepEqual(await on('team-captain', 390, (page) => style(page, '.you-tag', 'height')), ['20.2']);
    assert.deepEqual(await on('players', 1280, (page) => style(page, '.players-table .you-tag', 'height')), ['20.2']);
    assert.deepEqual(await on('player-self', 1280, (page) => style(page, '.you-tag', 'height')), ['19.5']);
    assert.deepEqual(await on('players', 390, (page) => style(page, '.player-chip__text .you-tag', 'height')), ['19.5']);
});

test('the number of unread messages beside "Inbox" has text of 14 px and is 22 px high', async () => {
    for (const width of [390, 1280]) {
        assert.deepEqual(await on('messages', width, (page) => style(page, '.folder-tab .count', 'fontSize', 'height')), ['14px 22']);
    }
});

test('the words of a button have one line of their own size, 1.2 where they may wrap', async () => {
    assert.deepEqual(await on('team-admin', 1280, (page) => style(page, '.page-head__actions .btn', 'line', 'height')), ['1 44']);
    assert.deepEqual(await on('team-deactivate', 1280, (page) => style(page, '.btn--wrap', 'line', 'height')), ['1.2 44']);
});

test('a small button has text of 15 px and stays 44 px high', async () => {
    assert.deepEqual(await on('team-edit', 390, (page) => style(page, '.btn--small', 'fontSize', 'line', 'height')), ['15px 1 44']);
});

test('the title over a preview and a heading in a news text are 18 px at every width', async () => {
    assert.deepEqual(await on('team-edit', 390, (page) => style(page, '.preview__title', 'fontSize', 'line')), ['18px 1.25']);
    assert.deepEqual(await on('news', 390, (page) => style(page, '.news-item h4', 'fontSize')), ['18px']);
    assert.deepEqual(await on('rules-edit', 1280, (page) => style(page, '.preview__title', 'fontSize', 'line')), ['18px 1.25']);
});

test('the name in the header is 20 px, 8 px after the owl', async () => {
    for (const width of [390, 1280]) {
        assert.deepEqual(await on('teams', width, (page) => style(page, '.brand__name', 'fontSize')), ['20px']);
        assert.deepEqual(await on('teams', width, (page) => style(page, '.brand', 'columnGap')), ['8px']);
    }
});

test('a row of the message list has 16 px above and below its text', async () => {
    assert.deepEqual(await on('messages', 390, (page) => style(page, '.message-item__link', 'paddingTop', 'paddingBottom')), ['16px 16px']);
});

test('the lines under a match on a phone are 15 px', async () => {
    for (const name of ['team', 'player']) {
        assert.deepEqual(await on(name, 390, (page) => style(page, '.mt__when, .mt__meta', 'fontSize')), ['15px'], name);
    }
});

test('the arrow of a folded search stands 8 px after its words', async () => {
    for (const name of ['matches', 'players']) {
        assert.deepEqual(await on(name, 390, (page) => style(page, '.search-fold__toggle', 'columnGap')), ['8px'], name);
    }
});

test('the line of a link stands 2 px under its letters', async () => {
    for (const [name, selector] of [['teams', 'a.team-cell__name'], ['home', '.section-head__more']]) {
        assert.deepEqual(await on(name, 1280, (page) => style(page, selector, 'textUnderlineOffset')), ['2px'], name);
    }
    assert.deepEqual(await on('players', 1280, (page) => style(page, 'th:not([aria-sort]) > .sort', 'textUnderlineOffset', 'textDecorationThickness')), ['2px 1px']);
});

test('the line stands 0.2em under the breadcrumb and the way to another season', async () => {
    assert.deepEqual(await on('seasons', 1280, (page) => style(page, '.season-pager a', 'textUnderlineOffset')), ['3.6px']);
    assert.deepEqual(await on('team', 1280, (page) => style(page, '.breadcrumb a', 'textUnderlineOffset')), ['3px']);
});

test('"Earlier in this conversation" is 20 px', async () => {
    assert.deepEqual(await on('message', 1280, (page) => style(page, '.thread h2', 'fontSize')), ['20px']);
});

test('the name in the header stands 8 px after its picture', async () => {
    assert.deepEqual(await on('messages', 1280, (page) => style(page, '.account__user', 'columnGap')), ['8px']);
});

test('the fold "Replying to" has 12 px between its parts and 8 px above and below', async () => {
    assert.deepEqual(await on('message-reply', 390, (page) => style(page, '.quoted__summary', 'columnGap', 'paddingTop', 'paddingBottom')), ['12px 8px 8px']);
});

// The arrow's box is one and a half times as large as the text; where a field has
// little room it stands nearer to the edge (the user, 2027-01-01).
const arrow = ['backgroundSize', 'backgroundPositionX', 'paddingInlineEnd'];
for (const [name, selector] of [
    ['match-create', '.form-section .select'],
    ['team-edit', '#captain'],
    ['player-edit-admin', '.form-section .select'],
    ['map-count-as', '#counts-as'],
    ['match-create', '.theme-picker .select'],
]) {
    test(`the arrow of ${selector} under ${name} has the app's box, 12 px from the edge`, async () => {
        assert.deepEqual(await on(name, 390, (page) => style(page, selector, ...arrow)), ['25.5px calc(100% - 12px) 64px']);
        assert.deepEqual(await on(name, 1280, (page) => style(page, selector, ...arrow)), ['27px calc(100% - 12px) 64px']);
    });
}

for (const [name, selector] of [['matches', '.match-search .select'], ['players', '.player-search .select'], ['team-many-rated', '.ledger-size__select']]) {
    test(`the arrow of ${selector} stands 8 px from the edge and takes less room`, async () => {
        const open = async (page) => {
            await page.locator('details').evaluateAll((all) => all.forEach((fold) => { fold.open = true; }));
            return style(page, selector, ...arrow);
        };
        assert.deepEqual(await on(name, 390, open), ['25.5px calc(100% - 8px) 36px']);
        assert.deepEqual(await on(name, 1280, open), ['27px calc(100% - 8px) 36px']);
    });
}

// What is drawn, not its box: the same box held a larger arrow before.
const drawn = async (page, selector) => {
    const field = page.locator(selector);
    await field.evaluate((el) => { el.style.color = 'transparent'; });
    const image = (await field.screenshot()).toString('base64');
    return page.evaluate(async (data) => {
        const picture = new Image();
        picture.src = `data:image/png;base64,${data}`;
        await picture.decode();
        const canvas = Object.assign(document.createElement('canvas'), { width: picture.width, height: picture.height });
        const brush = canvas.getContext('2d');
        brush.drawImage(picture, 0, 0);
        const columns = [];
        for (let x = picture.width - 45; x < picture.width - 6; x++) {
            const line = brush.getImageData(x, 6, 1, picture.height - 12).data;
            if (line.some((value, i) => i % 4 === 0 && value < 215)) columns.push(x);
        }
        return columns.at(-1) - columns[0] + 1;
    }, image);
};

test('the arrow of a select is drawn 12 to 13 px wide', async () => {
    const width = await on('match-create', 1280, (page) => drawn(page, '#duration'));
    assert.ok(width >= 12 && width <= 13, `${width}`);
});

test('"Duration" and the choice of a theme are as large as in the app', async () => {
    assert.deepEqual(await on('match-create', 390, (page) => style(page, '#duration', 'width', 'height')), ['163.797px 48.4']);
    assert.deepEqual(await on('match-create', 1280, (page) => style(page, '#duration', 'width', 'height')), ['169.797px 50']);
    assert.deepEqual(await on('match-create', 390, (page) => style(page, '.theme-picker .select', 'paddingInlineStart', 'height')), ['12px 45.2']);
    assert.deepEqual(await on('match-create', 1280, (page) => style(page, '.theme-picker .select', 'paddingInlineStart', 'height')), ['12px 46.8']);
});

// Beside the menu, from 1024 px on, its words are as large as the menu's.
for (const [width, text, side, edge, whole] of [[390, '17px', '17.6px', '2px', 111.2], [1023, '18px', '17.6px', '2px', 113.2], [1024, '16px', '16px', '0px', 101], [1280, '16px', '16px', '0px', 101]]) {
    test(`a guest's Login button at ${width} px is ${whole} px wide, its words ${text}`, async () => {
        const [button, sign, beside] = await on('teams', width, async (page) => [
            await style(page, '.account__login', 'fontSize', 'paddingInlineStart', 'borderInlineStartWidth', 'height'),
            await style(page, '.account__login .btn__icon', 'width', 'height'),
            await page.locator('.account__login').evaluate((el) => Math.round(10 * el.getBoundingClientRect().width) / 10),
        ]);
        assert.deepEqual(button, [`${text} ${side} ${edge} 44`]);
        assert.deepEqual(sign, ['20px 20']);
        assert.ok(Math.abs(beside - whole) <= 0.2, `${beside}`);
    });
}

// On a phone the buttons stand 16 px below the title of a page, here and in
// the app (the user, 2027-01-01). A player's stand in a card, the welcome has
// its own room: 12 px.
const named = '.site-main :is(.page-head__actions, .match__actions)';
for (const [name, room] of [['rules-admin', 16], ['pages', 16], ['messages', 16], ['match-admin', 16], ['team-admin', 16], ['team', 16], ['team-deactivated', 16], ['player', 12], ['player-admin', 12]]) {
    test(`the buttons under ${name} stand ${room} px below the title on a phone`, async () => {
        assert.equal(await on(name, 390, (page) => page.locator(named).first().evaluate((row) =>
            Math.round(row.getBoundingClientRect().top - row.previousElementSibling.getBoundingClientRect().bottom))), room);
    });
}
