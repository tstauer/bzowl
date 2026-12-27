import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The smallest width the site promises is 20rem (docs/design/daylight.md):
// 320 px at the default text size, more when the text is larger. From there
// no page scrolls sideways as a whole; a wide table scrolls in its own
// wrapper, which does not widen the page.
//
// Two cases, both exactly 20rem. The viewport breakpoints are in px and the
// components' container queries in rem, so large text is where the two can
// disagree. The text size is the browser's default font size, set through
// Chromium's DevTools protocol, so Firefox runs the first case only.
const CASES = [
    { width: 320, text: 16 },
    { width: 640, text: 32 },
];

// Every page a visitor can open, with the persona that may see it. New pages
// belong here. Not covered: leaving a team and removing a member (no
// read-only persona can open them), editing a server (no fixture server), and
// deleting a page of the league (static_page_manage.spec.ts makes its own).
type Entry = { path: string; persona?: string; status?: number };

const PAGES: Entry[] = [
    { path: '/' },
    { path: '/matches' },
    { path: '/matches/{match}/show' },
    { path: '/news' },
    { path: '/news/{news}' },
    { path: '/seasons' },
    { path: '/seasons/{season}' },
    { path: '/teams' },
    { path: '/teams/inactive' },
    { path: '/teams/deactivated' },
    { path: '/teams/{team}/show' },
    { path: '/users' },
    { path: '/users?q=e&show=without' },
    { path: '/matches?team=e&against=a&when=2026-09' },
    { path: '/users/{user}/show' },
    { path: '/Rules/' },
    { path: '/no-such-page', status: 404 },

    // "Your team" on home and the team actions on the team page.
    { path: '/', persona: 'captain1' },
    { path: '/teams/{team}/show', persona: 'captain1' },

    // The invitation on the inviting team's page, its answer pages, and the
    // list: invited1 is on no team, invited2 captains one (DemoDataStory).
    { path: '/teams/{team}/show', persona: 'invited1' },
    { path: '/teams/{team}/show', persona: 'invited2' },
    { path: '/teams/{activeTeam1}/show', persona: 'invited1' },
    { path: '/teams/invitations', persona: 'invited1' },
    { path: '/teams/invitations/{invitation}/accept', persona: 'invited1' },
    { path: '/teams/invitations/{invitation}/decline', persona: 'invited1' },

    { path: '/messages', persona: 'player1' },
    { path: '/messages/folder/outbox', persona: 'player1' },
    { path: '/messages/{message}/show', persona: 'player1' },
    // A 120-character address wraps in the text (DemoDataStory).
    { path: '/messages/{linksMessage}/show', persona: 'player1' },
    { path: '/messages/{message}/reply', persona: 'player1' },
    { path: '/messages/{message}/delete', persona: 'player1' },
    { path: '/messages/create', persona: 'player1' },
    { path: '/email-notifications', persona: 'player1' },

    { path: '/matches/create', persona: 'admin1' },
    { path: '/matches/{match}/edit', persona: 'admin1' },
    { path: '/matches/{match}/delete', persona: 'admin1' },
    { path: '/news/add', persona: 'admin1' },
    { path: '/news/{news}/edit', persona: 'admin1' },
    { path: '/news/{news}/delete', persona: 'admin1' },
    { path: '/pages', persona: 'admin1' },
    { path: '/pages/edit', persona: 'admin1' },
    { path: '/pages/edit/Rules/', persona: 'admin1' },
    { path: '/pages/add', persona: 'admin1' },
    { path: '/pages/rename/Rules/', persona: 'admin1' },
    // maps.spec.ts has the longest names, and the form.
    { path: '/matches/maps', persona: 'admin1' },
    { path: '/servers', persona: 'admin1' },
    { path: '/servers/add', persona: 'admin1' },
    { path: '/teams/create', persona: 'admin1' },
    { path: '/teams/{team}/edit', persona: 'admin1' },
    { path: '/teams/{team}/delete', persona: 'admin1' },
    { path: '/teams/{team}/deactivate', persona: 'admin1' },
    { path: '/teams/{team}/join', persona: 'admin1' },
    { path: '/teams/invitations', persona: 'admin1' },
    { path: '/users/{user}/edit', persona: 'admin1' },
    { path: '/users/{user}/delete', persona: 'admin1' },
];

