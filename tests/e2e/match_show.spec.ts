import { test, expect, Page, Locator } from '@playwright/test';

// Match detail page layout: summary card (winner · when · duration) and the
// results table sitting flush inside its card. Both presentations are pinned by
// dedicated demo fixtures — "Draw Team A/B" play a 5:5 draw, "Win Team A/B" a
// clear 7:2 win — so each branch runs on every fixture load instead of only when
// a random match happens to be a draw. The draw fixture was corrected after it
// was entered, the win never was, so together they cover both states of the
// audit footnote. The win also records who played, two players per side, so the
// Players column has names to show. Both fixtures pin a 30-minute duration (= fullScoreDuration),
// so their ELO deltas are deterministic too: both teams start at 1200, hence
// ±25 after the win and ±0 after the equal-rating draw. A third fixture — "Fun
// Team A/B" (3:1, unrated) — pins the other side of the rule: fun matches show
// their type badge next to the outcome label in the summary card, and no Rating
// column in the table.

interface Fixture {
  label: string;
  teams: [string, string];
  scores: [string, string];
  // Rating column: bold after-state value and the "change · from old" subline.
  ratingValues: [string, string];
  ratingChanges: [string, string];
  ratingZero: boolean;
  // Who entered the anchor match, and who edited it later (null: never edited).
  enteredBy: string;
  editedBy: string | null;
}

const DRAW_FIXTURE: Fixture = {
  label: 'draw fixture',
  teams: ['Draw Team A', 'Draw Team B'],
  scores: ['5', '5'],
  ratingValues: ['1200', '1200'],
  ratingChanges: ['±0 · from 1200', '±0 · from 1200'],
  ratingZero: true,
  enteredBy: 'referee1',
  editedBy: 'admin1',
};

const WIN_FIXTURE: Fixture = {
  label: 'win fixture',
  teams: ['Win Team A', 'Win Team B'],
  scores: ['7', '2'],
  ratingValues: ['1225', '1175'],
  ratingChanges: ['+25 · from 1200', '−25 · from 1200'],
  ratingZero: false,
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

  // Guard against opening the wrong row: the heading names these two teams.
  const h1 = page.locator('h1');
  await expect(h1).toContainText(fixture.teams[0]);
  await expect(h1).toContainText(fixture.teams[1]);
};

