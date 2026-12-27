import { test, expect } from '@playwright/test';
import { describePaginatedList } from './helpers/pagination';
import { loginAs } from './helpers/auth';

// The Country column: the flag with the country's name beside it, as in the
// roster (design/daylight README "Players: the country with its flag").
test('the Country column shows the flag beside the country name', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/users');

  const cell = page.locator('table tbody tr td.col-country').filter({ has: page.locator('img.country-flag') }).first();
  await expect(cell).toBeVisible();
  const flag = (await cell.locator('img').boundingBox())!;
  const name = (await cell.evaluate((td) => {
    const range = document.createRange();
    range.selectNodeContents(td.querySelector('span')!.lastChild!);
    const box = range.getBoundingClientRect();
    return { x: box.x, text: range.toString().trim() };
  }));
  expect(name.text).not.toBe('');
  expect(name.x).toBeGreaterThan(flag.x + flag.width - 1);
});

// The own row (design/daylight README "Players: the own row"): the browser
// marks the viewer's row with "You" and the bar; the page is the same HTML
// for everybody (the caching goal).
test('the viewer\'s own row says "You" and carries the bar', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/users');

  const own = page.locator('table tbody tr.is-you');
  await expect(own).toHaveCount(1);
  await expect(own.locator('.col-player a').first()).toHaveText('player1');
  await expect(own.locator('.col-player .your-team-label')).toHaveText('You');
  const bar = await own.locator('th').evaluate((th) => getComputedStyle(th).boxShadow);
  expect(bar).toContain('inset');
  await expect(page.locator('table .your-team-label')).toHaveCount(1);
});

test('a visitor sees no own row', async ({ page }) => {
  await page.goto('/users');
  await expect(page.locator('table tbody tr').first()).toBeVisible();
  await expect(page.locator('table tr.is-you, table .your-team-label')).toHaveCount(0);
});

// The player list shows one page at a time (50 players) with a page
// navigation below the table; the demo teams bring enough members for
// several pages.
describePaginatedList({
  name: 'player list',
  path: '/users',
  pagerLabel: 'Player pages',
  perPage: 50,
  itemLinks: 'table tbody tr th.col-player a',
});

// "You" and "Your team" in "Online now" (design/daylight README "Players:
// 'Online now', each player once", row "You and Your team"): the fragment is
// the same for everybody; the browser marks the viewer's card "You" in place
// of the team, and teammates' cards "Your team" after the team.
// The viewer is captain1: a persona with its rights and a team of several in
// the fixtures. "ts" has rights only where its forum login gave them.
test('Online now marks the viewer "You" and a teammate "Your team"', async ({ page, browser }) => {
  await loginAs(page, 'captain1');
  // A teammate of captain1, whoever the demo data made: another name in the roster.
  const teamPath = await page.locator('#account-menu a:has(.account-menu__team)').getAttribute('href');
  await page.goto(teamPath!);
  const names = await page.locator('.roster .roster__player a').allInnerTexts();
  const teammate = names.map((name) => name.trim()).find((name) => name !== 'captain1')!;

  const other = await browser.newContext({ baseURL: 'http://nginx' });
  const teammatePage = await other.newPage();
  // Any page sends the presence heartbeat of a signed-in player.
  const heartbeat = teammatePage.waitForResponse((response) => response.url().endsWith('/presence'));
  await teammatePage.goto(`/login/test/${encodeURIComponent(teammate)}`);
  expect((await heartbeat).status()).toBe(204);

  await page.goto('/users');
  const online = page.locator('section.online-players');
  const you = online.locator('.online-player.is-you');
  await expect(you).toHaveCount(1);
  await expect(you.locator('.online-player__name')).toHaveText('captain1');
  await expect(you.locator('.online-player__team')).toHaveText('You');
  const mate = online.locator('.online-player').filter({ has: page.locator('.online-player__name', { hasText: teammate }) });
  await expect(mate.locator('.online-player__team')).toContainText('Captain Team');
  await expect(mate.locator('.your-team-label')).toHaveText('Your team');
  await other.close();
});

test('a visitor sees no "You" in Online now', async ({ page }) => {
  await page.goto('/users');
  await expect(page.locator('#online-now .online-players__list, #online-now .online-players__empty').first()).toBeVisible();
  await expect(page.locator('section.online-players .is-you, section.online-players .your-team-label')).toHaveCount(0);
});