// Ids change with every fixture load, so they come from links. The named
// objects belong to read-only personas, so no parallel spec deletes them
// mid-run; only GET requests are made, nothing is submitted.
const linkId = async (page: Page, from: string, href: RegExp, name?: string): Promise<string> => {
    await page.goto(from);
    const hrefs = name
        ? [await page.getByRole('link', { name, exact: true }).first().getAttribute('href')]
        : await page.locator('a[href]').evaluateAll((links) => links.map((link) => link.getAttribute('href')));
    const id = hrefs.map((h) => h?.match(href)?.[1]).find(Boolean);
    expect(id, `a link like ${href} on ${from}`).toBeTruthy();
    return id!;
};

const IDS: Record<string, (page: Page) => Promise<string>> = {
    team: (page) => linkId(page, '/teams', /^\/teams\/(\d+)\/show$/, 'Captain Team'),
    match: async (page) => linkId(page, `/teams/${await IDS.team(page)}/show`, /^\/matches\/(\d+)\/show$/),
    news: (page) => linkId(page, '/news', /^\/news\/(\d+)$/, 'New season starting soon'),
    season: (page) => linkId(page, '/seasons', /^\/seasons\/([^/]+)$/),
    user: (page) => linkId(page, '/users', /^\/users\/(\d+)\/show$/, 'captain1'),
    message: (page) => linkId(page, '/messages', /^\/messages\/(\d+)\/show$/),
    // The whole list item is the link, so it is found by its subject.
    linksMessage: async (page) => {
        await page.goto('/messages');
        const href = await page.locator('.message-list-item', { hasText: 'Links in a message' }).locator('a.message-list-item__link').getAttribute('href');
        const id = href?.match(/^\/messages\/(\d+)\/show$/)?.[1];
        expect(id, 'the message "Links in a message" in the inbox').toBeTruthy();
        return id!;
    },
    activeTeam1: (page) => linkId(page, '/teams', /^\/teams\/(\d+)\/show$/, 'Active Team1'),
    // The frame's own page: the team page loads it only after the page.
    invitation: async (page) => linkId(page, `/teams/${await IDS.team(page)}/invitation-notice`, /^\/teams\/invitations\/(\d+)\/decline$/),
};

const resolve = async (page: Page, path: string): Promise<string> => {
    let resolved = path;
    for (const [, key] of path.matchAll(/\{(\w+)\}/g)) {
        resolved = resolved.replace(`{${key}}`, await IDS[key](page));
    }
    return resolved;
};

// How far the page reaches past the right edge, and the outermost elements
// that do it (inside a scrolling or clipping box they do no harm).
const overflow = (page: Page) => page.evaluate(() => {
    const width = document.documentElement.clientWidth;
    const by = document.documentElement.scrollWidth - width;
    const culprits: string[] = [];
    if (by > 0) {
        const clipped = (el: Element): boolean => {
            for (let up = el.parentElement; up && up !== document.body; up = up.parentElement) {
                if (getComputedStyle(up).overflowX !== 'visible') return true;
            }
            return false;
        };
        for (const el of document.body.querySelectorAll('*')) {
            const right = el.getBoundingClientRect().right;
            const parentRight = el.parentElement!.getBoundingClientRect().right;
            if (right > width + 1 && parentRight <= width + 1 && !clipped(el)) {
                const name = el.id ? `#${el.id}` : (el.getAttribute('class') ?? '').trim().split(/\s+/)[0];
                culprits.push(`${el.tagName.toLowerCase()}${name && !name.startsWith('#') ? '.' : ''}${name} (+${Math.round(right - width)} px)`);
            }
        }
    }
    return { by, culprits };
});

for (const { width, text } of CASES) {
    test.describe(`${width} px wide, ${text} px text`, () => {
        test.use({ viewport: { width, height: 800 } });

        for (const entry of PAGES) {
            test(`${entry.persona ?? 'anonymous'} ${entry.path}`, async ({ page, browserName }) => {
                test.skip(text !== 16 && browserName !== 'chromium', 'the text size is set through Chromium only');

                if (text !== 16) {
                    const cdp = await page.context().newCDPSession(page);
                    await cdp.send('Page.enable');
                    await cdp.send('Page.setFontSizes', { fontSizes: { standard: text } });
                }
                if (entry.persona) {
                    await loginAs(page, entry.persona);
                }

                const response = await page.goto(await resolve(page, entry.path));
                expect(response?.status()).toBe(entry.status ?? 200);
                await page.evaluate(() => document.fonts.ready);
                const rootSize = await page.evaluate(() => getComputedStyle(document.documentElement).fontSize);
                expect(rootSize, 'the text size took effect').toBe(`${text}px`);

                // Lazy frames load when they come into view; show each one.
                // By id: a loaded frame may no longer be marked lazy.
                const lazy = await page.locator('turbo-frame[loading="lazy"]').evaluateAll((frames) => frames.map((f) => f.id));
                for (const id of lazy) {
                    const frame = page.locator(`turbo-frame#${id}`);
                    await frame.scrollIntoViewIfNeeded();
                    await expect(frame).toHaveAttribute('complete');
                }
                // Frames that load at once, such as the invitation notice.
                for (const frame of await page.locator('turbo-frame[src]').all()) {
                    await expect(frame).toHaveAttribute('complete');
                }

                const { by, culprits } = await overflow(page);
                expect(by, `the page scrolls sideways; sticking out: ${culprits.join(', ')}`).toBeLessThanOrEqual(0);
            });
        }
    });
}