// Assertions shared by both fixtures; returns the locators the state-specific
// checks still need.
const expectMatchPageLayout = async (page: Page, fixture: Fixture) => {
  // Heading hierarchy starts at h1 and names the match.
  const h1 = page.locator('h1');
  await expect(h1).toHaveCount(1);
  await expect(h1).not.toBeEmpty();
  await expect(page.locator('.breadcrumb [aria-current="page"]')).toHaveText(/Match #\d+/);
  await expect(page.locator('.match-head__eyebrow')).toHaveText(/(Official|Fun) match · .+ UTC · /);

  // Summary card: facts column to the right of the winner block on wide viewports.
  const summary = page.locator('section.match-summary');
  await expect(summary).toBeVisible();
  const winner = summary.locator('.match-summary__winner');
  const facts = summary.locator('.match-summary__facts');
  const winnerBox = await box(winner);
  const factsBox = await box(facts);
  expect(factsBox.x).toBeGreaterThanOrEqual(winnerBox.x + winnerBox.width - 1);
  expect(Math.abs(factsBox.y - winnerBox.y)).toBeLessThan(2);

  // The facts carry exactly When and Duration; the audit info lives outside the card.
  const factLabels = (await facts.locator('dt').allTextContents()).map((t) => t.trim());
  expect(factLabels).toEqual(['When', 'Duration']);
  // Official matches stay clean: no type badge in the summary card.
  await expect(summary.locator('.badge')).toHaveCount(0);
  // Converted to the viewer's zone, which every clock time names (tests/e2e/local_time.spec.ts).
  await expect(facts.locator('time')).toHaveText(/\d{2}:\d{2} UTC(?:[+\u2212]\d{1,2}(?::\d{2})?)?/);
  await expect(facts.locator('time').first()).toHaveAttribute('datetime', /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/);

  // Results table is flush: no body padding, the table head starts right below the card header.
  const resultsCard = page.locator('.card:has(table.match-results)');
  const resultsBody = resultsCard.locator('.card__body--flush');
  await expect(resultsBody).toHaveCSS('padding-top', '0px');
  await expect(resultsBody).toHaveCSS('padding-left', '0px');
  const headerBox = await box(resultsCard.locator('.card__header'));
  const theadBox = await box(resultsCard.locator('thead'));
  expect(Math.abs(theadBox.y - (headerBox.y + headerBox.height))).toBeLessThan(2);
  expect(Math.abs(theadBox.width - headerBox.width)).toBeLessThan(2);

  // Audit footnote: small lines below the results card, not a
  // box inside the summary. It always says who entered the match, and adds
  // "Last modified" only when someone changed it afterwards.
  await expect(summary.locator('.match-note')).toHaveCount(0);
  const notes = page.locator('.match-note');
  await expect(notes).toHaveCount(fixture.editedBy === null ? 1 : 2);
  const entry = notes.first();
  // \s+, not a space: the template spreads the line over several source lines,
  // and toHaveText does not collapse whitespace when it is given a regex.
  await expect(entry).toHaveText(new RegExp(`^Entered by\\s+${fixture.enteredBy}\\s+· `));
  await expect(entry.locator('a')).toHaveAttribute('href', /\/users\/\d+\/show$/);
  await expect(entry.locator('time')).toHaveAttribute('datetime', /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/);
  if (fixture.editedBy !== null) {
    await expect(notes.nth(1)).toHaveText(new RegExp(`^Last modified by\\s+${fixture.editedBy}\\s+· `));
  }
  const [noteBox, cardBox] = await Promise.all([box(entry), box(resultsCard)]);
  expect(noteBox.y).toBeGreaterThanOrEqual(cardBox.y + cardBox.height - 1);

  // Fixed column layout: rank narrow, score right-aligned with a real minus sign
  // where negative. Every fixture is a 2-team match, so the columns are exact.
  const rows = resultsCard.locator('tbody tr');
  await expect(rows).toHaveCount(2);
  const rankBox = await box(rows.first().locator('.match-results__rank'));
  expect(rankBox.width).toBeLessThan(100);
  const scoreAlign = await rows.first().locator('.match-results__score').evaluate((td) => getComputedStyle(td).textAlign);
  expect(['end', 'right']).toContain(scoreAlign);

  const tableScores = (await rows.locator('.match-results__score').allTextContents()).map((s) => s.trim());
  expect(tableScores).toEqual([...fixture.scores]);
  for (const score of tableScores) {
    expect(score).toMatch(/^(−?\d+)$/);
  }

  // Rating column between Score and Color: bold after-state value over the
  // muted signed subline, right-aligned like the score, zero-change muted.
  // Both fixtures are official matches, so the column always exists here.
  await expect(resultsCard.locator('thead th.match-results__rating')).toHaveText('Rating');
  const ratingCells = rows.locator('td.match-results__rating');
  await expect(ratingCells).toHaveCount(2);
  const ratingAlign = await ratingCells.first().evaluate((td) => getComputedStyle(td).textAlign);
  expect(['end', 'right']).toContain(ratingAlign);
  expect((await ratingCells.locator('.rating-value').allTextContents()).map((s) => s.trim())).toEqual([
    ...fixture.ratingValues,
  ]);
  await expect(ratingCells.locator('.rating-line')).toHaveText([...fixture.ratingChanges]);
  // The signed change is its own element, apart from "· from 1200".
  await expect(ratingCells.locator('.rating-line > .rating-change')).toHaveText(
    fixture.ratingChanges.map((line) => line.split(' ')[0]),
  );
  await expect(ratingCells.locator('.rating-cell--zero')).toHaveCount(fixture.ratingZero ? 2 : 0);

  // Rank column is sorted ascending and starts at 1.
  const ranks = (await rows.locator('.match-results__rank').allTextContents()).map((r) => Number(r.trim()));
  expect(ranks[0]).toBe(1);
  expect(ranks).toEqual([...ranks].sort((a, b) => a - b));

  return { summary, winner, facts, resultsCard, rows };
};

test('Desktop: draw fixture — summary and table agree on the all-level draw', async ({ page }) => {
  await openMatch(page, DRAW_FIXTURE);
  const { winner, rows } = await expectMatchPageLayout(page, DRAW_FIXTURE);

  // The winner block switches to the draw presentation.
  await expect(winner).toHaveClass(/match-summary__winner--draw/);
  await expect(winner.locator('.match-summary__label')).toHaveText('Draw');
  await expect(winner.locator('.match-summary__name')).toHaveText('Scores level');

  // No row is marked as winner and no summary score keeps the lead highlight.
  await expect(rows.filter({ has: page.locator(':scope.is-winner') })).toHaveCount(0);
  await expect(winner.locator('.match-summary__score-value .is-lead')).toHaveCount(0);

  // Both teams share rank 1; the summary repeats the table's level score.
  const ranks = (await rows.locator('.match-results__rank').allTextContents()).map((r) => Number(r.trim()));
  expect(ranks).toEqual([1, 1]);
  const summaryScores = (
    await winner.locator('.match-summary__score-value span:not(.match-summary__sep)').allTextContents()
  ).map((s) => s.trim());
  expect(summaryScores).toEqual([...DRAW_FIXTURE.scores]);
});

test('Desktop: win fixture — summary and table agree on the winner', async ({ page }) => {
  await openMatch(page, WIN_FIXTURE);
  const { winner, rows } = await expectMatchPageLayout(page, WIN_FIXTURE);

  // Exactly one winner row: the team with the high score, named in the summary too.
  const winnerRows = rows.filter({ has: page.locator(':scope.is-winner') });
  await expect(winnerRows).toHaveCount(1);
  await expect(winnerRows.first().locator('td').nth(1)).toContainText(WIN_FIXTURE.teams[0]);
  await expect(winner).not.toHaveClass(/match-summary__winner--draw/);
  await expect(winner.locator('.match-summary__label')).toHaveText('Winner');
  await expect(winner.locator('.match-summary__name')).toContainText(WIN_FIXTURE.teams[0]);

  // Winner rows are tinted differently from the losing row.
  const otherRows = rows.filter({ hasNot: page.locator(':scope.is-winner') });
  await expect(otherRows).toHaveCount(1);
  const tint = (l: Locator) => l.evaluate((el) => getComputedStyle(el).backgroundColor);
  expect(await tint(winnerRows.first())).not.toBe(await tint(otherRows.first()));

  // The leading score in the summary is the winner row's score.
  await expect(winner.locator('.match-summary__score-value .is-lead')).toHaveText(WIN_FIXTURE.scores[0]);
});

test('Desktop: fun fixture — the type badge replaces the Rating column', async ({ page }) => {
  await openMatch(page, FUN_FIXTURE);

  const summary = page.locator('section.match-summary');
  const resultsCard = page.locator('.card:has(table.match-results)');

  // The badge is part of the match identity: next to the WINNER label in the
  // summary card, not buried in the table chrome — "this didn't count" is read
  // with the result. One badge, one place: the card header stays clean.
  const label = summary.locator('.match-summary__label');
  await expect(label).toContainText('Winner');
  await expect(label.locator('.badge')).toHaveText('Fun match');
  await expect(resultsCard.locator('.card__header .badge')).toHaveCount(0);

  // No Rating column anywhere — not as a header, not as cells, not even as
  // labels on the stacked mobile cards (a column of dashes would be noise).
  await expect(resultsCard.locator('th.match-results__rating')).toHaveCount(0);
  await expect(resultsCard.locator('td.match-results__rating')).toHaveCount(0);
  const rows = resultsCard.locator('tbody tr');
  await expect(rows).toHaveCount(2);
  const labels = await rows.first().locator('td').evaluateAll((tds) => tds.map((td) => td.getAttribute('data-label')));
  expect(labels).toEqual(['Rank', 'Team', 'Score', 'Color', 'Players']);

  // The match itself renders normally — a fun match still has a winner.
  const tableScores = (await rows.locator('.match-results__score').allTextContents()).map((s) => s.trim());
  expect(tableScores).toEqual([...FUN_FIXTURE.scores]);
  await expect(rows.filter({ has: page.locator(':scope.is-winner') })).toHaveCount(1);
});

// The results table has fixed column widths. Every header and every cell must keep
// its content inside: in one theme the rating's line was 76px wider than its cell
// and ran over the score, and on tablets the fixed columns left 41px for the
// Players column, less than its own padding. Its header read "P", and the names
// ran under the card's edge.
const useTheme = (page: Page, theme: string): Promise<void> =>
  page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);

