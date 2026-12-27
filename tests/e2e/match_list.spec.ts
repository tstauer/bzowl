import { test, expect, type Locator, type Page } from '@playwright/test';
import { describePaginatedList, pagerOf, type PaginatedList } from './helpers/pagination';

// The match list shows one page at a time (50 matches, newest first) with a
// page navigation below the table. The demo fixtures hold a league-sized
// history (DemoDataStory::MATCH_COUNT), so the list always spans many pages.
//
// Every match is one row group of a single table: a date row, then one row per
// team by place, with the numbers at the right edge (score, rating after,
// change). The table never restacks; on phones the rating and the change leave.

const MATCH_LIST: PaginatedList = {
  name: 'match list',
  path: '/matches',
  pagerLabel: 'Match pages',
  perPage: 50,
  itemLinks: 'table.match-table th[scope="rowgroup"] a[href$="/show"]',
};

// The fixture matches of DemoDataStory have unique team names and sit on the
// first page, so a match is found by its two teams.
const matchOf = (page: Page, teams: [string, string]): Locator =>
  page.locator('table.match-table tbody').filter({ hasText: teams[0] }).filter({ hasText: teams[1] });

const teamRows = (match: Locator): Locator => match.locator('tr:not(.match-table__date-row)');

const style = (locator: Locator, property: 'color' | 'backgroundColor'): Promise<string> =>
  locator.evaluate((el, name) => window.getComputedStyle(el)[name], property);

const NO_BACKGROUND = 'rgba(0, 0, 0, 0)';

const useTheme = (page: Page, theme: string): Promise<void> =>
  page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);

describePaginatedList(MATCH_LIST);

test('The match list stays newest first across the page boundary', async ({ page }) => {
  await page.goto(MATCH_LIST.path);
  const firstPageOldest = (await page.locator(MATCH_LIST.itemLinks).last().locator('time').getAttribute('datetime')) ?? '';

  await pagerOf(page, MATCH_LIST).getByRole('link', { name: 'Next' }).click();
  await expect(page).toHaveURL(/[?&]page=2\b/);

  // The machine-readable instants are all UTC with the same offset, so string
  // order is chronological order.
  const secondPageNewest = (await page.locator(MATCH_LIST.itemLinks).first().locator('time').getAttribute('datetime')) ?? '';
  expect(secondPageNewest <= firstPageOldest).toBe(true);
});

test('Each match lists its teams by place, the winner first and marked', async ({ page }) => {
  await page.goto(MATCH_LIST.path);

  const win = matchOf(page, ['Win Team A', 'Win Team B']);
  await expect(win).toHaveCount(1);
  await expect(teamRows(win).locator('.match-table__team a')).toHaveText(['Win Team A', 'Win Team B']);
  await expect(teamRows(win).locator('.match-table__place')).toHaveText(['1', '2']);
  await expect(teamRows(win).locator('.match-table__score')).toHaveText(['7', '2']);
  await expect(teamRows(win).first()).toHaveClass(/\bis-winner\b/);

  // A draw shares the first place, marks nobody, and says so beside the date.
  const draw = matchOf(page, ['Draw Team A', 'Draw Team B']);
  await expect(teamRows(draw).locator('.match-table__place')).toHaveText(['1', '1']);
  await expect(draw.locator('tr.is-winner')).toHaveCount(0);
  await expect(draw.locator('.match-table__date-row .badge')).toHaveText(['Draw']);

  // A fun match says so and has no rating.
  const fun = matchOf(page, ['Fun Team A', 'Fun Team B']);
  await expect(fun.locator('.match-table__date-row .badge')).toHaveText(['Fun match']);
  await expect(fun.locator('.rating-cell')).toHaveCount(0);
});

