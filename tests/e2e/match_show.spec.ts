import { test, expect, Page, Locator } from '@playwright/test';

// Match detail page (design/daylight pages match, match-3): the headline
// sentence, "Result" with one row per team by place, "Players" with one box per
// team, and the entry line. Pinned by demo fixtures — "Draw Team A/B" play a
// 5:5 draw, "Win Team A/B" a clear 7:2 win — so each branch runs on every
// fixture load. The draw was corrected after it was entered, the win never was,
// so together they cover both states of the entry line. The win records two
// players per side; the draw records none. Both pin a 30-minute duration
// (= fullScoreDuration) and start at 1200, so the changes are ±25 after the win
// and ±0 after the draw. "Fun Team A/B" (3:1, unrated) shows no ratings.

interface Fixture {
  label: string;
  teams: [string, string];
  scores: [string, string];
  // Place, signed change and "before → after" per row, by place.
  places: [string, string];
  ratingChanges: [string, string];
  ratings: [string, string];
  // Who entered the anchor match, and who edited it later (null: never edited).
  enteredBy: string;
  editedBy: string | null;
}

const DRAW_FIXTURE: Fixture = {
  label: 'draw fixture',
  teams: ['Draw Team A', 'Draw Team B'],
  scores: ['5', '5'],
  places: ['1st shared', '1st shared'],
  ratingChanges: ['±0', '±0'],
  ratings: ['1200 → 1200', '1200 → 1200'],
  enteredBy: 'referee1',
  editedBy: 'admin1',
};

const WIN_FIXTURE: Fixture = {
  label: 'win fixture',
  teams: ['Win Team A', 'Win Team B'],
  scores: ['7', '2'],
  places: ['1st', '2nd'],
  ratingChanges: ['+25', '−25'],
  ratings: ['1200 → 1225', '1200 → 1175'],
  enteredBy: 'testuser',
  editedBy: null,
};

const box = async (locator: Locator) => {
  const b = await locator.boundingBox();
  expect(b, `${locator} must be visible`).not.toBeNull();
  return b!;
};

// The unrated anchor: not a full Fixture — there are no ratings to pin, the
// point is that the column and its pins are absent.
const FUN_FIXTURE = {
  teams: ['Fun Team A', 'Fun Team B'] as [string, string],
  scores: ['3', '1'],
};

// Fixture team names are unique, so the list row is a stable way in — no guessing
// from the newest match or the match id.
const openMatch = async (page: Page, fixture: { teams: [string, string] }) => {
  await page.goto('/matches');
  // Each match is one row group of the list's table.
  const match = page
    .locator('table.match-table tbody')
    .filter({ hasText: fixture.teams[0] })
    .filter({ hasText: fixture.teams[1] });
  await expect(match).toHaveCount(1);
  await match.locator('a[href^="/matches/"][href$="/show"]').click();
  await expect(page).toHaveURL(/\/matches\/\d+\/show$/);

  // Guard against opening the wrong row: the headline names these two teams.
  const h1 = page.locator('h1');
  await expect(h1).toContainText(fixture.teams[0]);
  await expect(h1).toContainText(fixture.teams[1]);
};

const squish = (text: string): string => text.replace(/\s+/g, ' ').trim();