// The cells whose content sticks out of their content box, each as "row 1, Players: 23px".
const overhang = (cells: Locator): Promise<string[]> =>
  cells.evaluateAll((all) =>
    all.flatMap((cell) => {
      const style = window.getComputedStyle(cell);
      const box = cell.getBoundingClientRect();
      // A header kept for screen readers only is one pixel wide and shows nothing.
      if (box.width <= 1) {
        return [];
      }
      const inner = { left: box.left + parseFloat(style.paddingLeft), right: box.right - parseFloat(style.paddingRight) };
      // Text boxes and element boxes: a theme's arrow is generated content,
      // so only its element's box shows it.
      const range = document.createRange();
      range.selectNodeContents(cell);
      const boxes = [...range.getClientRects(), ...[...cell.querySelectorAll('*')].map((el) => el.getBoundingClientRect())];
      const px = Math.max(
        0,
        ...boxes.filter((rect) => rect.width > 0).map((rect) => Math.max(rect.right - inner.right, inner.left - rect.left)),
      );
      const row = cell.closest('thead') ? 'header' : `row ${(cell.parentElement as HTMLTableRowElement).sectionRowIndex + 1}`;
      const column = cell.getAttribute('data-label') ?? cell.getAttribute('aria-label') ?? cell.textContent?.trim();
      return px > 0.5 ? [`${row}, ${column}: ${Math.round(px)}px`] : [];
    }),
  );