test('Wide screens show the rating after each rated match and its change', async ({ page }) => {
  await page.goto(MATCH_LIST.path);

  const head = page.locator('table.match-table thead');
  await expect(head.locator('.match-table__rating')).toHaveText('Rating after');
  await expect(head.locator('.match-table__change')).toHaveText('Change');

  // Each number has its own cell: the winner gains what the loser gives up.
  const win = matchOf(page, ['Win Team A', 'Win Team B']);
  await expect(win.locator('td.match-table__rating .rating').first()).toBeVisible();
  await expect(win.locator('td.match-table__change .rating-cell--up .rating-change')).toHaveText(/^\+\d+$/);
  await expect(win.locator('td.match-table__change .rating-cell--down .rating-change')).toHaveText(/^−\d+$/);
});

test('The pointer tints the team row, keyboard focus the whole match', async ({ page }) => {
  await page.goto(MATCH_LIST.path);

  const win = matchOf(page, ['Win Team A', 'Win Team B']);
  const winner = teamRows(win).nth(0);
  const loser = teamRows(win).nth(1);

  // On wide screens a name and its numbers stand far apart: the tint holds the row.
  await loser.locator('.match-table__score').hover();
  expect(await style(loser, 'backgroundColor')).not.toBe(NO_BACKGROUND);
  expect(await style(winner, 'backgroundColor')).toBe(NO_BACKGROUND);
  expect(await style(win.locator('.match-table__date-row'), 'backgroundColor')).toBe(NO_BACKGROUND);
  expect(await style(win, 'backgroundColor')).toBe(NO_BACKGROUND);

  // The date row is not a team row.
  await win.locator('.match-table__date-row th').hover({ position: { x: 5, y: 5 } });
  expect(await style(win.locator('.match-table__date-row'), 'backgroundColor')).toBe(NO_BACKGROUND);

  // A keyboard user has no pointer to follow: focus inside a match tints all of it.
  await page.mouse.move(0, 0);
  await winner.locator('.match-table__team a').focus();
  expect(await style(win, 'backgroundColor')).not.toBe(NO_BACKGROUND);
});

test.describe('Rating colours', () => {
  test('Daylight colours a gain and a fall, each in its own colour', async ({ page }) => {
    await useTheme(page, 'daylight');
    await page.goto(MATCH_LIST.path);

    const win = matchOf(page, ['Win Team A', 'Win Team B']);
    const text = await style(win.locator('td.match-table__rating').first(), 'color');
    const up = await style(win.locator('.rating-cell--up .rating-change'), 'color');
    const down = await style(win.locator('.rating-cell--down .rating-change'), 'color');
    expect(up).not.toBe(text);
    expect(down).not.toBe(text);
    expect(up).not.toBe(down);
  });

  test('a theme without rating colours shows the change in the text colour', async ({ page }) => {
    await useTheme(page, 'dark');
    await page.goto(MATCH_LIST.path);

    // The change is the news of a match, so it must not be fainter than the rating.
    const win = matchOf(page, ['Win Team A', 'Win Team B']);
    const text = await style(win.locator('td.match-table__rating').first(), 'color');
    expect(await style(win.locator('.rating-cell--up .rating-change'), 'color')).toBe(text);
    expect(await style(win.locator('.rating-cell--down .rating-change'), 'color')).toBe(text);
  });
});

for (const width of [320, 1280]) {
  test.describe(`Alignment at ${width}px`, () => {
    test.use({ viewport: { width, height: 900 } });

    test('scores share one column and dates the names\' edge', async ({ page }) => {
      await page.goto(MATCH_LIST.path);

      const centres = await page.locator('table.match-table tbody .match-table__score').evaluateAll((cells) =>
        cells.slice(0, 30).map((cell) => {
          const box = cell.getBoundingClientRect();
          return Math.round(box.left + box.width / 2);
        }),
      );
      expect(new Set(centres).size).toBe(1);

      const left = (locator: Locator): Promise<number> => locator.evaluate((el) => Math.round(el.getBoundingClientRect().left));
      const date = await left(page.locator(MATCH_LIST.itemLinks).first());
      const name = await left(page.locator('table.match-table .match-table__team a').first());
      expect(Math.abs(date - name)).toBeLessThanOrEqual(1);
    });
  });
}

