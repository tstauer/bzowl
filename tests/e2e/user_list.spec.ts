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

// On tablets seven columns left the callsigns so little room that they stood
// letter under letter, up to 400 px high.
// The fixtures' callsigns are random, so the test writes two of its own into
// the first rows: 31 characters, the longest the game allows, once in words
// and once without a place to break. Neither has a dot, an underscore, or a
// capital inside a word, so the list would show them as written.
const LONGEST_CALLSIGNS = ['A Thirty-One Character Callsign', 'averylongcallsignwithoutbreaks1'];

for (const theme of ['daylight', '6x7']) {
    for (const width of [640, 768, 900, 1024, 1280]) {
        test(`callsigns keep their words at ${width} px in ${theme}`, async ({ page, context, baseURL }) => {
            await context.addCookies([{ name: 'theme', value: theme, url: baseURL! }]);
            await page.setViewportSize({ width, height: 900 });
            await page.goto('/users?sort=callsign-asc');

            const links = page.locator('#player-list tbody th a');
            const lines = await links.evaluateAll((all, callsigns) => callsigns.map((callsign, row) => {
                all[row].textContent = callsign;

                return Math.round(all[row].getBoundingClientRect().height / parseFloat(getComputedStyle(all[row]).lineHeight));
            }), LONGEST_CALLSIGNS);
            // At 1024 px all seven columns stand side by side for the first
            // time, and the callsign has the least room: three lines there.
            expect(Math.max(...lines), lines.join(', ')).toBeLessThanOrEqual(width === 1024 ? 3 : 2);
            const box = page.locator('#player-list .table-wrapper');
            expect(await box.evaluate((element) => element.scrollWidth - element.clientWidth), 'nothing to scroll sideways').toBeLessThanOrEqual(1);
        });
    }
}