// The names that are split over two lines. A list of names wraps between names.
const splitNames = (names: Locator): Promise<string[]> =>
  names.evaluateAll((all) => all.filter((name) => name.getClientRects().length > 1).map((name) => name.textContent ?? ''));

// The left and right edges of the cells of every row, the header row first. The
// players are left out: on tablets they stand on a line of their own.
const columnEdges = (table: Locator): Promise<number[][]> =>
  table.locator('tr').evaluateAll((rows) =>
    rows.map((row) =>
      [...row.querySelectorAll('th:not(.match-results__players), td:not(.match-results__players)')].flatMap((cell) => {
        const box = cell.getBoundingClientRect();
        return [Math.round(box.left), Math.round(box.right)];
      }),
    ),
  );

const expectColumnsToLineUp = async (table: Locator) => {
  const [header, ...rows] = await columnEdges(table);
  for (const row of rows) {
    expect(row).toEqual(header);
  }
};

// Who played in the win fixture: one list per team in rank order, the names sorted.
const WIN_PLAYERS = [['player1', 'player2'], ['referee1', 'testuser']];

// The longest names the league allows: 30 characters for a team, 31 for a
// callsign. One callsign has no place to wrap at, and a side can field more
// players than the two of the fixture.
const LONGEST_TEAM = 'Unpronounceable Tankdestroyers';
const LONGEST_PLAYERS = ['LongestCallsignWithThirtyOneChr', 'second longest call sign of all', 'tank_commander_42', 'x'];