// The answer must be in reach at the smallest width: on phones the buttons
// stack and take the full width (the user, 2026-11-06).
test.describe('the invitation notice at 320 px', () => {
    test.use({ viewport: { width: 320, height: 800 } });

    for (const [persona, buttons] of [['invited1', ['Accept', 'Decline']], ['invited2', ['Decline']]] as const) {
        test(`${persona} sees ${buttons.join(' and ')} in full`, async ({ page }) => {
            await loginAs(page, persona);
            await page.goto(`/teams/${await IDS.team(page)}/show`);

            const notice = page.locator('#invitation .invitation');
            await expect(notice.getByRole('heading', { name: 'Invitation', exact: true })).toBeVisible();
            const width = await page.evaluate(() => document.documentElement.clientWidth);
            for (const name of buttons) {
                const button = notice.getByRole('link', { name: new RegExp(`^${name} the invitation from `) });
                const box = await button.boundingBox();
                expect(box, `${name} is shown`).not.toBeNull();
                expect(box!.x, `${name} starts on screen`).toBeGreaterThanOrEqual(0);
                expect(box!.x + box!.width, `${name} ends on screen`).toBeLessThanOrEqual(width);
            }
            // On a team, the way off it takes the place of Accept.
            await expect(notice.getByRole('link', { name: /^Accept / })).toHaveCount(buttons.includes('Accept') ? 1 : 0);
        });
    }

    test('an ended invitation says so without buttons', async ({ page }) => {
        await loginAs(page, 'invited1');
        await page.goto(`/teams/${await IDS.activeTeam1(page)}/show`);

        const notice = page.locator('#invitation .invitation');
        await expect(notice.getByRole('heading', { name: 'Invitation ended' })).toBeVisible();
        await expect(notice.getByText('You declined this invitation.')).toBeVisible();
        await expect(notice.getByRole('link', { name: /invitation from/ })).toHaveCount(0);
    });
});

// The facts of a player or a team on a phone: the labels take a narrow column
// and wrap, so a value keeps the rest of the row (the reference's 6.5rem). An
// "auto" column left 220 px of card about 40 px for the values.
test('the facts keep room for their values at 320 px', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 800 });
  await page.goto('/users');
  await page.locator('table tbody .col-player a').first().click();
  const list = page.locator('.dl-grid');
  await expect(list).toBeVisible();

  const widths = await list.evaluate((dl) => {
    // An empty inline block stands on the baseline of its line.
    const baseline = (element: Element): number => {
      const probe = document.createElement('span');
      probe.style.display = 'inline-block';
      element.append(probe);
      const { bottom } = probe.getBoundingClientRect();
      probe.remove();
      return bottom;
    };
    const num = dl.querySelector('.rating .rating__num')!;
    const label = [...dl.querySelectorAll('dt')].find((dt) => dt.textContent!.trim() === 'Rating')!;
    return {
      list: dl.getBoundingClientRect().width,
      value: dl.querySelector('dd')!.getBoundingClientRect().width,
      right: num.getBoundingClientRect().right,
      edge: dl.getBoundingClientRect().right,
      label: baseline(label),
      num: baseline(num),
    };
  });
  expect(widths.value).toBeGreaterThanOrEqual(widths.list * 0.45);
  expect(widths.right).toBeLessThanOrEqual(widths.edge + 0.5);
  // One line: the number, not the rank image, stands on the label's baseline.
  expect(Math.abs(widths.num - widths.label)).toBeLessThanOrEqual(1.5);
});