const expectResult = async (page: Page, fixture: Fixture) => {
  await expect(page.locator('h1')).toHaveCount(1);
  await expect(page.locator('.breadcrumb [aria-current="page"]')).toHaveText(/Match #\d+/);
  await expect(page.locator('.match-head__meta')).toHaveText(/^\s*Official\s+.+\sUTC.*\s+30 min\s*$/);
  // Converted to the viewer's zone, which every clock time names (tests/e2e/local_time.spec.ts).
  await expect(page.locator('.match-head__meta time')).toHaveAttribute('datetime', /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/);

  const rows = page.locator('.match-result .standing__row');
  await expect(rows).toHaveCount(2);
  expect((await rows.locator('.standing__place').allTextContents()).map(squish)).toEqual([...fixture.places]);
  await expect(rows.locator('.standing__num')).toHaveText([...fixture.scores]);
  await expect(rows.locator('.rating-change')).toHaveText([...fixture.ratingChanges]);
  expect((await rows.locator('.standing__rating').allTextContents()).map(squish)).toEqual([...fixture.ratings]);
  await expect(page.locator('.standing-note')).toHaveText(/^Rating moved \d+ points? for a full 30-minute match: what one team wins, the other loses\.$/);

  // The entry line: who entered the match, and who changed it later, if anyone.
  const note = page.locator('.match-note');
  const edited = fixture.editedBy === null ? '' : ` · last edited .+ by ${fixture.editedBy}`;
  await expect(note).toHaveText(new RegExp(`^Entered .+ by ${fixture.enteredBy}${edited}$`));
  const [noteBox, playersBox] = await Promise.all([box(note), box(page.locator('.match-players'))]);
  expect(noteBox.y).toBeGreaterThanOrEqual(playersBox.y + playersBox.height - 1);
  return rows;
};

test('draw fixture: both share 1st, nobody carries the winner\'s bar, players not recorded', async ({ page }) => {
  await openMatch(page, DRAW_FIXTURE);
  const rows = await expectResult(page, DRAW_FIXTURE);

  await expect(page.locator('h1')).toHaveText(/^Draw Team [AB] and Draw Team [AB] drew 5–5$/);
  await expect(rows.and(page.locator('.is-winner'))).toHaveCount(0);
  await expect(rows.locator('.rating-cell--zero')).toHaveCount(2);
  await expect(page.locator('.match-players .lineup')).toHaveCount(0);
  await expect(page.locator('.lineups-note')).toHaveText(
    'Players were not recorded for this match. Recording them is optional; without them, player ratings stay as they were.',
  );
});

test('win fixture: the winner first with the bar, one box of players per team', async ({ page }) => {
  await openMatch(page, WIN_FIXTURE);
  const rows = await expectResult(page, WIN_FIXTURE);

  await expect(page.locator('h1')).toHaveText('Win Team A beat Win Team B 7–2');
  await expect(rows.first()).toHaveClass(/is-winner/);
  await expect(rows.first().locator('.standing__name')).toHaveText(WIN_FIXTURE.teams[0]);
  const bar = (l: Locator) => l.evaluate((el) => getComputedStyle(el).boxShadow);
  expect(await bar(rows.first())).not.toBe(await bar(rows.last()));

  const boxes = page.locator('.match-players .lineup');
  await expect(boxes.locator('.lineup__title')).toHaveText([...WIN_FIXTURE.teams]);
  // The page promises no order for the players of a team, so neither does the test.
  for (const [i, names] of WIN_PLAYERS.entries()) {
    expect((await boxes.nth(i).locator('.lineup__player a').allTextContents()).sort()).toEqual(names);
  }
  await expect(page.locator('.lineups-note')).toHaveCount(0);
  // Rated: each player shows the rating after the match and the change, by
  // their own rating, so only the direction is pinned.
  await expect(boxes.first().locator('.lineup__rating .rating-change')).toHaveText([/^\+\d+$/, /^\+\d+$/]);
  await expect(boxes.last().locator('.lineup__rating .rating-change')).toHaveText([/^−\d+$/, /^−\d+$/]);
});

test('fun fixture: no ratings and no rating note', async ({ page }) => {
  await openMatch(page, FUN_FIXTURE);

  await expect(page.locator('.match-head__meta')).toHaveText(/^\s*Fun match\s/);
  await expect(page.locator('ol.standing--unrated .standing__row')).toHaveCount(2);
  await expect(page.locator('.standing__num')).toHaveText([...FUN_FIXTURE.scores]);
  await expect(page.locator('.standing__delta, .standing-note')).toHaveCount(0);
  await expect(page.locator('.standing__header span')).toHaveText(['Place', 'Team', 'Score']);
});

// The server writes the date in UTC and the browser makes it the viewer's, a few
// characters longer. The date is pinned: whether a line breaks depends on it.
test.describe('the date in the viewer\'s zone moves nothing', () => {
  test.use({ timezoneId: 'Europe/Berlin' });

  for (const width of [320, 390, 768, 1280]) {
    test(`at ${width} px`, async ({ page }) => {
      await openMatch(page, DRAW_FIXTURE);
      await page.setViewportSize({ width, height: 900 });
      const time = page.locator('.match-head__meta time');
      await expect(time).toHaveAttribute('data-when-zone', /./);
      const [length, headline] = [page.locator('.match-head__meta > span').last(), page.locator('h1')];

      const tops = [];
      // Into the date's two parts, as the app writes it: one text in their
      // place could break where a date never does.
      for (const [date, clock] of [['Sun, 3 May 2026,', '18:03\u00a0UTC'], ['Sun, 3 May 2026,', '20:03\u00a0UTC+2']]) {
        await time.evaluate((el, [date, clock]) => {
          el.querySelector('.when__part--date')!.textContent = date;
          el.querySelector('.when__part--clock')!.textContent = clock;
        }, [date, clock]);
        tops.push((await box(headline)).y);
      }
      expect(tops[1]).toBe(tops[0]);

      // Narrow: under the type and the length. Wide: between them, in one line.
      const [timeBox, lengthBox] = [await box(time), await box(length)];
      if (width < 900) {
        expect(timeBox.y).toBeGreaterThanOrEqual(lengthBox.y + lengthBox.height - 1);
      } else {
        expect(timeBox.x + timeBox.width).toBeLessThanOrEqual(lengthBox.x);
        expect(timeBox.y).toBeLessThan(lengthBox.y + lengthBox.height);
      }
    });
  }
});

// The name of a map or a server can fill the line, so with one the date has its
// own line at every width. Example data may have neither, so the page gets one here. Without
// the rule only two lengths per width move the headline, so every length is tried.
for (const [width, part] of [[1000, 'map'], [1280, 'map'], [1000, 'server'], [1280, 'server']] as const) {
  test(`with a ${part} of any length the date moves nothing at ${width} px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await openMatch(page, DRAW_FIXTURE);
    await expect(page.locator('.match-head__meta time')).toHaveAttribute('data-when-zone', /./);

    const moved = await page.evaluate((part) => {
      const [meta, headline] = [document.querySelector('.match-head__meta')!, document.querySelector('h1')!];
      const [time, name] = [meta.querySelector('time')!, document.createElement('span')];
      name.className = `match-head__${part}`;
      meta.append(name);
      return Array.from({ length: 98 }, (_, i) => i + 3).filter((length) => {
        name.textContent = `${part}: ` + 'n'.repeat(length);
        // Into the date's two parts, as the app writes it.
        const [before, after] = [['Sun, 3 May 2026,', '18:03\u00a0UTC'], ['Sun, 3 May 2026,', '20:03\u00a0UTC+2']].map(([date, clock]) => {
          time.querySelector('.when__part--date')!.textContent = date;
          time.querySelector('.when__part--clock')!.textContent = clock;
          return headline.getBoundingClientRect().top;
        });
        return before !== after;
      });
    }, part);
    expect(moved, 'lengths of a name that move the headline').toEqual([]);
  });
}

// Who played in the win fixture: one list per team in rank order, the names sorted.
const WIN_PLAYERS = [['player1', 'player2'], ['referee1', 'testuser']];

// The longest names the league allows: 30 characters for a team, 31 for a
// callsign, one of them without a place to wrap.
const LONGEST_TEAM = 'Unpronounceable Tankdestroyers';
const LONGEST_CALLSIGN = 'LongestCallsignWithThirtyOneChr';

const useTheme = (page: Page, theme: string): Promise<void> =>
  page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);

// The parts of a row that stick out of it, each as "row 1, .standing__rating: 23px".
const overhang = (rows: Locator): Promise<string[]> =>
  rows.evaluateAll((all) =>
    all.flatMap((row, index) => {
      const outer = row.getBoundingClientRect();
      return [...row.querySelectorAll('*')].flatMap((el) => {
        const r = el.getBoundingClientRect();
        const px = Math.max(r.right - outer.right, outer.left - r.left);
        return r.width > 0 && px > 0.5 ? [`row ${index + 1}, .${el.className}: ${Math.round(px)}px`] : [];
      });
    }),
  );

// Daylight sets the change in bold mono with an arrow, the widest form; dark
// stands for the themes without rating colours.
for (const theme of ['daylight', 'dark']) {
  for (const width of [320, 390, 768, 1280]) {
    test.describe(`Result at ${width}px in ${theme}`, () => {
      test.use({ viewport: { width, height: 900 } });

      test('every row keeps its content inside, the scores line up', async ({ page }) => {
        await useTheme(page, theme);
        await openMatch(page, WIN_FIXTURE);

        const rows = page.locator('.standing__row');
        // The header row heads the columns from 48em on; narrower, each row reads alone.
        await expect(page.locator('.standing__header')).toBeVisible({ visible: width >= 768 });

        // The longest values the league can produce still fit.
        await rows.locator('.standing__name .nobr').evaluateAll((all, name) => all.forEach((el) => { el.textContent = name; }), LONGEST_TEAM);
        await rows.locator('.standing__num').evaluateAll((all) => all.forEach((el) => { el.textContent = '−100'; }));
        await rows.locator('.rating-change').evaluateAll((all) => all.forEach((el) => { el.textContent = '−100'; }));
        await rows.locator('.standing__rating').evaluateAll((all) => all.forEach((el) => { el.textContent = '1999 → 1899'; }));
        await page.locator('.lineup__player a').first().evaluate((el, name) => { el.textContent = name; }, LONGEST_CALLSIGN);

        expect(await overhang(rows)).toEqual([]);
        // A player's rating stays in view beside the longest callsign.
        await expect(page.locator('.lineup__rating').first()).toBeVisible();
        expect(await overhang(page.locator('.lineup__player'))).toEqual([]);
        const rights = await rows.locator('.standing__num').evaluateAll((all) => all.map((el) => Math.round(el.getBoundingClientRect().right)));
        expect(new Set(rights).size).toBe(1);
        if (width >= 768) {
          // The header ends where its numbers end, and the change stands clear of the score, on one line.
          const header = await page.locator('.standing__header span').nth(2).evaluate((el) => Math.round(el.getBoundingClientRect().right));
          expect(header).toBe(rights[0]);
          const delta = await rows.first().evaluate((row) => {
            const change = row.querySelector('.rating-change')!.getBoundingClientRect();
            const rating = row.querySelector('.standing__rating')!.getBoundingClientRect();
            return { gap: change.left - row.querySelector('.standing__num')!.getBoundingClientRect().right, oneLine: rating.left >= change.right };
          });
          expect(delta.gap).toBeGreaterThanOrEqual(16);
          expect(delta.oneLine).toBe(true);
        }
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(overflow).toBeLessThanOrEqual(0);
      });
    });
  }
}