// Daylight sets the change in bold mono with an arrow, the widest form; dark
// stands for the themes without rating colours. 640px is the narrowest screen
// that shows the table with columns, 768px a tablet held upright.
for (const theme of ['daylight', 'dark']) {
  for (const width of [640, 768, 1024, 1280]) {
    test.describe(`Results table at ${width}px in ${theme}`, () => {
      test.use({ viewport: { width, height: 900 } });

      test('every header and every cell keeps its content inside', async ({ page }) => {
        await useTheme(page, theme);
        await openMatch(page, WIN_FIXTURE);

        const table = page.locator('table.match-results');
        const cells = table.locator('th, td');
        // Six headers and two rows of six cells.
        await expect(cells).toHaveCount(18);
        // The table with a header row, not the stacked cards of narrow screens.
        await expect(table.locator('thead')).toBeVisible();
        // The page promises no order for the players of a team, so neither does the test.
        const players = table.locator('td.match-results__players');
        await expect(players.locator('a')).toHaveCount(4);
        for (const [row, names] of WIN_PLAYERS.entries()) {
          expect((await players.nth(row).locator('a').allTextContents()).sort()).toEqual(names);
        }
        expect(await overhang(cells)).toEqual([]);
        // A column too narrow for a short callsign would split it letter by letter.
        expect(await splitNames(players.locator('a'))).toEqual([]);
        await expectColumnsToLineUp(table);

        // Six columns need a table of about 896px. A narrower table has five, and
        // the players stand on a line of their own under the name of their team.
        const firstRow = table.locator('tbody tr').first();
        const [teamName, colorCell, firstPlayer, tableBox] = await Promise.all([
          box(firstRow.locator('.match-results__team a')),
          box(firstRow.locator('.match-results__color')),
          box(firstRow.locator('.match-results__players a').first()),
          box(table),
        ]);
        if (width < 1024) {
          expect(firstPlayer.y).toBeGreaterThanOrEqual(teamName.y + teamName.height);
          expect(Math.abs(firstPlayer.x - teamName.x)).toBeLessThan(1);
          expect(Math.abs(colorCell.x + colorCell.width - (tableBox.x + tableBox.width))).toBeLessThan(1);
        } else {
          expect(firstPlayer.x).toBeGreaterThanOrEqual(colorCell.x + colorCell.width);
          expect(firstPlayer.y).toBeLessThan(teamName.y + teamName.height);
        }

        // The longest values the league can produce still fit.
        await table.locator('.rating-value').evaluateAll((all) => all.forEach((el) => { el.textContent = '1999'; }));
        await table.locator('.rating-change').evaluateAll((all) => all.forEach((el) => { el.textContent = '−100'; }));
        await table.locator('.rating-from').evaluateAll((all) => all.forEach((el) => { el.textContent = '· from 1999'; }));
        await table.locator('td.match-results__score').evaluateAll((all) => all.forEach((el) => { el.textContent = '−100'; }));
        await table.locator('td.match-results__team a').evaluateAll((all, name) => all.forEach((el) => { el.textContent = name; }), LONGEST_TEAM);
        await players.evaluateAll((all, names) => all.forEach((cell) => {
          const link = cell.querySelector('a')!;
          link.parentElement!.replaceChildren(...names.flatMap((name, index) => {
            const player = link.cloneNode() as HTMLAnchorElement;
            player.textContent = name;
            return index === 0 ? [player] : [', ', player];
          }));
        }), LONGEST_PLAYERS);
        expect(await overhang(cells)).toEqual([]);
        await expectColumnsToLineUp(table);
      });
    });
  }
}