test('The card around the table shows no scrollbar', async ({ page }) => {
  await page.goto(MATCH_LIST.path);

  // Firefox counts a few pixels below the last row as overflow; while the card
  // could scroll (the app's table wrapper scrolls sideways), it showed a
  // scrollbar for them. The match table never needs to scroll.
  const scrollbars = await page.locator('.match-table-wrapper').evaluate((el) => {
    const style = window.getComputedStyle(el);
    const scrolls = (value: string): boolean => value === 'auto' || value === 'scroll';
    return {
      across: scrolls(style.overflowX) && el.scrollWidth > el.clientWidth,
      down: scrolls(style.overflowY) && el.scrollHeight > el.clientHeight,
    };
  });
  expect(scrollbars).toEqual({ across: false, down: false });
});

// From tablet width the rating and the change show, in columns of a fixed
// width at the right edge. They must hold their content in every browser.
for (const width of [768, 1024]) {
  test.describe(`Number columns at ${width}px`, () => {
    test.use({ viewport: { width, height: 900 } });

    test('every rating and change fits its cell', async ({ page }) => {
      await page.goto(MATCH_LIST.path);

      const cells = page.locator('table.match-table td.match-table__rating, table.match-table td.match-table__change');
      const overhang = await cells.evaluateAll((all) =>
        Math.max(
          0,
          ...all.map((cell) => {
            const content = cell.querySelector('.rating-cell');
            if (!content) {
              return 0;
            }
            const cellStyle = window.getComputedStyle(cell);
            const box = cell.getBoundingClientRect();
            const inner = { left: box.left + parseFloat(cellStyle.paddingLeft), right: box.right - parseFloat(cellStyle.paddingRight) };
            const used = content.getBoundingClientRect();
            return Math.max(used.right - inner.right, inner.left - used.left);
          }),
        ),
      );
      expect(overhang).toBeLessThanOrEqual(0.5);
    });

    test('"Rating after" and "Change" stay on one line', async ({ page }) => {
      await page.goto(MATCH_LIST.path);

      const headers = page.locator('table.match-table thead .match-table__rating, table.match-table thead .match-table__change');
      await expect(headers).toHaveCount(2);
      const lines = await headers.evaluateAll((all) =>
        all.map((header) => {
          const range = document.createRange();
          range.selectNodeContents(header);
          return new Set([...range.getClientRects()].map((rect) => Math.round(rect.top))).size;
        }),
      );
      expect(lines).toEqual([1, 1]);
    });
  });
}

test.describe('Phones (320px)', () => {
  test.use({ viewport: { width: 320, height: 800 } });

  // Safari gave a third of the table to each column that is not shown here.
  test('the team names get all the width the place and the score leave', async ({ page }) => {
    await page.goto(MATCH_LIST.path);

    const table = page.locator('table.match-table');
    const row = table.locator('tbody tr:nth-child(2)').first();
    const width = async (cell: Locator) => (await cell.boundingBox())!.width;
    const shown = await width(row.locator('.match-table__place')) + await width(row.locator('.match-table__team')) + await width(row.locator('.match-table__score'));
    expect(await width(table) - shown).toBeLessThanOrEqual(3);
  });

  test('the table fits without sideways scrolling and leaves the rating and the change out', async ({ page }) => {
    await page.goto(MATCH_LIST.path);

    expect(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth)).toBe(true);
    // The columns are in the markup (the same HTML for every width), just not shown.
    for (const column of ['.match-table__rating', '.match-table__change']) {
      const header = page.locator(`table.match-table thead ${column}`);
      await expect(header).toHaveCount(1);
      await expect(header).toBeHidden();
      const cells = matchOf(page, ['Win Team A', 'Win Team B']).locator(`td${column}`);
      await expect(cells).toHaveCount(2);
      await expect(cells.first()).toBeHidden();
    }
    // The score stays, at the right edge of the card.
    await expect(matchOf(page, ['Win Team A', 'Win Team B']).locator('.match-table__score').first()).toBeVisible();
  });
});