// "Recent matches" on a phone: the rating change and the entry stand under the
// match instead of in columns of their own, so the list does not scroll
// sideways (design/daylight README "Team page: recent matches", "Phones").
test('the match lists fit at 320 px, with the change under the match', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 800 });
  for (const [list, link] of [['/users', 'table tbody .col-player a'], ['/teams', 'table tbody th a']]) {
    await page.goto(list);
    const hrefs = await page.locator(link).evaluateAll((links) => links.map((a) => a.getAttribute('href')!));
    for (const href of hrefs) {
      await page.goto(href);
      if (await page.locator('.team-matches__table').count() > 0) {
        break;
      }
    }
    const table = page.locator('.team-matches__table');
    await expect(table).toBeVisible();

    const wide = await page.locator('.team-matches').evaluate((box) => box.scrollWidth - box.clientWidth);
    expect(wide, list).toBeLessThanOrEqual(0);
    await expect(table.locator('td.team-matches__change').first()).toBeHidden();
    const line = table.locator('tbody tr').first().locator('.team-matches__meta');
    await expect(line).toBeVisible();
    await expect(line).toContainText(/(([+−]\d+|±0)|not rated).* · entered .+ by /);

    // Wide: the columns instead, and one unbroken line between the rows.
    await page.setViewportSize({ width: 1280, height: 800 });
    await expect(line).toBeHidden();
    await expect(table.locator('td.team-matches__change').first()).toBeVisible();
    const lines = await table.locator('tbody tr').nth(1).evaluate((row) => [...row.children].map((cell) => getComputedStyle(cell).borderTopWidth));
    expect(new Set(lines), list).toEqual(new Set(['1px']));
    await page.setViewportSize({ width: 320, height: 800 });
  }
});

// The rating list under the line: on phones each match takes two lines, so
// the row draws the line between matches, not its cells as well.
test('the rating list draws one line between matches at 320 px', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 800 });
  await page.goto('/teams');
  await page.getByRole('link', { name: 'Active Team1', exact: true }).first().click();
  const row = page.locator('.team-rating .ledger tbody tr').nth(1);
  await row.waitFor({ state: 'attached' });
  const widths = await row.evaluate((tr) => [tr, ...tr.children].map((element) => getComputedStyle(element).borderTopWidth));
  expect(widths[0]).toBe('1px');
  expect(new Set(widths.slice(1))).toEqual(new Set(['0px']));
});

// With the longest team name (50 characters) the box cut off the red button,
// the table hid the rating and the members, and Cancel, on a line of its own,
// started further in. The button takes as many lines as its text needs.
for (const [kind, name, scale, lines] of [
    ['words', 'Cummerata, Jaskolski and Schinner of the Far North', 1, 3],
    ['words, at twice the text size', 'Cummerata, Jaskolski and Schinner of the Far North', 2, 4],
    ['one word', 'W'.repeat(50), 1, 4],
] as const) {
    test(`a long team name (${kind}) on a page that asks first fits 320 px`, async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 800 });
        await loginAs(page, 'admin1');
        await page.goto(`/teams/${await IDS.team(page)}/deactivate`);
        await page.evaluate(([long, size]) => {
            const texts = document.createTreeWalker(document.querySelector('main')!, NodeFilter.SHOW_TEXT);
            while (texts.nextNode()) {
                texts.currentNode.nodeValue = texts.currentNode.nodeValue!.replaceAll('Captain Team', long);
            }
            document.querySelector<HTMLElement>('.form-actions button')!.style.zoom = String(size);
        }, [name, scale] as const);

        const button = await page.getByRole('button', { name: `Deactivate ${name}` }).evaluate(async (el) => {
            // A button's styles change over 150 ms, the zoom among them: until
            // then it is smaller and its text takes fewer lines.
            await Promise.all(el.getAnimations().map((animation) => animation.finished));
            const own = el.getBoundingClientRect();
            const range = document.createRange();
            range.selectNodeContents(el.querySelector('.btn__label')!);
            const text = range.getBoundingClientRect();
            const tops = new Set([...range.getClientRects()].map((line) => Math.round(line.top)));
            return {
                past: own.right - el.closest('form')!.getBoundingClientRect().right,
                cut: Math.max(own.left - text.left, text.right - own.right, own.top - text.top, text.bottom - own.bottom),
                lines: tops.size,
            };
        });
        expect(button.past, 'the button ends inside its box').toBeLessThanOrEqual(0.5);
        expect(button.cut, 'the whole label stands inside the button').toBeLessThanOrEqual(0);
        expect(button.lines, 'on as many lines as it needs').toBeGreaterThanOrEqual(lines);

        const cancel = await page.getByRole('link', { name: 'Cancel' }).evaluate((el) => {
            const range = document.createRange();
            range.selectNodeContents(el);
            return {
                indent: range.getBoundingClientRect().left - el.closest('form')!.getBoundingClientRect().left,
                height: el.getBoundingClientRect().height,
            };
        });
        expect(cancel.indent).toBeCloseTo(0, 0);
        expect(cancel.height, 'a touch target').toBeGreaterThanOrEqual(44);

        // A name of one word without a break may scroll in its table.
        if (name.includes(' ')) {
            const table = page.locator('main .table-wrapper');
            expect(await table.evaluate((el) => el.scrollWidth - el.clientWidth)).toBeLessThanOrEqual(0);
        }
    });
}