test.describe('Results table on a tablet (768px)', () => {
  test.use({ viewport: { width: 768, height: 900 } });

  test('a team with nobody recorded gets no second line', async ({ page }) => {
    await openMatch(page, DRAW_FIXTURE);

    const table = page.locator('table.match-results');
    await expect(table.locator('thead')).toBeVisible();
    // The dash of the wide table needs its column header to mean something.
    const players = table.locator('td.match-results__players');
    await expect(players).toHaveCount(2);
    await expect(players.nth(0)).toBeHidden();
    await expect(players.nth(1)).toBeHidden();
    expect(await overhang(table.locator('th, td'))).toEqual([]);
    await expectColumnsToLineUp(table);
  });

  test('a fun match has four columns, and the last one ends at the card', async ({ page }) => {
    await openMatch(page, FUN_FIXTURE);

    const table = page.locator('table.match-results');
    await expect(table.locator('thead')).toBeVisible();
    expect(await overhang(table.locator('th, td'))).toEqual([]);
    await expectColumnsToLineUp(table);
    // No empty track where the rating would be.
    const [colorCell, tableBox] = await Promise.all([box(table.locator('td.match-results__color').first()), box(table)]);
    expect(Math.abs(colorCell.x + colorCell.width - (tableBox.x + tableBox.width))).toBeLessThan(1);
  });
});

test.describe('Results table on a desktop (1280px)', () => {
  test.use({ viewport: { width: 1280, height: 900 } });

  test('a team with nobody recorded shows a dash in the Players column', async ({ page }) => {
    await openMatch(page, DRAW_FIXTURE);

    const players = page.locator('table.match-results td.match-results__players');
    await expect(players).toHaveCount(2);
    await expect(players).toHaveText(['—', '—']);
    await expect(players.nth(0)).toBeVisible();
  });
});

test.describe('Mobile (390px)', () => {
  test.use({ viewport: { width: 390, height: 844 } });

  for (const fixture of [DRAW_FIXTURE, WIN_FIXTURE]) {
    test(`${fixture.label}: summary stacks and the results table falls back to labelled cards`, async ({ page }) => {
      await openMatch(page, fixture);

      const summary = page.locator('section.match-summary');
      const winnerBox = await box(summary.locator('.match-summary__winner'));
      const factsBox = await box(summary.locator('.match-summary__facts'));
      // Facts below the winner block, the two facts side by side.
      expect(factsBox.y).toBeGreaterThanOrEqual(winnerBox.y + winnerBox.height - 1);
      const [whenBox, durationBox] = await Promise.all([
        box(summary.locator('.match-summary__fact').nth(0)),
        box(summary.locator('.match-summary__fact').nth(1)),
      ]);
      expect(durationBox.x).toBeGreaterThan(whenBox.x + whenBox.width - 2);
      expect(Math.abs(durationBox.y - whenBox.y)).toBeLessThan(2);

      // The summary keeps exactly two facts; the audit footnote (pinned to the
      // fixture's entry and edit) sits below the results card instead.
      await expect(summary.locator('.match-summary__fact')).toHaveCount(2);
      const notes = page.locator('.match-note');
      await expect(notes).toHaveCount(fixture.editedBy === null ? 1 : 2);
      const [noteBox, cardBox] = await Promise.all([
        box(notes.first()),
        box(page.locator('.card:has(table.match-results)')),
      ]);
      expect(noteBox.y).toBeGreaterThanOrEqual(cardBox.y + cardBox.height - 1);

      // Stacked rows: every cell carries its translated label; body padding returns.
      const firstRow = page.locator('table.match-results tbody tr').first();
      await expect(firstRow).toHaveCSS('display', 'block');
      // Chromium reports the resolved text of the generated label, Firefox the
      // attr() function as written; then the attribute holds the text.
      const labels = await firstRow.locator('td').evaluateAll((tds) =>
        tds.map((td) => {
          const content = getComputedStyle(td, '::before').content;
          return content === 'attr(data-label)' ? td.getAttribute('data-label') : content.replace(/^"|"$/g, '');
        }),
      );
      expect(labels).toEqual(['Rank', 'Team', 'Score', 'Rating', 'Color', 'Players']);
      await expect(page.locator('.card__body--flush')).not.toHaveCSS('padding-left', '0px');

      // Nothing escapes the viewport horizontally.
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(overflow).toBeLessThanOrEqual(0);
    });
  }
});