// A busy evening (design/daylight README "Online now: a busy evening"): above
// 12 people every group is closed behind a button in its heading. The server
// sends the closed groups (tests/Application/OnlineNowServersTest.php); here
// the fragment is answered with that markup, to test what the browser does:
// the button opens and closes the list, a search in the page opens it, and
// the heading says how many of the viewer's team are in it.
test('closed groups open by their button and say how many of your team are in them', async ({ page }) => {
  await loginAs(page, 'captain1');
  const account = page.locator('[data-viewer-id]');
  const viewerId = await account.getAttribute('data-viewer-id');
  const teamId = await account.getAttribute('data-viewer-team-id');
  const card = (userId: string, team: string, name: string) => `<li class="online-player" data-user-id="${userId}" data-team-id="${team}">`
    + `<span class="online-player__text"><a class="online-player__name" id="card-${name}" href="#">${name}</a>`
    + `<span class="online-player__meta"><span class="online-player__team">Team</span></span></span></li>`;
  const group = (id: string, label: string, cards: string) => `<section class="online-group" aria-labelledby="${id}">`
    + `<h3 class="online-group__title" id="${id}"><button class="online-group__toggle" type="button" aria-expanded="false" aria-controls="${id}-people" data-action="online-marks#toggle">`
    + `<span class="online-group__text"><span class="online-group__label">${label}</span></span></button></h3>`
    + `<div class="online-group__people" id="${id}-people" hidden="until-found"><ul class="online-players__list">${cards}</ul></div></section>`;
  await page.route('**/users/online', (route) => route.fulfill({
    contentType: 'text/html',
    body: `<turbo-frame id="online-now">`
      + group('server-1', 'Owl CTF', card(viewerId!, teamId!, 'captain1') + card('900001', teamId!, 'mate') + card('900002', '1', 'other'))
      + group('website', 'Only on this website', card('900003', teamId!, 'mate2') + card('900004', teamId!, 'mate3'))
      + `</turbo-frame>`,
  }));

  await page.goto('/users');

  const first = page.locator('#server-1 button');
  await expect(first).toHaveAccessibleName(/^Owl CTF ?, you and 1 of your team$/);
  await expect(page.locator('#website button')).toHaveAccessibleName(/^Only on this website ?, 2 of your team$/);
  await expect(page.locator('#server-1-people')).toBeHidden();

  await first.click();
  await expect(first).toHaveAttribute('aria-expanded', 'true');
  await expect(page.locator('#server-1-people')).toBeVisible();
  await first.click();
  await expect(first).toHaveAttribute('aria-expanded', 'false');
  await expect(page.locator('#server-1-people')).toHaveAttribute('hidden', 'until-found');
  // A search in the page reaches only what has a box: display none would hide
  // the names from it ([hidden] in base/_reset.scss).
  const closed = await page.locator('#server-1-people').evaluate((el) => {
    const style = getComputedStyle(el);
    return [style.display, style.contentVisibility];
  });
  expect(closed).toEqual(['block', 'hidden']);

  // Going to a card inside a closed group opens it, and its button follows.
  await page.evaluate(() => { location.hash = 'card-mate2'; });
  await expect(page.locator('#website-people')).toBeVisible();
  await expect(page.locator('#website button')).toHaveAttribute('aria-expanded', 'true');
});

// One team name in one word, which the form allows up to 50 letters, took the
// room of every callsign on its page: with seven columns they stood letter
// under letter, and on a phone the list ran out of its box. With ordinary
// names half of the callsigns were cut in the middle of a word at 962 px,
// where the seven columns begin. Before that, seven columns on a tablet had
// done the same.
// What the fixtures give differs with every load, so the test writes every
// row itself, as the list shows a player with a team and a country. Once the
// longest of everything: the callsigns the game allows (31 characters; in
// long words, in short words, and without a place to break) beside the
// longest names in words. And once an ordinary page with one team name in one
// word; long callsigns are left out there: they would win room for their own
// column.
// How many lines a callsign takes is free (the user, 2026-12-27). What counts:
// the list stays in its box, and from the tablet on no short word is cut.
const LISTS = {
    'the longest names in words': {
        callsigns: [['A Thirty-One Character Callsign'], ['Old Owl Flies By Night In Tanks'], ['averylongcallsignwithoutbreaks1']],
        firstTeam: null,
        every: {
            team: 'A team name as long as a name may be: fifty marks.',
            country: 'South Georgia & South Sandwich Islands',
            rating: '2000',
            activity: '100.00',
            joined: 'Sep 2026',
            seen: '11 months ago',
        },
    },
    'one team name in one word': {
        // In pieces, as the list breaks them at their seams (CallsignExtension).
        callsigns: [['abelardo.', 'kuhic'], ['abigail.', 'hamill'], ['adelia33']],
        firstTeam: 'Ateamnameofonesinglewordwithfiftylettersinarow1234',
        every: { team: 'Captain Team', country: 'Germany', rating: '1200', activity: '12.50', joined: 'Sep 2026', seen: '3 days ago' },
    },
};
// The callsign keeps room for nine letters beside the other columns
// (components/_tables.scss); a longer word may break where it must.
const SHORT_WORD = 9;
// On a phone nine letters can be wider than the room beside the avatar.
const TABLET_FROM = 640;