// The server list: a long name takes a second line, and what does not fit
// stands under it, so the number of players is in view without scrolling.
test('a long server name leaves the players in view at 320 px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await loginAs(page, 'admin1');
    const name = `E2E Server ${Date.now()} for capture the flag in Berlin`;
    await page.goto('/servers/add');
    await page.fill('#server_edit_name', name);
    await page.fill('#server_edit_owner', 'E2E suite');
    await page.fill('#server_edit_host', 'a-long-host-name.e2e.example.org');
    await page.fill('#server_edit_port', String(20000 + Math.floor(Math.random() * 20000)));
    await page.getByRole('button', { name: 'Add server' }).click();
    const row = page.locator('tbody tr').filter({ hasText: name });
    const hidden = (): Promise<number> => page.locator('main .table-wrapper').evaluate((el) => el.scrollWidth - el.clientWidth);
    let hiddenOnDelete: number;
    try {
        await expect(row).toBeVisible();
        expect(await hidden()).toBeLessThanOrEqual(0);
        await expect(row.locator('.row-meta')).toContainText('E2E suite · a-long-host-name.e2e.example.org:');
        await expect(row.locator('.row-action').getByRole('link', { name: 'Edit' })).toBeVisible();
    } finally {
        await page.goto((await row.locator('a[href*="/delete"]').first().getAttribute('href'))!);
        hiddenOnDelete = await hidden();
        await page.getByRole('button', { name: 'Delete server' }).click();
        await expect(page.locator('tbody tr').filter({ hasText: name })).toHaveCount(0);
    }
    expect(hiddenOnDelete, 'on the page that asks before deleting').toBeLessThanOrEqual(0);
});

// No fixture name is this long, so the page gets one here.
test('a long name of who entered a match wraps on its delete page', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await loginAs(page, 'admin1');
    await page.goto(await resolve(page, '/matches/{match}/delete'));
    await page.locator('.confirm .match-note a').first().evaluate((link) => { link.textContent = 'W'.repeat(60); });

    expect(await overflow(page)).toEqual({ by: 0, culprits: [] });
});

// A map and a server may have 100 characters, the file of a recording 255, and none
// a place to wrap. No fixture has such names, so the page gets them here.
test('the longest names of a server, a map, and a recording fit a match page at 320 px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto(await resolve(page, '/matches/{match}/show'));
    await page.evaluate(() => {
        document.querySelector('.match-head__meta')!.insertAdjacentHTML('beforeend', `<span class="match-head__server">Server: <bdi>${'W'.repeat(100)}</bdi></span> <span class="match-head__map">Map: <bdi>${'W'.repeat(100)}</bdi></span>`);
        document.querySelector('.match-note')!.insertAdjacentHTML('afterend', `<p class="match-note match-note--recording">Recording on <bdi>${'W'.repeat(100)}</bdi>: <bdi>${'W'.repeat(255)}</bdi></p>`);
    });

    expect(await overflow(page)).toEqual({ by: 0, culprits: [] });
});

// A callsign may have 31 characters without a space; no fixture has one.
for (const [path, name] of [
    ['/users/{user}/show', '.card__title > span:not(.avatar, .your-team-label)'],
    ['/users', '.online-player__name'],
    ['/teams/{team}/show', '.team-invitations__meta .nobr'],
]) {
    test(`a long callsign stays inside its card: ${path} ${name}`, async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 800 });
        await loginAs(page, 'admin1');
        await page.goto(await resolve(page, path));
        const place = page.locator(name).first();
        await place.waitFor();
        const past = await place.evaluate((el) => {
            const text = [...el.childNodes].filter((node) => node.nodeType === Node.TEXT_NODE && node.textContent!.trim());
            text[0].textContent = 'W'.repeat(31);
            const card = el.closest('.online-player, .card')!;
            const range = document.createRange();
            range.selectNodeContents(el);
            return Math.round(range.getBoundingClientRect().right - card.getBoundingClientRect().right + parseFloat(getComputedStyle(card).paddingRight));
        });
        expect(past, 'past the edge').toBeLessThanOrEqual(0);
        expect(await overflow(page)).toEqual({ by: 0, culprits: [] });
    });
}