for (const theme of ['daylight', '6x7']) {
    for (const [name, list] of Object.entries(LISTS)) {
        // 320 and 375 px are phones, 640 px a tablet with four columns; at
        // 962 px the seven columns begin and the callsign has the least room.
        for (const width of [320, 375, 640, 962, 1024, 1280]) {
            test(`the player list holds ${name} at ${width} px in ${theme}`, async ({ page, context, baseURL }) => {
                await context.addCookies([{ name: 'theme', value: theme, url: baseURL! }]);
                await page.setViewportSize({ width, height: 900 });
                await page.goto('/users?sort=callsign-asc');
                // A font that arrives later would change the widths.
                await page.evaluate(() => document.fonts.ready);

                const found = await page.locator('#player-list tbody tr').evaluateAll((rows, [list, shortWord]) => {
                    // The last words of a cell, so what stands before them stays.
                    const write = (cell: Element, words: string): void => {
                        const walker = document.createTreeWalker(cell, NodeFilter.SHOW_TEXT);
                        let last: Node | null = null;
                        for (let node = walker.nextNode(); node; node = walker.nextNode()) {
                            if (node.textContent!.trim()) {
                                last = node;
                            }
                        }
                        (last ?? cell).textContent = words;
                    };
                    rows.forEach((row, index) => {
                        const pieces = list.callsigns[index % list.callsigns.length];
                        row.querySelector('th a')!.replaceChildren(
                            ...pieces.flatMap((piece, at) => (at ? [document.createElement('wbr'), piece] : [piece])),
                        );
                        const team = (0 === index && list.firstTeam) || list.every.team;
                        row.querySelector('.row-meta')!.textContent = `${team} · ${list.every.country}`;
                        const link = document.createElement('a');
                        link.href = '#';
                        link.textContent = team;
                        row.querySelector('.col-team')!.replaceChildren(link);
                        // The flag's box, which it keeps without its picture.
                        const country = document.createElement('span');
                        country.className = 'inline-flex items-center gap-2';
                        const flag = document.createElement('img');
                        flag.className = 'country-flag country-flag--small';
                        flag.alt = '';
                        country.append(flag, list.every.country);
                        row.querySelector('.col-country')!.replaceChildren(country);
                        for (const column of ['rating', 'activity', 'joined', 'seen'] as const) {
                            write(row.querySelector(`.col-${column}`)!, list.every[column]);
                        }
                    });

                    const range = document.createRange();
                    const cut: string[] = [];
                    for (const row of rows.slice(0, list.callsigns.length)) {
                        for (const piece of row.querySelector('th a')!.childNodes) {
                            if (!(piece instanceof Text)) {
                                continue;
                            }
                            // A word ends at a space, and after a hyphen.
                            for (const word of piece.data.matchAll(/[^\s-]+-?/g)) {
                                range.setStart(piece, word.index);
                                range.setEnd(piece, word.index + word[0].length);
                                const lines = new Set([...range.getClientRects()].map((box) => Math.round(box.top)));
                                if (word[0].length <= shortWord && lines.size > 1) {
                                    cut.push(word[0]);
                                }
                            }
                        }
                    }
                    const box = document.querySelector('#player-list .table-wrapper')!;

                    return {
                        cut,
                        sideways: box.scrollWidth - box.clientWidth,
                        // Width and height of each avatar that shows.
                        avatars: [...new Set([...document.querySelectorAll('#player-list tbody .avatar')]
                            .map((avatar) => avatar.getBoundingClientRect())
                            .filter((avatar) => avatar.width > 0)
                            .map((avatar) => `${avatar.width} x ${avatar.height}`))],
                    };
                }, [list, SHORT_WORD] as const);

                expect(found.sideways, 'nothing to scroll sideways').toBeLessThanOrEqual(1);
                if (width >= TABLET_FROM) {
                    expect(found.cut, 'short words cut in the middle').toEqual([]);
                }
                // A floor for the callsign must not reach the avatar before it.
                expect(found.avatars).toEqual(['36 x 36']);
            });
        }
    }
}
