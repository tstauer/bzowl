import { test, expect, type Locator, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';
import { previousSeason } from './helpers/season';

// What every Daylight page shares (design/daylight/css/system.css): the size
// of the headings, cards whose title stands on the card without a band, and
// table cells that leave a phone room for the numbers.

test.beforeEach(async ({ context }) => {
  await context.addCookies([{ name: 'theme', value: 'daylight', url: 'http://nginx', sameSite: 'Lax' }]);
});

const css = (of: Locator, property: string): Promise<number> =>
  of.first().evaluate((el, name) => parseFloat(getComputedStyle(el).getPropertyValue(name)), property);

const openFirst = async (page: Page, list: string, selector: string): Promise<void> => {
  await page.goto(list);
  await page.goto((await page.locator(selector).first().getAttribute('href'))!);
};

// reader1's inbox is fixed (DemoDataStory): one message read, one unread. The
// tests look at the list and open the read message only, so the other one
// stays unread on a database that lives on.
const READ_MESSAGE = 'Welcome to the league';
const UNREAD_MESSAGE = 'The next season starts on Monday';
const openReadMessage = async (page: Page): Promise<void> => {
  await loginAs(page, 'reader1');
  await page.goto('/messages');
  await page.goto((await page.locator('.message-list-item__link', { hasText: READ_MESSAGE }).getAttribute('href'))!);
};

test('headings grow with the window', async ({ page }) => {
  for (const [width, heading, headline] of [[320, 33.6, 30.4], [1280, 52, 48]]) {
    await page.setViewportSize({ width, height: 900 });
    for (const path of ['/teams', '/matches', '/users', '/news']) {
      await page.goto(path);
      expect(await css(page.locator('main h1'), 'font-size'), `${path} at ${width}`).toBeCloseTo(heading, 0);
    }
    await openFirst(page, '/teams', 'main table a[href$="/show"]');
    expect(await css(page.locator('main h1'), 'font-size'), `team at ${width}`).toBeCloseTo(heading, 0);
    await openFirst(page, '/matches', 'a[href^="/matches/"][href$="/show"]');
    expect(await css(page.locator('main h1'), 'font-size'), `match at ${width}`).toBeCloseTo(headline, 0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
  }
});

test('the title of a card stands on the card, without a band', async ({ page }) => {
  for (const [width, padding] of [[320, 20], [1280, 28]]) {
    await page.setViewportSize({ width, height: 900 });
    await openFirst(page, '/matches', 'a[href^="/matches/"][href$="/show"]');
    const card = page.locator('.match-result');
    expect(await css(card.locator('.card__header'), 'border-bottom-width')).toBe(0);
    expect(await css(card.locator('.card__header'), 'padding-left')).toBe(padding);
    expect(await css(card.locator('.card__body'), 'padding-left')).toBe(padding);
    expect(await css(card.locator('.card__title'), 'font-size')).toBeCloseTo(22.4, 1);
  }
});

test('"What happens" on a page that asks first is a card title', async ({ page }) => {
  await loginAs(page, 'admin1');
  await openFirst(page, '/matches', 'a[href^="/matches/"][href$="/show"]');
  await page.goto(page.url().replace(/\/show$/, '/delete'));
  expect(await css(page.locator('#what-happens'), 'font-size')).toBeCloseTo(22.4, 1);
});

test('the trail and Cancel are links in ultramarine, as every link', async ({ page }) => {
  await loginAs(page, 'admin1');
  await openFirst(page, '/matches', 'a[href^="/matches/"][href$="/show"]');
  await page.goto(page.url().replace(/\/show$/, '/delete'));
  const color = (of: Locator) => of.first().evaluate((el) => getComputedStyle(el).color);
  expect(await color(page.locator('.breadcrumb__link'))).toBe('rgb(45, 62, 201)');
  expect(await color(page.locator('.form-actions a.btn--quiet'))).toBe('rgb(45, 62, 201)');
});

test('activity is a number to compare, in the Mono sister, on the player and the team page', async ({ page }) => {
  const font = (of: Locator) => of.first().evaluate((el) => getComputedStyle(el).fontFamily);
  await loginAs(page, 'captain1');
  await openFirst(page, '/users', 'main table a[href$="/show"]');
  const player = page.locator('dt', { hasText: /^Activity/ }).locator('xpath=following-sibling::dd[1]');
  expect(await font(player.locator('.facts__num'))).toContain('Mono');
  await openFirst(page, '/teams', 'main table a[href$="/show"]');
  expect(await font(page.locator('.team-about__num'))).toContain('Mono');
});

test('table cells stand 8 px apart from their edges, as on the reference', async ({ page }) => {
  for (const width of [320, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/teams');
    const cell = page.locator('main table tbody tr').first().locator('td, th').nth(1);
    expect(await css(cell, 'padding-left'), `at ${width}`).toBe(8);
    expect(await css(page.locator('main table thead th'), 'font-size')).toBeLessThanOrEqual(15.2);
  }
});

// docs/design/daylight.md "Width"; every theme, so one other stands for them.
for (const theme of ['daylight', 'dark']) {
  test(`header, content and footer use the width up to 1216 px in ${theme}`, async ({ page, context }) => {
    await context.addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);
    await page.goto('/matches');
    for (const [width, gutter] of [[375, 16], [700, 16], [767, 16], [768, 32], [1000, 32], [1240, 32], [1280, 32], [1600, 192]]) {
      await page.setViewportSize({ width, height: 900 });
      const gutters = await page.evaluate(() => [...document.querySelectorAll('.container')].map((el) => {
        const box = el.getBoundingClientRect();
        const { paddingLeft, paddingRight } = getComputedStyle(el);
        return [box.left + parseFloat(paddingLeft), document.documentElement.clientWidth - box.right + parseFloat(paddingRight)];
      }));
      expect.soft(gutters, `${width} px`).toEqual(Array(3).fill([gutter, gutter]));
    }
  });
}

// design/daylight team-admin: the room between name and buttons is the name's.
test('beside its buttons a team\'s rank and members stay on one line at 900 px', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.setViewportSize({ width: 900, height: 900 });
  await openFirst(page, '/teams', '.table--ranking .col-name a:text-is("Captain Team")');
  await page.locator('.team-head .page-actions').waitFor();
  // The reference's three buttons; an admin without a team has "Join team" too.
  await page.locator('.team-head .page-actions').evaluate((el) => [...el.children].slice(0, -3).forEach((button) => button.remove()));
  // And the reference's line. Rating and rank hang on the random league, and
  // a rank of two digits takes a second line here.
  await page.locator('.team-head__meta').evaluate((el, [rating, rank, members]) => {
    el.querySelector('.rating__num')!.textContent = rating;
    el.children[1].textContent = rank;
    el.children[2].textContent = members;
  }, ['1260', '· rank 1 of 16', '· 8 members']);
  const [head, first, last, buttons] = await Promise.all(['.team-head__id', '.team-head__meta > :first-child', '.team-head__meta > :last-child', '.team-head .page-actions']
    .map(async (part) => (await page.locator(part).boundingBox())!));
  expect(buttons.x - head.x - head.width).toBeCloseTo(8, 0);
  expect(last.y).toBeLessThan(first.y + first.height / 2);
});

// design/daylight player-admin: the name takes the room it needs, no more.
test('a player\'s buttons stand beside the name while it fits on one line', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.goto('/users/6/show');
  const name = page.locator('.player-card h1 > span:not(.avatar)').first();
  const button = page.locator('.player-card .page-actions .btn').first();
  const beside = async () => {
    const [text, first] = [(await name.boundingBox())!, (await button.boundingBox())!];
    return first.y < text.y + text.height;
  };

  for (const [width, expected] of [[402, false], [768, true], [860, true], [1280, true]] as const) {
    await page.setViewportSize({ width, height: 900 });
    expect.soft(await beside(), `${width} px`).toBe(expected);
  }
  const middle = async (part: typeof name) => { const box = (await part.boundingBox())!; return box.y + box.height / 2; };
  expect(Math.abs(await middle(name) - await middle(button)), 'on one height').toBeLessThanOrEqual(1);

  await page.setViewportSize({ width: 768, height: 900 });
  await name.evaluate((el) => { el.textContent = 'xX_ThunderPyramidTeleporter_Xx'; });
  expect(await beside(), 'a long name keeps its line').toBe(false);
});

// The match list of a player or a team (components/match_list.html.twig).
// What its columns need hangs on values the fixtures leave to chance: the
// viewer's zone, a year on the date, the callsign of who entered a match.
// The tests write the values they mean into the list.
type ListValues = { date: string; clock: string; short: string; callsign: string; number?: string };

// The widest day with a year and the longest zone.
const LONGEST: ListValues = { date: 'Wed 30 May 2030,', clock: '20:00\u00a0UTC+13:45', short: '30 May 2030', callsign: 'keeling.carson' };
// The shortest date a list shows: a one-digit day of this year, for a viewer on UTC time.
const SHORTEST: ListValues = { date: 'Fri 1 May,', clock: '15:41\u00a0UTC', short: '1 May', callsign: 'mlang' };
// A callsign at the limit of its column (9rem).
const LONG_CALLSIGN = 'Grandmasterflashback';

// rows: the rows to write into, counted from 0; without it, every row.
const writeValues = async (matches: Locator, values: ListValues, rows?: number[]): Promise<void> => {
  // Written before its script has shown a date, a value would be replaced.
  await expect(matches.locator('time[data-when-style-value="datetime"]').first()).toHaveAttribute('data-when-zone');
  await matches.evaluate((list, { values, rows }) => {
    [...list.querySelectorAll('tbody tr')].filter((_, index) => !rows || rows.includes(index)).forEach((row) => {
      row.querySelectorAll('time[data-when-style-value="datetime"]').forEach((time) => {
        time.querySelector('.when__part--date')!.textContent = values.date;
        time.querySelector('.when__part--clock')!.textContent = values.clock;
      });
      row.querySelectorAll('time[data-when-style-value="short"]').forEach((time) => {
        // The date itself, not the UTC time beside it for screen readers.
        (time.querySelector('.when__trigger') ?? time).firstChild!.textContent = values.short;
      });
      row.querySelectorAll('.team-matches__entered a').forEach((link) => { link.textContent = values.callsign; });
      if (values.number) {
        row.querySelector('.team-matches__no a')!.textContent = values.number;
      }
      // The row of phones names who entered the match as plain text.
      // The name may stand in pieces, so all after the date is written anew.
      const meta = row.querySelector('.team-matches__meta')!;
      while (meta.lastChild !== meta.querySelector('time')) meta.lastChild!.remove();
      meta.append(` by ${values.callsign}`);
    });
  }, { values, rows });
};

const sideways = (matches: Locator): Promise<number> => matches.evaluate((el) => el.scrollWidth - el.clientWidth);

test('the matches of a player or a team fit their box at every width', async ({ page }) => {
  await loginAs(page, 'admin1');
  for (const path of ['/users/5/show', '/teams/11/show']) {
    await page.goto(path, { waitUntil: 'networkidle' });
    const matches = page.locator('.team-matches').first();

    // With the longest date and zone, from the row of phones to the wide table.
    await writeValues(matches, LONGEST);
    for (let width = 660; width <= 900; width += 10) {
      await page.setViewportSize({ width, height: 900 });
      expect.soft(await sideways(matches), `${path} at ${width} px`).toBeLessThanOrEqual(0);
    }

    // A callsign at its limit on top: from the smallest tablet held upright.
    // Narrower, with a match number of five digits as well, up to 14 px are
    // left to scroll (design/daylight README, "Match list: a date in two parts").
    // Rows that every list here has: the team's holds four matches.
    await writeValues(matches, { ...LONGEST, callsign: LONG_CALLSIGN }, [1, 3]);
    for (const width of [744, 768, 820, 880, 900]) {
      await page.setViewportSize({ width, height: 900 });
      expect.soft(await sideways(matches), `${path} with a long callsign at ${width} px`).toBeLessThanOrEqual(0);
    }
  }
});

// The played date takes one line again only where the longest values fit
// beside it. Measured with the themes' real fonts the columns need up to
// 905 px, in the themes with Verdana (Daylight: 831 px). No test browser has
// Verdana, so in skyblue the letters stand wider here, for the same width.
for (const { theme, spacing, need } of [{ theme: 'daylight', spacing: '0', need: 820 }, { theme: 'skyblue', spacing: '0.09em', need: 900 }]) {
  test(`above a tablet's width the match list holds the longest values in ${theme}`, async ({ page }) => {
    await loginAs(page, 'admin1');
    await page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);
    await page.goto('/users/5/show', { waitUntil: 'networkidle' });
    await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
    const matches = page.locator('.team-matches').first();
    await writeValues(matches, { ...LONGEST, callsign: LONG_CALLSIGN, number: '#48888' });
    // A date is a button, which does not take the spacing from the table.
    await page.evaluate((spacing) => document.styleSheets[0].insertRule(`.team-matches__table, .team-matches__table button { letter-spacing: ${spacing}; }`), spacing);

    // The width of the table when nothing gives it more: the values are as
    // long as they are meant to be, or the rest proves nothing.
    await page.setViewportSize({ width: 1280, height: 900 });
    const needed = await matches.locator('table').evaluate((table: HTMLElement) => {
      table.style.width = 'min-content';
      const { width } = table.getBoundingClientRect();
      const { marginLeft, marginRight } = getComputedStyle(table);
      table.style.width = '';
      return width + parseFloat(marginLeft) + parseFloat(marginRight);
    });
    expect(needed, 'the columns with a date on one line').toBeGreaterThan(need);

    for (const width of [870, 882, 890, 910, 930, 950, 970, 990, 1000, 1024]) {
      await page.setViewportSize({ width, height: 900 });
      expect.soft(await sideways(matches), `at ${width} px`).toBeLessThanOrEqual(0);
    }
  });
}

// Between the row of phones (below 43rem of room) and the wide table (from
// 58rem) both dates stand on two lines, the line broken between their two
// parts (docs/design/daylight.md, "Dates day first"). The checks go by the
// place of a part in the page, never by its name: another language may put
// the clock first, or run from right to left.
type DateLines = { parts: number; lines: number[]; tops: number[]; bottoms: number[]; starts: number[]; asWritten: boolean[] };

const dateLines = (matches: Locator, column: string): Promise<DateLines[]> =>
  matches.locator(`td.team-matches__${column} time`).evaluateAll((times) => times.map((time) => {
    const parts = [...time.querySelectorAll('.when__part')];
    const rtl = getComputedStyle(time).direction === 'rtl';
    // Where the words of a part stand. Its element also holds the break the
    // style sheet draws before it, on the line above.
    const words = parts.map((part) => {
      const range = document.createRange();
      range.selectNodeContents(part);
      return range;
    });
    const boxes = words.map((range) => range.getBoundingClientRect());
    return {
      parts: parts.length,
      // Text from right to left comes in several boxes on one line.
      lines: words.map((range) => new Set([...range.getClientRects()].map((box) => Math.round(box.top))).size),
      tops: boxes.map((box) => Math.round(box.top)),
      bottoms: boxes.map((box) => Math.round(box.bottom)),
      // Where a part starts in reading direction.
      starts: boxes.map((box) => Math.round(rtl ? box.right : box.left)),
      // Its words from left to right in the order they are written: an
      // English part read from right to left would say "UTC+2 20:00".
      asWritten: parts.map((part) => {
        const text = part.firstChild as Text;
        const lefts = [...text.data.matchAll(/[^\s\u00a0]+/g)].map((word) => {
          const range = document.createRange();
          range.setStart(text, word.index!);
          range.setEnd(text, word.index! + word[0].length);
          return range.getBoundingClientRect().left;
        });
        return lefts.every((left, at) => at === 0 || left > lefts[at - 1]);
      }),
    };
  }));

const expectTwoLines = async (matches: Locator, label: string): Promise<void> => {
  for (const column of ['played', 'entered']) {
    const dates = await dateLines(matches, column);
    expect(dates.length, `${label}: ${column} has dates`).toBeGreaterThan(0);
    for (const [row, date] of dates.entries()) {
      const where = `${label}, ${column}, row ${row + 1}`;
      expect(date.parts, `${where}: two parts`).toBe(2);
      expect(date.lines, `${where}: no part breaks inside`).toEqual([1, 1]);
      expect(date.tops[1], `${where}: the second part stands below the first`).toBeGreaterThanOrEqual(date.bottoms[0] - 1);
      expect(date.tops[1] - date.bottoms[0], `${where}: and right below, without an empty line`).toBeLessThan((date.bottoms[0] - date.tops[0]) / 2);
      expect(Math.abs(date.starts[1] - date.starts[0]), `${where}: both parts start at the same edge`).toBeLessThanOrEqual(1);
      expect(date.asWritten, `${where}: each part reads as it is written`).toEqual([true, true]);
    }
  }
};

// The themes beside Daylight. Where a column is as wide as its date, the space
// after the date wrapped by itself in Chrome and the drawn break added an
// empty line.
test('the clock stands right below its date where the column is as wide as the date', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.context().addCookies([{ name: 'theme', value: 'skyblue', url: 'http://nginx', sameSite: 'Lax' }]);
  await page.goto('/users/5/show', { waitUntil: 'networkidle' });
  const matches = page.locator('.team-matches').first();
  await writeValues(matches, { ...LONGEST, callsign: 'mlang' });
  for (const width of [744, 768, 820, 880, 990]) {
    await page.setViewportSize({ width, height: 900 });
    await expectTwoLines(matches, `at ${width} px`);
  }
});

// Five columns need room beside each other: on a tablet held upright the cells
// have the padding they have in Daylight, in every theme. With 16 px at the
// sides a year on the date was too much for the themes with Verdana. The
// letters stand wider here, as above.
test('on a tablet held upright the match list fits with letters as wide as Verdana', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.context().addCookies([{ name: 'theme', value: 'skyblue', url: 'http://nginx', sameSite: 'Lax' }]);
  await page.goto('/users/5/show', { waitUntil: 'networkidle' });
  const matches = page.locator('.team-matches').first();
  await writeValues(matches, LONGEST);
  await writeValues(matches, { ...LONGEST, callsign: LONG_CALLSIGN }, [1]);
  await page.evaluate(() => document.styleSheets[0].insertRule('.team-matches__table, .team-matches__table button { letter-spacing: 0.09em; }'));
  const padding = (cell: string): Promise<string[]> => matches.locator(cell).first().evaluate((el) => [getComputedStyle(el).paddingLeft, getComputedStyle(el).paddingRight]);

  for (const width of [744, 768, 800, 820, 990]) {
    await page.setViewportSize({ width, height: 900 });
    expect.soft(await sideways(matches), `at ${width} px`).toBeLessThanOrEqual(0);
    expect.soft(await padding('td.team-matches__played'), `the cells at ${width} px`).toEqual(['8px', '8px']);
    expect.soft(await padding('.team-matches__caption'), `the line above them at ${width} px`).toEqual(['8px', '8px']);
  }
  // With more room the theme's own.
  await page.setViewportSize({ width: 1000, height: 900 });
  expect(await padding('td.team-matches__played'), 'the cells at 1000 px').toEqual(['16px', '16px']);
});

test('on a tablet held upright both dates of the match list stand on two lines', async ({ page }) => {
  await loginAs(page, 'admin1');
  for (const path of ['/users/5/show', '/teams/11/show']) {
    await page.goto(path, { waitUntil: 'networkidle' });
    const matches = page.locator('.team-matches').first();

    // A list in January: short dates of the new year above long ones of the
    // old, and one callsign at its limit. Left to itself a short date would
    // stand on one line beside the others.
    await writeValues(matches, LONGEST);
    await writeValues(matches, SHORTEST, [0, 2]);
    await writeValues(matches, { ...LONGEST, callsign: LONG_CALLSIGN }, [1]);

    for (const width of [744, 768, 820, 880, 990]) {
      await page.setViewportSize({ width, height: 900 });
      await expectTwoLines(matches, `${path} at ${width} px`);
      expect(await sideways(matches), `${path} at ${width} px`).toBeLessThanOrEqual(0);
    }

    // "by" keeps the line of the callsign it leads to: it starts less than
    // half a line below where the callsign's box starts. On the line above
    // it would stand a whole line higher.
    await page.setViewportSize({ width: 768, height: 900 });
    const by = await matches.locator('.team-matches__by').evaluateAll((lines) => lines.map((line) => {
      const word = document.createRange();
      word.selectNodeContents(line.firstChild!);
      const apart = Math.abs(word.getBoundingClientRect().top - line.querySelector('a')!.getBoundingClientRect().top);
      return apart / parseFloat(getComputedStyle(line).lineHeight);
    }));
    expect(by.length, `${path}: the list names who entered a match`).toBeGreaterThan(0);
    expect(Math.max(...by), `${path}: "by" on the line of its callsign`).toBeLessThan(0.5);

    // From 58rem of room the played date has its one line again.
    for (const width of [1000, 1280]) {
      await page.setViewportSize({ width, height: 900 });
      for (const date of await dateLines(matches, 'played')) {
        expect(date.tops[1], `${path} at ${width} px: played on one line`).toBe(date.tops[0]);
      }
      expect(await sideways(matches), `${path} at ${width} px`).toBeLessThanOrEqual(0);
    }

    // The rule knows no order: with the clock first, and from right to left.
    await page.setViewportSize({ width: 768, height: 900 });
    await matches.evaluate((list) => list.querySelectorAll('td time').forEach((time) => {
      const parts = time.querySelectorAll('.when__part');
      if (parts.length === 2) {
        parts[0].before(parts[1], ' ');
      }
    }));
    await expectTwoLines(matches, `${path}, the clock first`);
    await page.evaluate(() => { document.documentElement.dir = 'rtl'; });
    await expectTwoLines(matches, `${path}, from right to left`);
    await page.evaluate(() => { document.documentElement.dir = 'ltr'; });
  }
});

test('the content column is 1216 px wide at most, and the menu keeps its row beside a long callsign', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.setViewportSize({ width: 1920, height: 900 });
  await page.goto('/teams');
  expect(Math.round((await page.locator('main').boundingBox())!.width)).toBe(1216);

  // The callsign shows from 1280 px on.
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.locator('.account__name').evaluate((el) => { el.textContent = 'WWWWWWWWWWWWWWWW'; });
  const tops = await page.locator('#main-navigation-menu .nav--item').evaluateAll((items) => items.map((item) => Math.round(item.getBoundingClientRect().top)));
  expect(new Set(tops).size).toBe(1);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(1280);
});

test('the numbers of a team stay inside their card', async ({ page }) => {
  for (const width of [320, 1024, 1280, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    await openFirst(page, '/teams', 'main table a[href$="/show"]');
    const over = await page.locator('section[aria-labelledby="team-stats-title"] .card__body').evaluate((body) => {
      const edge = body.getBoundingClientRect().right - parseFloat(getComputedStyle(body).paddingRight);
      return Math.max(...[...body.querySelectorAll('dt, dd')].map((el) => {
        const text = document.createRange();
        text.selectNodeContents(el);
        return text.getBoundingClientRect().right - edge;
      }));
    });
    expect(over, `at ${width}`).toBeLessThanOrEqual(0.5);
  }
});

// docs/design/daylight.md, "A title stands close" (the user, 2026-12-18).
test('title, tabs, their text and the table of the team list stand 16 px apart', async ({ page }) => {
  for (const width of [375, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    for (const path of ['/teams', '/teams/inactive']) {
      await page.goto(path);
      const gaps = await page.evaluate(() => {
        const boxes = ['h1', '.folder-tabs', '.tab-lede', '.table-wrapper'].map((part) => document.querySelector(`main ${part}`)!.getBoundingClientRect());
        return boxes.slice(1).map((box, i) => Math.round(box.top - boxes[i].bottom));
      });
      expect(gaps, `${path} at ${width}`).toEqual([16, 16, 16]);
    }
  }
});

test('the sorted heading has its arrow, the other one the line of a link', async ({ page }) => {
  await openFirst(page, '/teams', '.table--ranking .col-name a');
  const line = (column: string) => page.locator(`th[data-column="${column}"] .sort-link`).evaluate((link) => getComputedStyle(link).textDecorationLine);
  expect(await line('no')).toBe('none');
  expect(await line('played')).toBe('underline');
});

test('the roster keeps country and last visit on phones, under the callsign', async ({ page }) => {
  await openFirst(page, '/teams', '.table--ranking .col-name a');
  for (const [width, phone] of [[320, true], [375, true], [1280, false]] as const) {
    await page.setViewportSize({ width, height: 900 });
    await expect(page.locator('.roster .row-meta').first()).toBeVisible({ visible: phone });
    await expect(page.locator('.roster td.col-wide').first()).toBeVisible({ visible: !phone });
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
  }
});

test('tangerine stays for "you" and "new": the captain\'s tag is sky, the facts\' labels step back', async ({ page }) => {
  await openFirst(page, '/teams', '.table--ranking .col-name a');
  await expect(page.locator('.badge--captain').first()).toHaveCSS('background-color', 'rgb(230, 234, 255)');
  await expect(page.locator('.badge--captain').first()).toHaveCSS('color', 'rgb(31, 44, 153)');
  const size = (selector: string) => page.locator(selector).first().evaluate((el) => parseFloat(getComputedStyle(el).fontSize));
  expect(await size('.dl-grid dt')).toBeLessThan(await size('.dl-grid dd'));
  await expect(page.locator('.dl-grid .rating__num')).toHaveCSS('font-weight', '700');
  // The order in bold, the explanation beside it not.
  await expect(page.locator('.team-matches__caption span')).toHaveCSS('font-weight', '400');
});

test('the headers of the team list share one typeface, the numbers keep theirs', async ({ page }) => {
  await page.goto('/teams');
  const fonts = (cells: string) => page.locator(`.table--ranking ${cells}`).evaluateAll((all) => [...new Set(all.map((cell) => getComputedStyle(cell).fontFamily))]);
  expect(await fonts('thead th')).toHaveLength(1);
  expect((await fonts('tbody .col-num'))[0]).toContain('Mono');
});

test('a team name keeps its words whole', async ({ page }) => {
  await loginAs(page, 'player1');
  for (const width of [320, 375, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/teams');
    const broken = await page.locator('.table--ranking .col-name > a:first-child').evaluateAll((links) => links.flatMap((link) => {
      const text = link.firstChild as Text;
      return [...text.data.matchAll(/[^\s-]+/g)].filter((word) => {
        const range = document.createRange();
        range.setStart(text, word.index);
        range.setEnd(text, word.index + word[0].length);
        return [...range.getClientRects()].filter((box) => box.width > 0).length > 1;
      }).map((word) => word[0]);
    }));
    expect(broken, `at ${width}`).toEqual([]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
  }
});

test('a late entry wears the amber note with a clock', async ({ page }) => {
  await openFirst(page, '/teams', '.table--ranking .col-name a:text-is("Captain Team")');
  const note = page.locator('.team-matches__match .late-tag').first();
  await expect(note).toHaveText(/^Entered \d+ days after the match$/);
  await expect(note.locator('svg[aria-hidden="true"]')).toBeVisible();
});

// The country is random in the fixtures and a long one rightly takes a second
// line, so the test writes a short one into the first row.
test('the roster shows the flag on phones too', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 900 });
  await openFirst(page, '/teams', '.table--ranking .col-name a:text-is("Captain Team")');
  const line = page.locator('.roster .row-meta').first();
  await expect(line.locator('.country-flag')).toBeVisible();
  await line.locator('.nation').evaluate((nation) => { nation.lastChild!.textContent = 'Germany'; });
  expect((await line.boundingBox())!.height, 'flag, country and visit share a line').toBeLessThan(32);
});

test('the welcome stays smaller than a page\'s title, the data is the page', async ({ page }) => {
  for (const [width, size] of [[320, 25.6], [1280, 36]]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/');
    expect(await css(page.locator('.home-intro__title'), 'font-size'), `at ${width}`).toBeCloseTo(size, 0);
  }
});

test('tags are filled: sky, a fun match amber', async ({ page }) => {
  await page.goto('/matches');
  await expect(page.locator('.badge', { hasText: /^Draw$/ }).first()).toHaveCSS('background-color', 'rgb(230, 234, 255)');
  await expect(page.locator('.badge', { hasText: /^Fun match$/ }).first()).toHaveCSS('background-color', 'rgb(255, 241, 214)');
});

test('buttons are bold with an edge of 2 px and 44 px high, page links blue', async ({ page }) => {
  await page.goto('/');
  const button = page.locator('.home-intro .btn--secondary');
  await expect(button).toHaveCSS('font-weight', '700');
  await expect(button).toHaveCSS('border-top-width', '2px');
  expect((await button.boundingBox())!.height).toBeGreaterThanOrEqual(44);
  await page.goto('/matches');
  const next = page.locator('.pagination__link[rel="next"]').first();
  await expect(next).toHaveCSS('color', 'rgb(45, 62, 201)');
  await expect(next).toHaveCSS('font-weight', '700');
});

test('the last matches under "Your team" are part of its card, without a frame', async ({ page }) => {
  await loginAs(page, 'captain1');
  await page.goto('/');
  const table = page.locator('.your-team .table-wrapper');
  await page.locator('.home-your-team').scrollIntoViewIfNeeded();
  await expect(table).toHaveCSS('border-top-width', '0px');
});

test('the sentence in the head of the player list keeps its distance', async ({ page }) => {
  await page.goto('/users');
  const lede = (await page.locator('.page-lede').boundingBox())!;
  const online = (await page.locator('.online-players').boundingBox())!;
  expect(online.y - (lede.y + lede.height)).toBeGreaterThanOrEqual(16);
});

test('the footer holds the theme at its end, named in words, easy to hit', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/matches');
  const select = page.locator('#theme-switcher');
  await expect(select.locator('option:checked')).toHaveText('Daylight');
  await expect(select.locator('option[value="simple-orange"]')).toHaveText('Simple orange');
  const box = (await select.boundingBox())!;
  expect(box.height).toBeGreaterThanOrEqual(44);
  const zone = (await page.locator('.site-footer__timezone').boundingBox())!;
  expect(Math.abs(zone.y + zone.height / 2 - (box.y + box.height / 2)), 'on one line').toBeLessThan(8);
  expect(Math.round(box.x + box.width)).toBe(1280 - 32);
});

test('the sections of the profile form stand apart, at most 48rem wide', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await loginAs(page, 'player1');
  await page.goto(((await page.locator('.account-menu a[href^="/users/"]').first().getAttribute('href'))!).replace('/show', '/edit'));

  const sections = await page.locator('main .form-section').evaluateAll((els) => els.map((el) => {
    const box = el.getBoundingClientRect();
    return { top: box.top, bottom: box.bottom, width: box.width };
  }));
  expect(sections.length).toBe(3);
  sections.slice(1).forEach((section, i) => expect(section.top - sections[i].bottom).toBeGreaterThanOrEqual(24));
  const rem = await page.evaluate(() => parseFloat(getComputedStyle(document.documentElement).fontSize));
  expect(sections[0].width).toBeLessThanOrEqual(48 * rem);
});

// The player card alone keeps a line between its head (name and actions) and
// its facts, 20 px from each (design/daylight player; the user, 2026-12-16).
test('the player card divides its head from its facts by a line', async ({ page }) => {
  await loginAs(page, 'player1');
  for (const width of [320, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/users/5/show');
    const got = await page.locator('main .card').first().evaluate((card) => {
      const head = card.querySelector('.card__header')!;
      const r = (e: Element) => e.getBoundingClientRect();
      const action = [...head.querySelectorAll('a, button')].filter((e) => (e as HTMLElement).offsetParent).pop()!;
      const fact = card.querySelector('.card__body dt')!;
      return {
        line: getComputedStyle(head).borderBottomWidth,
        above: r(head).bottom - r(action).bottom,
        below: r(fact).top - r(head).bottom,
      };
    });
    expect(got.line, `at ${width}`).toBe('1px');
    expect(Math.abs(got.above - 20), `above the line at ${width}: ${got.above}`).toBeLessThanOrEqual(3);
    expect(Math.abs(got.below - 20), `below the line at ${width}: ${got.below}`).toBeLessThanOrEqual(3);
  }
});

// Fields as the reference (the user, 2026-12-17): 48 px high on phones,
// 50 px where the text grows, with 10 px corners.
test('form fields are 48 px high with 10 px corners', async ({ page }) => {
  await loginAs(page, 'admin1');
  for (const [width, height] of [[375, 48], [1280, 50]]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/teams/11/edit');
    for (const field of ['input[name$="[name]"]', 'select[name$="[owner]"]']) {
      const box = page.locator(field).first();
      expect(Math.round((await box.boundingBox())!.height), `${field} at ${width}`).toBe(height);
      expect(await css(box, 'border-top-left-radius'), `${field} at ${width}`).toBe(10);
    }
  }
  // The player picker is a field too.
  await page.goto('/matches/create');
  expect(await css(page.locator('.ts-control'), 'border-top-left-radius')).toBe(10);
});

// The red action keeps its extra distance on one line (24 px, the others
// 12 px); wrapped onto its own line it starts at the row's left edge
// (the user's expert panel, 2026-12-17).
test('a wrapped red action starts at the left edge, on one line it stands apart', async ({ page }) => {
  await loginAs(page, 'admin1');
  for (const [width, wrapped] of [[320, true], [375, true], [1280, false]] as const) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/users/4/show');
    const got = await page.locator('.page-actions').first().evaluate((row) => {
      const kids = [...row.children].map((k) => k.getBoundingClientRect());
      const red = row.querySelector('.btn--danger')!.getBoundingClientRect();
      const before = kids[kids.length - 2];
      return { wrapped: red.top > before.bottom - 1, indent: Math.round(red.left - kids[0].left), gap: Math.round(red.left - before.right) };
    });
    expect(got.wrapped, `at ${width}`).toBe(wrapped);
    if (wrapped) expect(got.indent, `indent at ${width}`).toBe(0);
    else expect(got.gap, `gap at ${width}`).toBe(24);
  }
});

// The sentence under a page's title (design/daylight .page-head__lede).
test('the sentence under a page title is larger than the text, in slate', async ({ page }) => {
  for (const path of ['/matches', '/users', '/teams/deactivated']) {
    await page.goto(path);
    const lede = page.locator('main .page-lede, main .match-list-intro').first();
    expect(await css(lede, 'font-size'), path).toBeCloseTo(18.4, 1);
    await expect(lede, path).toHaveCSS('color', 'rgb(78, 84, 112)');
  }
});

// The theme select looks like every other select (design/daylight .theme-picker).
test('the theme select looks like the other selects', async ({ page }) => {
  await page.goto('/matches');
  const select = page.locator('#theme-switcher');
  await expect(select).toHaveCSS('appearance', 'none');
  await expect(select).toHaveCSS('background-image', /svg/);
  expect(await css(select, 'border-top-left-radius')).toBe(10);
  expect(await css(page.locator('label[for="theme-switcher"]'), 'font-weight')).toBe(400);
});

// The picker's "clear" mark, with tom-select's own markup: no page of the
// demo data has a picker for one player.
test('an empty picker shows no mark to clear it', async ({ page }) => {
  await page.goto('/matches');
  const shown = await page.evaluate(() => ['', ' has-items'].map((items) => {
    document.querySelector('main')!.insertAdjacentHTML('beforeend',
      `<div class="ts-wrapper single plugin-clear_button${items}"><div class="ts-control"><input><div class="clear-button">×</div></div></div>`);
    return getComputedStyle(document.querySelector('main > .ts-wrapper:last-child .clear-button')!).display !== 'none';
  }));
  expect(shown).toEqual([false, true]);
});

// docs/design/daylight.md, "A title stands close" (the user, 2026-12-17).
test('a page title has 16 px above and below at every width', async ({ page }) => {
  await loginAs(page, 'admin1');
  for (const width of [375, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    for (const path of ['/matches/create', '/messages/create', '/users/4/edit', '/teams/11/deactivate']) {
      await page.goto(path);
      const gaps = await page.evaluate(() => {
        const box = (el: Element) => el.getBoundingClientRect();
        const title = document.querySelector('main h1')!;
        return [box(title).top - box(document.querySelector('main nav[aria-label="Breadcrumb"]')!).bottom,
          box(title.closest('.page-header')!.nextElementSibling!).top - box(title).bottom].map(Math.round);
      });
      expect(gaps, `${path} at ${width}`).toEqual([16, 16]);
    }
  }
});

// Kicker, title and sentence are one head (design/daylight .page-head).
test('the sentence stands 8 px under the title, the kicker 8 px above it', async ({ page }) => {
  for (const path of ['/matches', '/users', '/teams/deactivated']) {
    await page.goto(path);
    const title = (await page.locator('main h1').boundingBox())!;
    const lede = (await page.locator('main .page-lede, main .match-list-intro').first().boundingBox())!;
    expect(Math.round(lede.y - title.y - title.height), path).toBe(8);
  }
  await page.goto('/users');
  const kicker = (await page.locator('.page-kicker').boundingBox())!;
  expect(Math.round((await page.locator('main h1').boundingBox())!.y - kicker.y - kicker.height)).toBe(8);
});

// design/daylight page team: the rating is the head's second line, and a
// line parts the team's own text from the facts.
test('the team page shows its rating large and parts the description', async ({ page }) => {
  for (const width of [320, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/teams/11/show');
    const rating = page.locator('.team-head__meta .rating__num');
    await expect(rating).toHaveCSS('font-size', '24px');
    await expect(rating).toHaveCSS('font-weight', '700');
    await expect(rating).toHaveCSS('color', 'rgb(23, 26, 43)');
    await expect(page.locator('.team-about__description')).toHaveCSS('border-top-width', '1px');
  }
});

// design/daylight .table-wrap: the card is the frame, the lines belong to the table.
// Cards under 20rem keep 8 px, so names keep their words whole.
test('the lines of a table end 16 px before the edge of its card, 8 px on the narrowest phones', async ({ page }) => {
  await loginAs(page, 'admin1');
  for (const [width, inset] of [[320, 8], [375, 16], [1280, 16]]) {
    await page.setViewportSize({ width, height: 900 });
    for (const path of ['/teams', '/teams/inactive', '/users', '/teams/11/show', '/users/5/show', previousSeason(), '/teams/11/deactivate']) {
      await page.goto(path);
      const boxes = await page.locator('main .table-wrapper:not(.is-wide, .match-table-wrapper) > .table:not(.ledger)').evaluateAll((tables) => tables.map((table) => {
        const card = table.parentElement!.getBoundingClientRect();
        const own = table.getBoundingClientRect();
        const cells = [...(table as HTMLTableElement).tBodies[0].rows[0].cells].filter((cell) => cell.offsetWidth > 2);
        return [own.left - card.left, card.right - own.right, parseFloat(getComputedStyle(cells[0]).paddingLeft), parseFloat(getComputedStyle(cells.at(-1)!).paddingRight)].map(Math.round);
      }));
      expect(boxes.length, `${path} at ${width}`).toBeGreaterThan(0);
      // And the card's own line.
      for (const box of boxes) {
        expect(box, `${path} at ${width}`).toEqual([inset + 1, inset + 1, 8, 8]);
      }
    }
  }
});

// The shadow strips reach the card's edge, so only the table keeps the room.
test('a table that scrolls keeps the 16 px before its first and after its last column', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 900 });
  await page.goto('/teams/11/show');
  // Names break in their cells, so the table fits a phone: made wider than
  // the card here. Through the CSSOM: the CSP refuses an added style element.
  await page.evaluate(() => document.styleSheets[0].insertRule('.team-opponents { min-width: 40rem !important; }'));
  const card = page.locator('.table-wrapper.is-wide', { has: page.locator('.team-opponents') });
  const gaps = await card.evaluate((box) => {
    const edge = box.getBoundingClientRect();
    const table = box.querySelector('table')!;
    const start = table.getBoundingClientRect().left - edge.left;
    box.scrollLeft = box.scrollWidth;
    return [start, edge.right - table.getBoundingClientRect().right].map(Math.round);
  });
  expect(gaps).toEqual([17, 17]);
});

// The name a row is about is bold; other links in the row are not.
test('the name of a row is bold in the lists of teams and players', async ({ page }) => {
  for (const [path, names] of [['/teams', '.col-name > a'], ['/teams/inactive', '.col-name > a'], ['/users', '.col-player a'], ['/teams/11/show', '.player-cell__name'], [previousSeason(), '.col-name > a']]) {
    await page.goto(path);
    expect(await css(page.locator(`main tbody ${names}`), 'font-weight'), path).toBe(700);
  }
  await page.goto('/teams/11/show');
  expect(await css(page.locator('.team-opponents tbody th a'), 'font-weight')).toBe(400);
});

// A callsign may break at its seams (<wbr>), so each piece is a word.
test('names in the lists of players and the season keep their words whole at 320 px', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 900 });
  for (const path of ['/users', previousSeason()]) {
    await page.goto(path);
    const names = page.locator('main .table tbody th a');
    await expect(names.first(), path).toBeVisible();
    const broken = await names.evaluateAll((links) => links.flatMap((link) => [...link.childNodes]
      .filter((piece) => piece.nodeType === Node.TEXT_NODE)
      .flatMap((piece) => [...piece.textContent!.matchAll(/[^\s-]+/g)].filter((word) => {
        const range = document.createRange();
        range.setStart(piece, word.index);
        range.setEnd(piece, word.index + word[0].length);
        return [...range.getClientRects()].filter((box) => box.width > 0).length > 1;
      }).map((word) => word[0]))));
    expect(broken, path).toEqual([]);
  }
});

// design/daylight page teams: rank and rating are what the list is read for,
// and a row's second line belongs to its name.
test('in the team list rank and rating are bold, and the line under the name stands close', async ({ page }) => {
  for (const width of [320, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    // Inactive teams are not ranked, so their last rating stays quiet.
    await page.goto('/teams/inactive');
    await expect(page.locator('main tbody .rating__num').first()).toHaveCSS('font-weight', '400');
    await page.goto('/teams');
    const rating = page.locator('main tbody .rating__num').first();
    await expect(rating).toHaveCSS('font-weight', '700');
    await expect(rating).toHaveCSS('font-size', '18.4px');
    const rank = page.locator('main tbody .col-rank').first();
    await expect(rank).toHaveCSS('font-weight', '700');
    await expect(rank).toHaveCSS('color', 'rgb(78, 84, 112)');
    await expect(rank).toHaveCSS('text-align', 'start');
    await expect(page.locator('main thead th').nth(1)).toHaveCSS('font-weight', '700');
    // Or the line under the headings is drawn 3 px thick instead of 2.
    await expect(rank).toHaveCSS('border-top-width', '0px');
  }
  await page.setViewportSize({ width: 375, height: 900 });
  for (const path of ['/teams', '/users', '/teams/11/show']) {
    await page.goto(path);
    const row = page.locator('main tbody tr', { has: page.locator('.row-meta') }).first();
    await expect(row.locator('.row-meta')).toHaveCSS('font-size', '14px');
    await expect(row.locator('.row-meta')).toHaveCSS('margin-top', '0px');
    // Of the cell: a link's own line height does not bring two lines closer.
    const name = row.locator('th').first();
    expect(await css(name, 'line-height') / await css(name, 'font-size'), path).toBeCloseTo(1.3, 1);
  }
});

test('"New" in the message list is a small tag, as the other tags', async ({ page }) => {
  await loginAs(page, 'reader1');
  await page.goto('/messages');
  const tag = page.locator('.message-list-item', { hasText: UNREAD_MESSAGE }).locator('.badge');
  await expect(tag).toHaveText('New');
  await expect(tag).toHaveCSS('border-radius', '6px');
  await expect(tag).toHaveCSS('font-size', '12px');
  expect((await tag.boundingBox())!.height).toBeLessThanOrEqual(18.5);
});

test('date and author of a news entry stand right under its title', async ({ page }) => {
  for (const width of [375, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/news');
    const entry = page.locator('.news-feed--page .news-entry').first();
    const title = (await entry.locator('.news-entry__title').boundingBox())!;
    const meta = (await entry.locator('.news-entry__meta').boundingBox())!;
    const text = (await entry.locator('.news-entry__text').boundingBox())!;
    expect(Math.abs(Math.round(meta.y - title.y - title.height)), `at ${width}`).toBe(0);
    expect(Math.round(text.y - meta.y - meta.height), `at ${width}`).toBe(8);
    expect(await css(entry.locator('.news-entry__title'), 'line-height') / await css(entry.locator('.news-entry__title'), 'font-size')).toBeCloseTo(1.15, 2);
  }
});

// design/daylight page bans-none: one quiet sentence, no box.
test('a list with nothing in it says so without a box', async ({ page }) => {
  await loginAs(page, 'player1');
  // Without a lede it stands where the list would.
  for (const [path, gap] of [['/bans', 32], ['/servers', 16]] as const) {
    await page.goto(path);
    const line = page.locator('main .page-empty');
    await expect(line, path).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await expect(line, path).toHaveCSS('color', 'rgb(78, 84, 112)');
    await expect(line, path).toHaveCSS('text-align', 'start');
    expect(await css(line, 'padding-top'), path).toBe(0);
    const above = await line.evaluate((el) => el.previousElementSibling!.lastElementChild!.getBoundingClientRect().bottom);
    expect(Math.round((await line.boundingBox())!.y - above), path).toBe(gap);
  }
});

// design/daylight pages players and matches: the search belongs to the head,
// the page numbers to their list.
test('the search stands 16 px under the sentence, the page numbers 16 px under their list', async ({ page }) => {
  for (const width of [320, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    for (const path of ['/users', '/matches', '/news']) {
      await page.goto(path);
      const pager = page.locator('main .pagination').first();
      expect(await pager.evaluate((el) => Math.round(el.getBoundingClientRect().top - el.previousElementSibling!.getBoundingClientRect().bottom)), `${path} at ${width}`).toBe(16);
    }
    for (const path of ['/users', '/matches']) {
      await page.goto(path);
      const lede = (await page.locator('main .page-lede, main .match-list-intro').first().boundingBox())!;
      expect(Math.round((await page.locator('main .search-fold').boundingBox())!.y - lede.y - lede.height), `${path} at ${width}`).toBe(16);
    }
  }
});

// design/daylight .form-section, .message, .news-item: one padding for every
// white box, as the match page's cards.
test('forms, messages and news have the padding of every card', async ({ page }) => {
  for (const [width, padding] of [[375, 20], [1280, 28]]) {
    await page.setViewportSize({ width, height: 900 });
    await openReadMessage(page);
    expect(await css(page.locator('.message-view'), 'padding-left'), `message at ${width}`).toBe(padding);
    expect(await css(page.locator('.message-view__subject'), 'font-size')).toBe(width === 375 ? 28 : 40);
    await page.goto('/news');
    expect(await css(page.locator('.news-feed--page .news-entry'), 'padding-left'), `news at ${width}`).toBe(padding);
    await loginAs(page, 'player1');
    await page.goto('/users/5/edit');
    expect(await css(page.locator('.form-section'), 'padding-left'), `form at ${width}`).toBe(padding);
  }
});

// design/daylight pages team-edit and player-edit.
test('the match list has bold headings and the winner stands out, as the reference', async ({ page }) => {
  for (const [width, path] of [[375, '/matches'], [1280, '/matches'], [1280, '/']] as const) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto(path);
    const list = page.locator('.match-table').first();
    await expect(list.locator('thead th').first(), path).toHaveCSS('font-weight', '700');
    await expect(list.locator('.is-winner .match-table__team a').first(), path).toHaveCSS('font-weight', '800');
    await expect(list.locator('.is-winner .match-table__score').first(), path).toHaveCSS('font-weight', '700');
    await expect(list.locator('tr:not(.is-winner) > .match-table__team a').first(), path).toHaveCSS('font-weight', '400');
  }
});

// A rule for the colour of these links on the page itself had taken their hover away.
test('a link on the page itself gets darker under the mouse, as every link', async ({ page }) => {
  for (const [path, link] of [
    ['/', '.section-head__more'], ['/users', '.page-foot a'], 
    ['/users?q=e&show=without', '.player-search__found a'], ['/matches?team=e&when=2026', '.match-search__months a'], ['/matches/517/show', '.match-note a'],
  ]) {
    await page.goto(path);
    const first = page.locator(link).first();
    await expect(first, link).toHaveCSS('color', 'rgb(45, 62, 201)');
    await first.hover();
    await expect(first, link).toHaveCSS('color', 'rgb(31, 44, 153)');
    await expect(first, link).toHaveCSS('text-decoration-thickness', '1px');
  }
});

// docs/design/daylight.md "Legibility before style". No words to read
// (design/daylight README "No words below 14 px"): the initial of a picture,
// and "New" in the message list, which is 12 px by an earlier decision.
const smallWords = (page: Page): Promise<string[]> => page.locator('main *').evaluateAll((all) => [...new Set(all
  .filter((el) => el.getClientRects().length && !el.closest('.visually-hidden, svg, [popover], .when__utc, .avatar, .unread-dot, .message-list .badge')
    && [...el.childNodes].some((node) => node.nodeType === Node.TEXT_NODE && node.textContent!.trim())
    && parseFloat(getComputedStyle(el).fontSize) < 14)
  .map((el) => `${el.className} ${getComputedStyle(el).fontSize}`))]);

for (const width of [375, 1280]) {
  test(`at ${width} px no words are smaller than 14 px`, async ({ page }) => {
    test.slow(); // twelve pages
    await loginAs(page, 'captain1');
    await page.setViewportSize({ width, height: 900 });
    for (const path of ['/', '/news', '/teams', '/teams/11/show', '/matches', '/matches/517/show', '/users', '/users/5/show', '/messages', '/seasons', previousSeason(), '/bans']) {
      await page.goto(path, { waitUntil: 'networkidle' });
      expect.soft(await smallWords(page), path).toEqual([]);
    }
    // captain1 has an unread message only by chance; reader1 always has one.
    await loginAs(page, 'reader1');
    await page.goto('/messages', { waitUntil: 'networkidle' });
    expect.soft(await smallWords(page), 'the list with an unread message').toEqual([]);
  });
}

test('the fields of a team in the match form stand 16 px apart', async ({ page }) => {
  await loginAs(page, 'referee1');
  await page.goto('/matches/create');
  const colours = page.locator('.match-side').first().locator('.form-group:has(.color-choices)');
  const players = page.locator('.match-side').first().locator('.form-group').filter({ hasText: 'Players' });
  await expect(colours).toBeVisible();
  expect(await gap(colours, players)).toBe(16);
});

test('a team\'s description ends with its text', async ({ page }) => {
  await page.goto('/teams/11/show');
  await expect(page.locator('.team-about__description > :last-child')).toHaveCSS('margin-bottom', '0px');
});

test('the fold with the rank images has the blue of a link', async ({ page }) => {
  for (const path of ['/teams', '/teams/inactive']) {
    await page.goto(path);
    await expect(page.locator('.legend__summary'), path).toHaveCSS('color', 'rgb(45, 62, 201)');
  }
});

test('a form\'s headings, picture and long text as the reference', async ({ page }) => {
  await loginAs(page, 'admin1');
  for (const width of [375, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/teams/11/edit');
    await expect(page.locator('.form-section__legend').first()).toHaveCSS('font-weight', '800');
    expect((await page.locator('textarea[name$="[rawDescription]"]').boundingBox())!.height, `at ${width}`).toBeGreaterThan(300);
    // What is typed and what is chosen start at the same edge.
    for (const field of ['.form-input', '.form-select', '.form-textarea']) {
      expect(await css(page.locator(`main ${field}`), 'padding-left'), field).toBeCloseTo(12.8, 1);
    }
  }
  await page.goto('/users/4/edit');
  const picture = (await page.locator('.picture-field .avatar').boundingBox())!;
  expect([picture.width, picture.height]).toEqual([64, 64]);
});

test('the heading of the last matches under "Your team" starts with the table', async ({ page }) => {
  await loginAs(page, 'captain1');
  await page.goto('/');
  await page.locator('.home-your-team').scrollIntoViewIfNeeded();
  const caption = page.locator('.your-team .ledger__caption');
  await expect(caption).toBeVisible();
  expect(await css(caption, 'padding-left')).toBe(0);
  await expect(caption).toHaveCSS('border-bottom-width', '0px');
  // As large as its rows, in a narrow column too.
  await page.setViewportSize({ width: 1024, height: 800 });
  expect(await css(caption, 'font-size')).toBe(await css(page.locator('.your-team .ledger__match').first(), 'font-size'));
});

// design/daylight pages match and match-3.
test('the match page: one distance between its parts, quiet length, dots one can tell apart', async ({ page }) => {
  for (const width of [320, 375, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    // A fixture match of two league teams: a side without one has its dot in
    // the larger text of the name, and the newest match may have such a side.
    await openFirst(page, '/matches', '.match-table tbody:has-text("Win Team A") a[href*="/matches/"]');
    const box = async (selector: string) => (await page.locator(selector).first().boundingBox())!;
    const [result, players, note] = [await box('.match-result'), await box('main section.card:nth-of-type(2)'), await box('.match-note')];
    expect(Math.round(players.y - result.y - result.height), `between the cards at ${width}`).toBe(24);
    expect(Math.round(note.y - players.y - players.height), `above the entry line at ${width}`).toBe(24);
    expect(Math.round(note.x), 'the entry line starts with the cards').toBe(Math.round(result.x));
    await expect(page.locator('.match-head__meta > span').last()).toHaveCSS('color', 'rgb(78, 84, 112)');
    await expect(page.locator('.match-head__meta time')).toHaveCSS('color', 'rgb(23, 26, 43)');
    expect((await box('.standing .team-dot')).width, 'the dot').toBeCloseTo(14.25, 1);
  }
});

// 50 characters are allowed, without a space or hyphen too; the server writes
// such a name as plain text (the filter team_name).
test('a long team name breaks on the pages that ask first', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 800 });
  await loginAs(page, 'captain1');
  await page.goto('/users/5/invite');
  const card = (await page.locator('.confirm .card__body').boundingBox())!;
  const right = await page.evaluate(() => {
    const name = 'W'.repeat(50);
    const parts = [document.querySelector('main h1')!, document.querySelector('.confirm__list li')!];
    return parts.map((part) => {
      part.textContent = `You join ${name}; now?`;
      const range = document.createRange();
      range.selectNodeContents(part);
      return range.getBoundingClientRect().right;
    });
  });
  for (const edge of right) {
    expect(edge).toBeLessThanOrEqual(card.x + card.width);
  }
});

// The dev data has no open invitation for long, so the notice is written into
// the page; the date's controller runs on it as on the real one.
for (const [zone, date, lines] of [
  ['Europe/Berlin', '2026-12-25T23:11:00+00:00', 1],
  ['UTC', '2026-12-25T23:11:00+00:00', 1],
  ['Asia/Kolkata', '2199-12-27T23:11:00+00:00', 2],
] as const) {
  test.describe(`until when, in ${zone}, ${date.slice(0, 4)}`, () => {
    test.use({ timezoneId: zone });
    test(`stands on ${lines} line(s) inside the notice at 320 px`, async ({ page }) => {
      await page.setViewportSize({ width: 320, height: 800 });
      // A date of another year names its year and is longer.
      await page.clock.setFixedTime(new Date('2026-12-12T12:00:00Z'));
      await page.goto('/teams');
      await page.evaluate((iso) => {
        const time = `<time class="when" datetime="${iso}" data-controller="when" data-when-style-value="datetime">x</time>`;
        document.querySelector('main')!.insertAdjacentHTML('afterbegin', `<section class="alert alert--info invitation"><svg class="alert__icon" width="24" height="24"></svg><div class="alert__body"><p>vhackett invited you to this team. It expires on ${time}.</p></div></section>`);
      }, date);
      const time = page.locator('.invitation time');
      await expect(time).toHaveAttribute('data-when-zone', /./); // a browser may use a zone's older name
      const size = await time.evaluate((element) => {
        const shown = element.querySelector('.when__trigger') ?? element;
        const tops = new Set([...shown.getClientRects()].map((r) => Math.round(r.top)));
        const height = shown.getBoundingClientRect().height / parseFloat(getComputedStyle(element).lineHeight);
        return { lines: Math.max(tops.size, Math.round(height)), past: shown.getBoundingClientRect().right - element.closest('.alert__body')!.getBoundingClientRect().right };
      });
      expect(size.past).toBeLessThanOrEqual(0);
      expect(size.lines).toBe(lines);
    });
  });
}

// design/daylight README "Players: 'Online now', each player once": six of
// seven did not see that the cards lead anywhere.
test('"Online now" shows its names as links, and the whole card leads to the player', async ({ page }) => {
  await loginAs(page, 'player1');
  for (const [width, padding] of [[375, 20], [1280, 28]]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/users');
    const card = page.locator('.online-players .online-player').first();
    await expect(card).toBeVisible();
    const name = card.locator('a.online-player__name');
    await expect(name).toHaveCSS('color', 'rgb(45, 62, 201)');
    await expect(name).toHaveCSS('text-decoration-line', 'underline');
    expect(await css(page.locator('.online-players'), 'padding-left'), `at ${width}`).toBe(padding);
    const leads = await card.evaluate((element) => {
      const r = element.getBoundingClientRect();
      const link = element.querySelector('a')!;
      return [[r.left + 4, r.top + r.height / 2], [r.right - 4, r.top + r.height / 2], [r.left + r.width / 2, r.bottom - 3]].every(([x, y]) => document.elementFromPoint(x, y) === link);
    });
    expect(leads, 'the whole card').toBe(true);
  }
});

test('the sentence above the recent matches starts with the table\'s lines', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 900 });
  await page.goto('/users/9/show');
  const note = page.locator('.team-matches__caption').first();
  await note.waitFor();
  expect(await css(note, 'padding-left')).toBe(0);
  const ink = (selector: string) => page.locator(selector).first().evaluate((element) => getComputedStyle(element).color);
  expect(await ink('.team-matches__caption span')).toBe('rgb(78, 84, 112)');
  expect(await ink('.team-matches__caption strong'), 'what it is sorted by').toBe('rgb(23, 26, 43)');
});

// design/daylight .confirm: the buttons belong to what stands above them.
test('a page that asks first has its buttons 20 px under the last sentence', async ({ page }) => {
  await loginAs(page, 'admin1');
  // The last is a captain's page: it says why not, with Cancel alone.
  for (const path of ['/teams/11/deactivate', '/matches/500/delete', '/users/5/delete', '/users/9/delete']) {
    await page.goto(path);
    const form = page.locator('.confirm .form-actions');
    const gap = await form.evaluate((actions) => {
      const button = actions.querySelector('button, .btn')!.getBoundingClientRect();
      const above = actions.closest('.card__body')!.querySelectorAll(':scope > p, :scope > ul');
      return Math.round(button.top - above[above.length - 1].getBoundingClientRect().bottom);
    });
    expect(gap, path).toBe(20);
  }
});

// design/daylight .btn: one height for every button, also with a long label or
// a symbol, and Cancel 24 px after its button (the user, 2026-12-19).
test('every button has the size of the reference', async ({ page }) => {
  await loginAs(page, 'admin1');
  for (const width of [375, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    for (const path of ['/users/9/show', '/teams/11/edit', '/teams/11/deactivate', '/matches/500/delete', '/teams']) {
      await page.goto(path);
      const buttons = await page.locator('main .btn:not(.btn--small, .btn--quiet):visible').evaluateAll((all) => all.map((button) => {
        const style = getComputedStyle(button);
        return { name: button.textContent!.trim(), height: button.getBoundingClientRect().height, start: parseFloat(style.paddingLeft) };
      }));
      expect(buttons.length, path).toBeGreaterThan(0);
      for (const button of buttons) {
        expect(button.height, `${button.name} at ${width}`).toBe(44);
        expect(button.start, `${button.name} at ${width}`).toBeCloseTo(17.6, 1);
      }
    }
    await page.goto('/teams/11/edit');
    const small = await page.locator('.btn--small').evaluateAll((all) => all.map((button) => getComputedStyle(button).paddingLeft));
    expect([...new Set(small)], 'small buttons').toEqual(['12.8px']);
    await page.goto('/matches/500/delete');
    const cancel = (await page.getByRole('link', { name: 'Cancel' }).boundingBox())!;
    const button = (await page.locator('.form-actions button').boundingBox())!;
    expect(Math.round(cancel.x - button.x - button.width), 'Cancel').toBe(24);
    expect(Math.round(cancel.height)).toBe(44);
  }
});

// design/daylight last_match_cell: a missing match is the muted grey, like
// every empty value; and the numbers of a record stand without a line.
test('a team that never played says so in the muted grey', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/teams/inactive');
  const cell = page.locator('td').filter({ hasText: 'none · founded' }).first();
  const inks = await cell.evaluate((td) => [...td.querySelectorAll('*')].map((element) => getComputedStyle(element).color));
  expect(inks.length).toBeGreaterThan(1);
  expect([...new Set(inks)]).toEqual(['rgb(78, 84, 112)']);
});

test('the total of a record stands beside the others without a line', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  for (const path of ['/teams/11/show', '/users/9/show']) {
    await page.goto(path);
    const total = page.locator('.stats__item--total').first();
    await total.waitFor();
    expect(await css(total, 'border-left-width'), path).toBe(0);
    expect(await css(total, 'padding-left'), path).toBe(0);
  }
});

// design/daylight :focus-visible: one frame for whatever has the focus, dark
// enough on every ground (the user, 2026-12-19).
test('whatever has the focus shows the same frame', async ({ page }) => {
  await loginAs(page, 'admin1');
  const frame = (locator: Locator) => locator.evaluate((element) => {
    const style = getComputedStyle(element);
    return [style.outlineStyle, style.outlineWidth, style.outlineColor, style.outlineOffset, style.boxShadow].join(' ');
  });
  const expected = 'solid 3px rgb(31, 44, 153) 2px none';
  for (const [path, targets] of Object.entries({
    '/teams/11/edit': ['main input[type=text]', 'main select', 'main textarea', '.form-actions button', '.breadcrumb a', '.form-actions a'],
    '/messages/create': ['.ts-control input', 'main input.form-input:visible', 'main textarea'],
    '/teams': ['main th a', 'main summary', 'footer select'],
  })) {
    await page.goto(path, { waitUntil: 'networkidle' });
    for (const target of targets) {
      const element = page.locator(target).first();
      await page.keyboard.press('Tab');
      await element.focus();
      const framed = target.startsWith('.ts-control') ? page.locator('.ts-control').first() : element;
      await expect.poll(() => frame(framed), { message: `${path} ${target}` }).toBe(expected);
    }
  }
});

test('a field keeps its own line while it has the focus, red with an error', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.goto('/teams/11/edit');
  const name = page.locator('main input[type=text]').first();
  const line = () => name.evaluate((element) => getComputedStyle(element).borderTopColor);
  const before = await line();
  await name.focus();
  await page.waitForTimeout(300);
  expect(await line()).toBe(before);
  await name.evaluate((element) => element.setAttribute('aria-invalid', 'true'));
  await expect.poll(line).toBe('rgb(196, 43, 43)');
  await expect(name).toHaveCSS('outline-color', 'rgb(31, 44, 153)');
  await expect(name).toHaveCSS('box-shadow', 'none');
});

// Browsers draw square corners around a round button, and the whole card is
// what a click hits (the user, 2026-12-19).
test('a choice on a card has the focus frame around the whole card', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.setViewportSize({ width: 320, height: 800 });
  for (const card of ['.choice-card', '.color-choice']) {
    await page.goto('/matches/create', { waitUntil: 'networkidle' });
    const first = page.locator(card).first();
    await page.keyboard.press('Tab');
    await first.locator('input').focus();
    await expect(first, card).toHaveCSS('outline-color', 'rgb(31, 44, 153)');
    await expect(first, card).toHaveCSS('outline-style', 'solid');
    await expect(first, card).toHaveCSS('outline-width', '3px');
    await expect(first, card).toHaveCSS('outline-offset', '2px');
    await expect(first.locator('input'), card).toHaveCSS('outline-style', 'none');
    await expect(first.locator('input'), card).toHaveCSS('box-shadow', 'none');
    // A click chooses; it needs no frame.
    await page.locator(card).nth(1).click();
    await expect(page.locator(card).nth(1), card).toHaveCSS('outline-style', 'none');
  }
});

// Without a card a click hits the button and its text (the user, 2026-12-23).
// No test account may ban, so the lengths of the ban page stand in here;
// UserBanPageTest keeps their markup.
test('a choice without a card has the focus frame around its button and text', async ({ page }) => {
  await loginAs(page, 'admin1');
  for (const width of [375, 1280]) {
    await page.setViewportSize({ width, height: 800 });
    await page.goto('/teams/11/edit', { waitUntil: 'networkidle' });
    await page.locator('main form').first().evaluate((form) => form.insertAdjacentHTML('afterbegin', `<div class="ban-lengths">${
      ['1 week', '2 weeks', 'Until a date'].map((text, i) => `<div class="form-check"><input type="radio" id="length_${i}" name="length" class="form-radio"><label class="form-label" for="length_${i}">${text}</label></div>`).join('')
    }</div>`));
    const choice = page.locator('.ban-lengths .form-check').nth(1);
    await page.keyboard.press('Tab');
    await choice.locator('input').focus();
    await expect(choice).toHaveCSS('outline-color', 'rgb(31, 44, 153)');
    await expect(choice).toHaveCSS('outline-style', 'solid');
    await expect(choice).toHaveCSS('outline-width', '3px');
    await expect(choice).toHaveCSS('outline-offset', '2px');
    await expect(choice).toHaveCSS('border-top-left-radius', '8px');
    await expect(choice.locator('input')).toHaveCSS('outline-style', 'none');
    // It ends with the text, not with the page.
    const [frame, text] = await Promise.all([choice.boundingBox(), choice.locator('label').boundingBox()]);
    expect(Math.round(frame!.x + frame!.width)).toBe(Math.round(text!.x + text!.width));
    expect(frame!.width).toBeLessThan(140);
    // A click chooses; it needs no frame.
    const last = page.locator('.ban-lengths .form-check').nth(2);
    await last.locator('label').click();
    await expect(last.locator('input')).toBeChecked();
    await expect(last).toHaveCSS('outline-style', 'none');
  }
});

// No test account may ban and no ban runs here, so the markup stands in;
// UserBanPageTest and BanListPageTest keep it.
test('the list of bans has the padding of the news and tags like the others', async ({ page }) => {
  for (const width of [320, 1280]) {
    await page.setViewportSize({ width, height: 800 });
    await page.goto('/bans', { waitUntil: 'networkidle' });
    await page.locator('main').evaluate((main) => main.insertAdjacentHTML('beforeend', `<div class="news-feed news-feed--page">${
      [['Running', ' ban-tag--running'], ['Ended', '']].map(([word, more]) => `<article class="news-entry ban-entry"><h2 class="news-entry__title"><a class="ban-entry__player" href="#">grimjaw</a> <span class="ban-tag${more}">${word}</span></h2><p class="news-entry__meta">2 Mar</p><p class="news-entry__text pre-wrap">Left two matches early.</p></article>`).join('')
    }</div>`));
    const entry = page.locator('.ban-entry').first();
    const below = await entry.evaluate((el) => el.getBoundingClientRect().bottom - el.lastElementChild!.getBoundingClientRect().bottom - parseFloat(getComputedStyle(el).paddingBottom));
    expect(Math.round(below), `nothing more below the text at ${width} px`).toBeLessThanOrEqual(1);
    for (const tag of await page.locator('.ban-tag').all()) {
      await expect(tag).toHaveCSS('font-size', '14px');
      await expect(tag).toHaveCSS('border-top-left-radius', '8px');
    }
    await expect(page.locator('.ban-tag').first()).toHaveCSS('background-color', 'rgb(255, 241, 214)');
    await expect(page.locator('.ban-tag').last(), 'framed as "Deactivated"').toHaveCSS('border-top-width', '1px');
  }
});

test('a chosen button is blue as the links, and "Last day" keeps its distance to a problem above', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.goto('/teams/11/edit', { waitUntil: 'networkidle' });
  await page.locator('main form').first().evaluate((form) => form.insertAdjacentHTML('afterbegin', ['', '<ul><li class="form-error"><span>Choose how long.</span></li></ul>'].map((problem) => `<fieldset class="form-group ban-group">
    <div class="ban-lengths"><div class="form-check"><input type="radio" class="form-radio" id="l"><label class="form-label" for="l">1 week</label></div></div>${problem}
    <div class="form-group"><label class="form-label">Last day</label><input type="date" class="form-input"></div></fieldset>`).join('')));
  await expect(page.locator('.ban-group .form-radio').first()).toHaveCSS('accent-color', 'rgb(45, 62, 201)');
  const [plain, refused] = await page.locator('.ban-group').all();
  expect(await gap(plain.locator('.ban-lengths'), plain.locator('.form-group'))).toBe(20);
  expect(await gap(refused.locator('.form-error'), refused.locator('.form-group'))).toBe(20);
});

const gap = (above: Locator, below: Locator): Promise<number> => Promise.all([above.boundingBox(), below.boundingBox()])
  .then(([a, b]) => Math.round(b!.y - a!.y - a!.height));

test('the page a sub page is on stands bold at the end of its breadcrumb', async ({ page }) => {
  await page.goto('/teams/11/show');
  await expect(page.locator('.breadcrumb [aria-current]')).toHaveCSS('font-weight', '700');
});

test('a record starts at its card\'s padding, the note 12 px under it', async ({ page }) => {
  await page.goto('/teams/11/show');
  const record = page.locator('.record').first();
  await record.waitFor();
  const card = page.locator('.card, .team-stats').filter({ has: page.locator('.record') }).last();
  const [outer, inner] = [(await card.boundingBox())!, (await record.boundingBox())!];
  expect(Math.round(inner.y - outer.y)).toBe(Math.round(await css(card, 'padding-top') + 1));
  expect(await gap(record, page.locator('.stats__note').first())).toBe(12);
});

test('what follows the sentence under a title stands 32 px below it', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/email-notifications');
  expect(await gap(page.locator('.page-lede'), page.locator('main form').first())).toBe(32);
});

test('the sentence under "No matches …" stands 12 px below it, as on the player list', async ({ page }) => {
  for (const path of ['/matches?team=zzzz', '/users?q=zzzz']) {
    await page.goto(path);
    expect(await gap(page.locator('main h2').first(), page.locator('.match-search__found, .player-search__found').first()), path).toBe(12);
  }
});

test('the labels of a search are those of every field', async ({ page }) => {
  for (const path of ['/matches?team=zzzz', '/users?q=zzzz']) {
    await page.goto(path);
    const label = page.locator('main form .form-label').first();
    await expect(label, path).toHaveCSS('font-size', '15px');
    await expect(label, path).toHaveCSS('font-weight', '500');
  }
});

test('who a message is from and to stands on the page\'s tint', async ({ page }) => {
  await openReadMessage(page);
  const facts = page.locator('.message-view__meta');
  await expect(facts).toHaveCSS('background-color', 'rgb(244, 246, 252)');
  await expect(facts).toHaveCSS('border-radius', '12px');
});

// design/daylight README "Actions: the red one's distance when the row wraps".
test('the buttons under a message stand 12 px apart, Delete 24 px', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await openReadMessage(page);
  const footer = page.locator('.message-view__footer');
  await footer.evaluate((row) => {
    row.innerHTML = '<a class="btn btn--primary">Reply</a><a class="btn btn--secondary">Reply to all</a><a class="btn btn--danger">Delete</a>';
  });
  const [reply, all, remove] = await footer.locator('.btn').evaluateAll((buttons) => buttons.map((button) => button.getBoundingClientRect()).map((r) => ({ left: r.left, right: r.right })));
  expect(Math.round(all.left - reply.right)).toBe(12);
  expect(Math.round(remove.left - all.right)).toBe(24);
  await page.setViewportSize({ width: 320, height: 900 });
  const [first, , last] = await footer.locator('.btn').evaluateAll((buttons) => buttons.map((button) => button.getBoundingClientRect().left));
  expect(last, 'Delete on a line of its own').toBe(first);
});

test('the sentence above the admin\'s fields is muted, 24 px above them', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.goto('/users/5/edit');
  const lede = page.locator('.form-section > .section-lede').first();
  await expect(lede).toHaveCSS('color', 'rgb(78, 84, 112)');
  expect(await gap(lede, page.locator('.section-lede + .form-group').first())).toBe(24);
});

// design/daylight message-reply.
test('a reply shows whom it answers with their picture, the arrow beside a long subject', async ({ page }) => {
  await loginAs(page, 'player2');
  await page.goto('/messages');
  const links = await page.locator('main a[href*="/messages/"][href*="/show"]').evaluateAll((all) => all.map((link) => link.getAttribute('href')!));
  for (const link of links) {
    if ((await page.goto(link.replace('/show', '/reply')))!.ok()) break;
  }
  await page.setViewportSize({ width: 320, height: 800 });
  const quoted = page.locator('.quoted');
  await expect(quoted.locator('.quoted__from .avatar')).toBeVisible();
  expect(await gap(quoted, page.locator('main form').first())).toBe(32);
  const beside = await quoted.locator('.quoted__summary').evaluate((summary) => {
    summary.querySelector('.quoted__subject')!.textContent = 'A subject so long that it takes more than one line on a phone';
    const [box, arrow, subject] = ['', '.quoted__toggle', '.quoted__subject'].map((part) => (part ? summary.querySelector(part)! : summary).getBoundingClientRect());
    return [Math.abs(Math.round((arrow.top + arrow.bottom) / 2 - (box.top + box.bottom) / 2)), subject.right <= arrow.left, Math.round(box.right - arrow.right)];
  });
  expect(beside).toEqual([0, true, 20]);
});

// design/daylight players-search, matches-search: the form 4 px under its fold's line.
for (const [url, form] of [['/users?show=without', '.player-search'], ['/matches?team=captain', '.match-search']]) {
  test(`${form} stands 4 px under the line that opens it`, async ({ page }) => {
    await loginAs(page, 'player1');
    await page.goto(url);
    expect(await gap(page.locator('.search-fold__toggle').first(), page.locator(form).first())).toBe(4);
  });
}

// design/daylight team-deactivated, team-member-removed, home-team-deactivated.
const NOTICES = ['info', 'success', 'warning', 'error'].map((kind) => `<div class="alert alert--${kind}"><svg class="alert__icon"></svg><div class="alert__body"><p>Text</p></div></div>`).join('');
test('a notice has the edge of its kind', async ({ page }) => {
  await page.goto('/teams');
  const looks = await page.locator('main').evaluate((main, html) => {
    main.insertAdjacentHTML('afterbegin', html);
    return [...main.querySelectorAll('.alert')].map((notice) => {
      const { borderTopColor, borderTopLeftRadius } = getComputedStyle(notice);
      return [borderTopColor, borderTopLeftRadius, Math.round(notice.querySelector('svg')!.getBoundingClientRect().width / parseFloat(getComputedStyle(notice).fontSize) * 100) / 100];
    });
  }, NOTICES);
  expect(looks).toEqual([['rgb(197, 205, 251)', '12px', 1.25], ['rgb(191, 230, 205)', '12px', 1.25], ['rgb(245, 214, 154)', '12px', 1.25], ['rgb(243, 185, 185)', '12px', 1.25]]);
});

test('the frame of "Deactivated" has the corners of the other tags', async ({ page }) => {
  await page.goto('/teams');
  await page.locator('main').evaluate((main) => main.insertAdjacentHTML('afterbegin', '<span class="badge badge--quiet">Deactivated</span>'));
  await expect(page.locator('.badge--quiet')).toHaveCSS('border-radius', '8px');
  await expect(page.locator('.badge--quiet')).toHaveCSS('font-weight', '700');
});

test('"Your team" has the padding of the news beside it', async ({ page }) => {
  await loginAs(page, 'player1');
  for (const width of [320, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/');
    await expect(page.locator('.your-team')).toHaveCSS('padding', '17.6px 20px');
  }
});

test('a player online has the team beside the name, a server without players is muted', async ({ page }) => {
  await page.goto('/teams');
  const [apart, colour, noteLine] = await page.locator('main').evaluate((main) => {
    main.insertAdjacentHTML('afterbegin', `<div class="online-players"><ul class="online-players__list"><li class="online-player"><span class="online-player__text">
      <a class="online-player__name" href="#u">ab</a> <span class="online-player__meta"><span class="online-player__team">no team</span></span> <span class="online-player__where">also on this website</span></span></li></ul>
      <p class="online-group online-group--empty"><span>nobody playing</span></p><p class="online-players__note">Updated just now</p></div>`);
    const box = (part: string) => main.querySelector(part)!.getBoundingClientRect();
    return [
      [box('.online-player__team').left > box('.online-player__name').right, box('.online-player__team').top < box('.online-player__name').bottom - 5, box('.online-player__where').top >= box('.online-player__name').bottom - 2],
      getComputedStyle(main.querySelector('.online-group--empty span')!).color,
      getComputedStyle(main.querySelector('.online-players__note')!).borderTopWidth,
    ];
  });
  expect(apart).toEqual([true, true, true]);
  expect(colour).toBe('rgb(78, 84, 112)');
  expect(noteLine).toBe('0px');
});

test('a sentence in place of a list ends at 60 characters', async ({ page }) => {
  await page.goto('/teams');
  await page.locator('main').evaluate((main) => main.insertAdjacentHTML('afterbegin', `<p class="team-empty">${'word '.repeat(60)}</p>`));
  expect(await page.locator('.team-empty').evaluate((text) => text.getBoundingClientRect().width / parseFloat(getComputedStyle(text).fontSize))).toBeLessThan(41);
});

test('a card in "Online now" is 44 px high to hit, on one line too', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/users');
  const card = page.locator('.online-player').first();
  await expect(card).toBeVisible();
  expect((await card.boundingBox())!.height).toBeGreaterThanOrEqual(44);
});

test('a long name without a space breaks in the breadcrumb at 320 px', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 800 });
  await page.goto('/teams/11/show');
  const wide = await page.locator('.breadcrumb__list').evaluate((list) => {
    list.insertAdjacentHTML('beforeend', `<li class="breadcrumb__item"><a class="breadcrumb__link" href="#x">${'x'.repeat(50)}</a></li>`);
    return document.documentElement.scrollWidth;
  });
  expect(wide).toBe(320);
});

// design/daylight team-edit-error: "A field with an error keeps its 3 px red border."
test('a field with an error has a thick red line, its message a symbol', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/messages/create');
  await page.locator('main input[name*="subject"]').fill('Test');
  await page.locator('main textarea').fill('Test');
  // The website, not the browser, refuses it: without a recipient nothing is sent.
  await page.locator('form[name="message_edit"]').evaluate((form: HTMLFormElement) => {
    form.noValidate = true;
  });
  await page.getByRole('button', { name: 'Send' }).click();
  const error = page.locator('.form-error');
  await expect(error).toBeVisible();
  await expect(error).toHaveCSS('font-weight', '600');
  await expect(error.locator('svg')).toBeVisible();
  for (const property of ['border-top-width', 'border-bottom-width']) {
    await expect(page.locator('.ts-control').first()).toHaveCSS(property, '3px');
  }
  await expect(page.locator('.ts-control').first()).toHaveCSS('background-color', 'rgb(255, 248, 248)');
  const field = page.locator('main input[name*="subject"]');
  await field.evaluate((input) => input.setAttribute('aria-invalid', 'true'));
  await expect(field).toHaveCSS('border-top-width', '3px');
  await expect(field).toHaveCSS('background-color', 'rgb(255, 248, 248)');
});

// design/daylight README "Players: nobody online": "Only you".
for (const [others, sentence] of [[0, 1], [1, 0]]) {
  test(`with ${others} others online, "Nobody else is online" shows ${sentence} time(s)`, async ({ page }) => {
    await loginAs(page, 'player1');
    await page.goto('/teams');
    const me = await page.locator('[data-viewer-id]').first().getAttribute('data-viewer-id');
    const card = (id: string): string => `<li class="online-player" data-user-id="${id}" data-team-id=""><span class="online-player__text"><a class="online-player__name" href="/users/${id}/show">p${id}</a> <span class="online-player__meta"><span class="online-player__team">no team</span></span></span></li>`;
    await page.route('**/users/online', (route) => route.fulfill({
      contentType: 'text/html',
      body: `<turbo-frame id="online-now"><ul class="online-players__list">${card(me!)}${others ? card('999') : ''}</ul></turbo-frame>`,
    }));
    await page.goto('/users');
    await expect(page.locator('.online-player.is-you')).toBeVisible();
    const note = page.locator('.online-players__empty');
    await expect(note).toHaveCount(sentence);
    if (sentence) {
      await expect(note).toHaveText('Nobody else is online right now. The player list below shows when each player was last seen.');
      await note.getByRole('link').click();
      await expect(page).toHaveURL(/\/users#all-players-title$/);
      await expect(page.locator('#all-players-title')).toBeInViewport();
      await expect(page.locator('.online-players__dot')).toHaveCSS('background-color', 'rgb(31, 157, 85)');
    }
  });
}

test('the grey dot of "Online now" has a ring too', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.route('**/users/online', (route) => route.fulfill({ status: 500, body: 'error' }));
  await page.goto('/users');
  await expect(page.locator('.online-players').getByRole('button', { name: /Try again/ })).toBeVisible();
  await expect(page.locator('.online-players__dot')).toHaveCSS('box-shadow', 'rgb(221, 225, 238) 0px 0px 0px 3px');
});

// design/daylight player-invite-refused: the four kinds stand alike.
test('every kind of notice has 32 px below it and its symbol at the same height', async ({ page }) => {
  await page.goto('/teams');
  const looks = await page.locator('main').evaluate((main, html) => {
    main.insertAdjacentHTML('afterbegin', html);
    return [...main.querySelectorAll('.alert')].map((notice) => [
      getComputedStyle(notice).marginBottom,
      Math.round(notice.querySelector('svg')!.getBoundingClientRect().top - notice.getBoundingClientRect().top),
    ]);
  }, NOTICES);
  expect(looks).toEqual(Array(4).fill(['32px', 17]));
});

test('the initial of a player is 16 px in a 36 px disc everywhere', async ({ page }) => {
  await loginAs(page, 'player1');
  for (const [path, disc] of [['/users', '.players-table .avatar'], ['/users', '.online-player__avatar'], ['/users/5/show', '.card__title .avatar'], ['/users', '.account__user .avatar']]) {
    await page.goto(path);
    await expect(page.locator(disc).first()).toHaveCSS('font-size', '16px');
    await expect(page.locator(disc).first()).toHaveCSS('width', '36px');
  }
});

test('"(optional)" is muted in the match search too', async ({ page }) => {
  await page.goto('/matches?team=captain');
  await expect(page.locator('.match-search .form-label__optional').first()).toHaveCSS('color', 'rgb(78, 84, 112)');
});

// design/daylight match-edit-limit and matches-match-deleted.
test('"Remove team" stands 16 px under its team\'s last field', async ({ page }) => {
  await loginAs(page, 'referee1');
  await page.goto('/matches/create');
  await page.getByRole('button', { name: 'Add a team' }).click();
  const team = page.locator('.match-side').first();
  expect(await gap(team.locator('.form-group').last(), team.getByRole('button', { name: /^Remove team/ }))).toBe(16);
});

test('the notice after deleting a match stands 32 px under the sentence', async ({ page }) => {
  await page.goto('/matches');
  await page.locator('.match-list-intro').evaluate((intro) => intro.insertAdjacentHTML('afterend',
    '<turbo-frame id="match-deleted" target="_top" role="status"><div class="alert alert--success"><p>Match #20 was deleted</p></div></turbo-frame>'));
  expect(await gap(page.locator('.match-list-intro'), page.locator('.alert--success'))).toBe(32);
});

// design/daylight home-account-open, email-notifications-off, players-server-silent.
test('the account menu, the kinds of e-mails and an online group look as the reference', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/email-notifications');
  await expect(page.locator('.account-menu')).toHaveCSS('border-radius', '12px');
  await expect(page.locator('.form-option__title').first()).toHaveCSS('font-weight', '600');
  await page.locator('main').evaluate((main) => main.insertAdjacentHTML('afterbegin',
    '<section class="online-group"><h3 class="online-group__title">Owl CTF <span class="online-group__count">3</span></h3></section>'));
  await expect(page.locator('.online-group__title')).toHaveCSS('font-size', '16px');
  await expect(page.locator('.online-group__count')).toHaveCSS('font-size', '14px');
  await page.locator('main').evaluate((main) => main.insertAdjacentHTML('afterbegin', '<div class="online-player">grimjaw</div>'));
  await expect(page.locator('main > .online-player').first()).toHaveCSS('border-radius', '12px');
});

// design/daylight team and player at 768 px: the names keep their words, nothing scrolls.
test('"Recent matches" fits its box on a tablet and breaks no word', async ({ page }) => {
  await loginAs(page, 'player2');
  for (const [path, width] of [['/teams/11/show', 768], ['/users/5/show', 768], ['/users/5/show', 1024]] as const) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto(path, { waitUntil: 'networkidle' });
    const table = page.locator('.team-matches__table').first();
    const at = `${path} at ${width}`;
    expect(await css(table, 'font-size'), at).toBeCloseTo(15.2, 1);
    expect(await table.evaluate((el) => el.parentElement!.scrollWidth - el.parentElement!.clientWidth), at).toBe(0);
    // Every column starts on the same line, also beside a date on two lines.
    expect(await table.locator('tbody tr').evaluateAll((rows) => (rows as HTMLTableRowElement[]).filter((row) => {
      const firsts = [...row.cells].map((cell) => {
        const texts = document.createTreeWalker(cell, NodeFilter.SHOW_TEXT, (text) => (/\S/.test((text as Text).data) ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP));
        const text = texts.nextNode() as Text;
        const range = document.createRange();
        range.setStart(text, text.data.search(/\S/));
        range.setEnd(text, range.startOffset + 1);
        return range.getBoundingClientRect().bottom;
      });
      return Math.max(...firsts) - Math.min(...firsts) > 1.5;
    }).length), at).toBe(0);
    expect(await table.locator('.team-matches__match a').evaluateAll((links) => links.flatMap((link) => {
      const text = link.firstChild as Text;
      return [...text.data.matchAll(/[^\s-]+/g)].filter((word) => {
        const range = document.createRange();
        range.setStart(text, word.index);
        range.setEnd(text, word.index + word[0].length);
        return [...range.getClientRects()].filter((box) => box.width > 0).length > 1;
      }).map((word) => word[0]);
    })), at).toEqual([]);
  }
});

test('on tablets the band is as high as on desktops', async ({ page }) => {
  for (const [width, height] of [[767, 64], [768, 76], [1024, 76]]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/teams');
    expect((await page.locator('.site-header').boundingBox())!.height, `at ${width}`).toBe(height);
  }
});

test('on the home page a match\'s label stands as far from its date as in the match list', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/');
  const label = page.locator('.match-table__date-row .badge').first();
  expect(await label.evaluate((badge) => Math.round(badge.getBoundingClientRect().left - badge.previousElementSibling!.getBoundingClientRect().right))).toBeGreaterThanOrEqual(11);
});

test('24 px under the picture, and an empty list of invitations is as large as other sentences', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.goto('/teams/11/edit');
  expect(await gap(page.locator('.picture-field'), page.locator('.picture-field + *'))).toBe(24);
  await page.goto('/teams/11/show');
  await page.locator('main').evaluate((main) => main.insertAdjacentHTML('afterbegin', '<p class="team-invitations__none">No pending invitations.</p>'));
  expect(await page.locator('.team-invitations__none').first().evaluate((el) => getComputedStyle(el).fontSize === getComputedStyle(document.body).fontSize)).toBe(true);
});

test('"Change" in the footer is a link like any other, in a small line', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/teams');
  const line = page.locator('.site-footer__timezone');
  await expect(line).toHaveCSS('font-size', '15px');
  await expect(line.getByRole('link', { name: 'Change' })).toHaveCSS('color', 'rgb(45, 62, 201)');
});

test('in written text a list keeps its distance to what follows, and its marks stay inside', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 900 });
  await page.goto('/news', { waitUntil: 'networkidle' });
  // A news entry, a team's description, and a page with nothing but its text.
  await page.locator('main').evaluate((main) => {
    const text = '<p>First.</p><ul><li>One</li><li>Two</li></ul><p>Second.</p><ol><li>One</li></ol><pre><code>/say one long line of code that does not fit on a phone, whatever its width</code></pre><p>Last.</p>';
    main.innerHTML = ['news-entry__text ', 'team-about__description ', ''].map((of) => `<div class="card card__body"><div class="${of}user-content" data-text>${text}</div></div>`).join('');
  });
  for (const text of await page.locator('[data-text]').all()) {
    const parts = await text.locator('> *').all();
    const gaps = await Promise.all(parts.slice(1).map((part, i) => gap(parts[i], part)));
    expect(new Set(gaps).size, `one distance everywhere: ${gaps}`).toBe(1);
    expect(gaps[0]).toBeGreaterThanOrEqual(12);
    for (const list of await text.locator('ul, ol').all()) {
      expect(await list.evaluate((el) => parseFloat(getComputedStyle(el).paddingInlineStart) / parseFloat(getComputedStyle(el).fontSize))).toBeCloseTo(1.25, 2);
    }
    expect(await text.evaluate((el) => el.scrollWidth - el.clientWidth), 'a line of code wraps').toBe(0);
    // Old texts go on after a paragraph without one of their own.
    const loose = await text.evaluate((el) => {
      el.innerHTML = '<p>First.</p>Loose<br>text';
      const line = document.createRange();
      line.selectNodeContents(el.childNodes[1]);
      const block = document.createRange();
      block.selectNodeContents(el.firstChild!);
      return line.getBoundingClientRect().top - block.getBoundingClientRect().bottom;
    });
    expect(loose, 'loose text').toBeGreaterThanOrEqual(12);
  }
});

// docs/design/daylight.md "The league's own texts": one rule for whatever people write.
test('a heading in a written text stands 24 px under the part before it and 8 px above its own', async ({ page }) => {
  await page.goto('/news', { waitUntil: 'networkidle' });
  for (const width of [375, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    for (const kind of ['news-entry__text', 'team-about__description', 'preview__body team-about__description', 'league-text', 'home-intro__text']) {
      const gaps = await page.locator('main').evaluate((main, kind) => {
        const parts = ['h2', 'h3', 'h4', 'h5', 'h6'].map((h) => `<p>Before.</p><${h}>Heading</${h}><p>After.</p><${h}>Heading</${h}><ul><li>One</li></ul><${h}>Heading</${h}>Loose<br>`).join('');
        main.innerHTML = `<div class="card card__body"><div class="${kind} user-content">${parts}<p>Last.</p><h3>Above</h3><h4>Below</h4><p>Last.</p></div></div>`;
        return [...main.querySelectorAll(':is(h2, h3, h4, h5, h6)')].map((heading) => {
          const box = heading.getBoundingClientRect();
          const next = heading.nextSibling!;
          // Loose text has no box to measure.
          const below = next instanceof Element ? next.getBoundingClientRect().top - box.bottom : parseFloat(getComputedStyle(heading).marginBottom);
          return [Math.round(box.top - heading.previousElementSibling!.getBoundingClientRect().bottom), Math.round(below)];
        });
      }, kind);
      const last = gaps.splice(-2);
      expect(new Set(gaps.map(String)), `${kind} at ${width} px`).toEqual(new Set(['24,8']));
      expect(last, `two headings in a row, ${kind} at ${width} px`).toEqual([[24, 8], [8, 8]]);
    }
  }
});

// "#" stands below the card's "About the team", so it is an h3.
test('a heading in a description is as large as the text, on the team page and in the preview', async ({ page }) => {
  await loginAs(page, 'admin1');
  for (const width of [375, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/teams/11/edit');
    await page.locator('textarea').first().fill('We play.\n\n# Practice\n\nOn Sundays.\n\n## Times\n\nAt 19:00.\n\n### Zone\n\nUTC.');
    const body = page.locator('.preview__body:not([hidden])');
    await expect(body.locator('h5')).toHaveText('Zone');
    const look = (box: Element): string[][] => [...box.querySelectorAll('h1, h2, h3, h4, h5, h6')].map((heading) => [heading.tagName, String(parseFloat(getComputedStyle(heading).fontSize) / parseFloat(getComputedStyle(box).fontSize))]);
    const expected = [['H3', '1'], ['H4', '1'], ['H5', '1']];
    expect(await body.evaluate(look), `preview at ${width} px`).toEqual(expected);
    const written = await body.innerHTML();
    await page.goto('/teams/11/show');
    // The demo team may have no description.
    expect(await page.locator('[aria-labelledby="team-about-title"] .card__body').evaluate((card, html) => {
      card.insertAdjacentHTML('beforeend', `<div class="user-content team-about__description">${html}</div>`);
      return [...card.lastElementChild!.querySelectorAll('h3, h4, h5')].map((heading) => [heading.tagName, String(parseFloat(getComputedStyle(heading).fontSize) / parseFloat(getComputedStyle(card.lastElementChild!).fontSize))]);
    }, written), `team page at ${width} px`).toEqual(expected);
  }
});

test('the preview of a description stands 8 px below its note, with the same room on every side', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.goto('/teams/11/edit');
  const body = page.locator('.preview__body:not([hidden])');
  await expect(body).toBeVisible();
  expect(await gap(page.locator('.preview__note'), body)).toBe(8);
  await expect(body).toHaveCSS('padding-top', '16px');
});

// docs/design/daylight.md "Corners".
test('the corners go with the size: 12 px for a box, 10 px beside fields, 8 px for the chosen tab', async ({ page }) => {
  await loginAs(page, 'admin1');
  const corners: Record<string, Record<string, number>> = {
    '/teams/11/edit': { '.choice-card': 12, '.preview': 12, '.preview__body': 10, '.team-avatar': 10, '.form-input': 10, 'main .btn': 12 },
    '/matches/create': { '.color-choice': 10, '.form-input': 10 },
    '/teams': { '.folder-tabs': 12, '.folder-tab': 8 },
    '/teams/11/show': { '.team-avatar': 10 },
    '/matches': { '.pagination__link': 12 },
  };
  for (const [path, parts] of Object.entries(corners)) {
    await page.goto(path);
    for (const [part, corner] of Object.entries(parts)) {
      expect(await css(page.locator(part), 'border-top-left-radius'), `${part} on ${path}`).toBe(corner);
    }
  }
});

test('"Skip to content" is there at once, in its full size', async ({ page }) => {
  await page.goto('/teams');
  await page.keyboard.press('Tab');
  const link = page.getByRole('link', { name: 'Skip to content' });
  await expect(link).toBeFocused();
  expect(await link.evaluate((el) => el.getAnimations().length)).toBe(0);
  await expect(link).toHaveCSS('padding-left', '17.6px');
});

test('the title of a choice is as bold as the headings', async ({ page }) => {
  await loginAs(page, 'admin1');
  for (const path of ['/teams/11/edit', '/matches/create']) {
    await page.goto(path);
    await expect(page.locator('.choice-card__title').first()).toHaveCSS('font-weight', '800');
  }
});

test('the lines of a pending invitation stand close, so each reads as one', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 900 });
  await page.goto('/teams');
  const lines = await page.locator('main').evaluate((main) => {
    main.innerHTML = '<ul class="team-invitations"><li class="team-invitations__item"><span class="team-invitations__text"><a class="team-invitations__name" href="#">Lokke</a><span class="team-invitations__team">on Another Team</span><span class="team-invitations__meta">invited by somebody</span></span></li></ul>';
    return ['name', 'team', 'meta'].map((part) => main.querySelector(`.team-invitations__${part}`)!).map((el) => parseFloat(getComputedStyle(el).lineHeight) / parseFloat(getComputedStyle(el).fontSize));
  });
  for (const line of lines) {
    expect(line).toBeCloseTo(1.35, 2);
  }
});

test('the state of the e-mails stands 24 px above the first field, as every sentence', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/email-notifications');
  expect(await gap(page.locator('.form-section__state'), page.locator('.form-section__state + *'))).toBe(24);
});

// docs/design/daylight.md "Room above the footer". The window is low, so no
// page is shorter than it; a link's line is up to 3 px higher than its letters.
for (const width of [375, 1280]) {
  test(`the footer stands 64 px under the page, whatever comes last, at ${width} px`, async ({ page }) => {
    test.slow(); // twenty pages
    await page.setViewportSize({ width, height: 300 });
    await loginAs(page, 'admin1');
    const room = () => page.evaluate(() => {
      const main = document.querySelector('main')!;
      const last = Math.max(...[...main.querySelectorAll('*')].filter((el) => {
        const { position, borderBottomWidth, backgroundColor } = getComputedStyle(el);
        return el.checkVisibility({ visibilityProperty: true }) && !['absolute', 'fixed'].includes(position) && !el.closest('.visually-hidden')
          && !el.parentElement!.closest('.table-wrapper, .table-wrap') && (!el.children.length || borderBottomWidth !== '0px' || backgroundColor !== 'rgba(0, 0, 0, 0)');
      }).map((el) => el.getBoundingClientRect().bottom));
      return Math.round(document.querySelector('.site-footer')!.getBoundingClientRect().top - last);
    });
    for (const path of ['/', '/news', '/teams', '/teams/11/show', '/teams/11/edit', '/teams/11/deactivate', '/users', '/users/5/show', '/users/5/edit',
      '/matches', '/matches/500/show', '/matches/create', '/messages', '/messages/create', '/bans', '/seasons', '/servers', '/email-notifications',
      '/teams/invitations', '/matches?team=zzzz']) {
      await page.goto(path, { waitUntil: 'networkidle' });
      expect.soft(Math.abs(await room() - 64), `${path}: ${await room()} px`).toBeLessThanOrEqual(3);
    }
  });
}

for (const width of [320, 402, 768, 1280]) {
  test(`the footer has 24 px above and below what it says in every theme at ${width} px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 800 });
    await page.goto('/teams');
    // The links are there only when a page of the league has a text, so the test
    // takes them away and writes its own.
    const rooms = await page.locator('.site-footer').evaluate((footer) => {
      const links = document.createElement('nav');
      links.innerHTML = '<ul class="site-footer__pages"><li><a href="/rules">Rules</a></li><li><a href="/faq">FAQ</a></li></ul>';
      footer.querySelector('nav')?.remove();
      const select = footer.querySelector('select')!;
      const top = (el: Element): number => el.getBoundingClientRect().top - footer.getBoundingClientRect().top - footer.clientTop;
      const below = (): number => Math.round(footer.getBoundingClientRect().bottom - select.getBoundingClientRect().bottom);

      return [...select.options].map(({ value }) => {
        document.documentElement.dataset.theme = value;
        const without = [Math.round(Math.min(top(footer.querySelector('.site-footer__timezone')!), top(select))), below()];
        footer.querySelector('.container')!.prepend(links);
        const link = links.querySelector('a')!;
        const letters = document.createRange();
        letters.selectNodeContents(link);
        const above = letters.getBoundingClientRect().top - footer.getBoundingClientRect().top - footer.clientTop;
        const withLinks = { above, below: below(), target: Math.round(link.getBoundingClientRect().height) };
        links.remove();

        return { theme: value, without, withLinks };
      });
    });
    expect(rooms).toHaveLength(12);
    for (const { theme, without, withLinks } of rooms) {
      expect.soft(without, `${theme} without links`).toEqual([24, 24]);
      expect.soft([withLinks.below, withLinks.target], `${theme} with links`).toEqual([24, 44]);
      // From the edge to the letters, not to the taller touch target; fonts differ by a pixel or two.
      expect.soft(Math.abs(withLinks.above - 24), `${theme}: ${withLinks.above} px above the links`).toBeLessThanOrEqual(2);
    }
  });
}

test('letters twice as large do not push the footer\'s links to its edge', async ({ page }) => {
  await page.goto('/teams');
  const above = await page.locator('.site-footer').evaluate((footer) => {
    document.documentElement.style.fontSize = '200%';
    footer.querySelector('nav')?.remove();
    const links = document.createElement('nav');
    links.innerHTML = '<ul class="site-footer__pages"><li><a href="/faq">FAQ</a></li></ul>';
    footer.querySelector('.container')!.prepend(links);
    const letters = document.createRange();
    letters.selectNodeContents(links.querySelector('a')!);

    return letters.getBoundingClientRect().top - footer.getBoundingClientRect().top - parseFloat(getComputedStyle(footer).paddingTop);
  });
  expect(above).toBeGreaterThanOrEqual(0);
});

test('the lines between read messages end 16 px before the edges of the list, an unread one reaches them', async ({ page }) => {
    await loginAs(page, 'player1');
    await page.goto('/messages');
    // Which ones are read depends on what was opened before: the first is unread here, the others read.
    const places = await page.locator('.message-list').evaluate((list) => {
        const edge = list.getBoundingClientRect();
        return [...list.children].map((row, at) => {
            row.classList.toggle('message-list-item--unread', at === 0);
            const box = row.getBoundingClientRect();
            return { left: box.left - edge.left, right: edge.right - box.right, picture: row.querySelector('.avatar')!.getBoundingClientRect().left - edge.left };
        });
    });
    expect(places.length).toBeGreaterThan(1);
    expect(places[0]).toEqual({ left: 1, right: 1, picture: 29 });
    for (const read of places.slice(1)) expect(read).toEqual({ left: 17, right: 17, picture: 29 });
});

for (const width of [375, 800, 1100, 1280]) {
    test(`a guest's Login button ends with the page's content at ${width} px`, async ({ page }) => {
        await page.setViewportSize({ width, height: 700 });
        await page.goto('/matches');
        const button = (await page.locator('.site-header').getByRole('link', { name: 'Login' }).boundingBox())!;
        const content = (await page.locator('main').boundingBox())!;
        expect(Math.round(button.x + button.width)).toBe(Math.round(content.x + content.width));
    });
}

for (const width of [375, 1280]) {
    test(`a message is read at 18 px, and what stands under it in the size of the page, at ${width} px`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 });
        await loginAs(page, 'player1');
        await openFirst(page, '/messages', '.message-list a[href$="/show"]');
        const body = page.locator('.message-view__body');
        await expect(body).toHaveCSS('font-size', '18px');
        // Only a message from the league has the line; no fixture is one.
        const line = await body.evaluate((el) => {
            const note = document.createElement('p');
            note.className = 'message-view__automatic';
            el.after(note);
            return [getComputedStyle(note).fontSize, getComputedStyle(document.body).fontSize];
        });
        expect(line[0]).toBe(line[1]);
    });
}

for (const path of ['/users', '/teams']) {
    test(`"30-minute" stays on one line at every width: ${path}`, async ({ page }) => {
        await page.goto(path);
        const split: number[] = [];
        for (let width = 640; width <= 1280; width += 20) {
            await page.setViewportSize({ width, height: 700 });
            const lines = await page.locator('.wide-only', { hasText: '30-minute' }).evaluate((sentence) => {
                const walker = document.createTreeWalker(sentence, NodeFilter.SHOW_TEXT);
                while (!walker.nextNode()!.textContent!.includes('30-minute'));
                const start = walker.currentNode.textContent!.indexOf('30-minute');
                const range = document.createRange();
                range.setStart(walker.currentNode, start);
                range.setEnd(walker.currentNode, start + '30-minute'.length);
                return range.getClientRects().length;
            });
            if (lines > 1) split.push(width);
        }
        expect(split).toEqual([]);
    });
}

test('the days a rating line runs over stay on one line', async ({ page }) => {
    await page.goto('/teams');
    await openFirst(page, '/teams', 'main tbody a[href*="/teams/"]');
    const note = page.locator('.team-rating .rline__note');
    const split: number[] = [];
    for (let width = 320; width <= 480; width += 10) {
        await page.setViewportSize({ width, height: 800 });
        // Both dates at one height: the range did not wrap.
        const tops = await note.locator('time').evaluateAll((times) => times.map((time) => Math.round(time.getBoundingClientRect().top)));
        expect(tops.length).toBe(2);
        if (tops[0] !== tops[1]) split.push(width);
    }
    expect(split).toEqual([]);
});

test('the bin on Delete is as large as its text needs', async ({ page }) => {
    await loginAs(page, 'admin1');
    await openFirst(page, '/matches', 'main tbody a[href*="/matches/"]');
    const button = page.locator('main .btn', { hasText: 'Delete' });
    for (const width of [375, 1280]) {
        await page.setViewportSize({ width, height: 800 });
        const [icon, text] = await button.evaluate((el) => [el.querySelector('svg')!.getBoundingClientRect().width, parseFloat(getComputedStyle(el).fontSize)]);
        expect(icon, `${width} px`).toBeCloseTo(text * 1.25, 1);
    }
    // It never makes its button higher than the ones beside it.
    for (const theme of ['daylight', 'skyblue']) {
        await page.evaluate((name) => document.documentElement.setAttribute('data-theme', name), theme);
        const height = async (name: string) => (await page.locator('main .btn', { hasText: new RegExp(`^\\s*${name}\\s*$`) }).boundingBox())!.height;
        await expect.poll(async () => await height('Delete') - await height('Edit'), theme).toBe(0);
    }
});

// A dotted line says "there is more here" (components/_time.scss); a heading
// has nothing to open.
test('short headings such as # and W stand without a line', async ({ page }) => {
    for (const path of ['/teams', previousSeason(), '/teams/11/show']) {
        await page.goto(path);
        const lines = await page.locator('main th abbr[title]').evaluateAll((all) => all.map((abbr) => getComputedStyle(abbr).textDecorationLine));
        expect(lines.length, path).toBeGreaterThan(0);
        expect([...new Set(lines)], path).toEqual(['none']);
    }
});

test('the news entry to delete has the padding of the box under it', async ({ page }) => {
    await loginAs(page, 'admin1');
    await openFirst(page, '/news', '.news-entry__title a');
    await page.goto(page.url().replace(/\/?$/, '/delete'));
    for (const width of [375, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        expect(await css(page.locator('.confirm .news-entry'), 'padding-left'), `${width} px`).toBe(await css(page.locator('.confirm .card__body'), 'padding-left'));
        expect(await css(page.locator('.confirm .news-entry'), 'padding-top'), `${width} px`).toBe(await css(page.locator('.confirm .card__body'), 'padding-top'));
    }
});

// Beside Edit and Delete a headline of 8 words stood on 5 lines at 600 to 800 px.
test('the headline of a match is not squeezed beside its buttons', async ({ page }) => {
  await loginAs(page, 'admin1');
  await openFirst(page, '/matches', 'main table a[href^="/matches/"][href$="/show"]');
  await expect(page.locator('.match-head .page-actions .btn')).toHaveCount(2);
  const lines = (): Promise<number> => page.locator('.match-head__headline').evaluate((headline) => {
    headline.innerHTML = 'Pagac, Kuhlman and Swift beat Steuber-Schuster <span class="nobr">4–2</span>';
    return Math.round(headline.getBoundingClientRect().height / parseFloat(getComputedStyle(headline).lineHeight));
  });
  for (const width of [600, 680, 740, 768, 800, 1024]) {
    await page.setViewportSize({ width, height: 800 });
    expect.soft(await lines(), `${width} px`).toBe(2);
  }

  // Beside it again where there is room.
  const [headline, actions] = await Promise.all(['.match-head__headline', '.match-head .page-actions'].map((of) => page.locator(of).boundingBox()));
  expect(actions!.x).toBeGreaterThan(headline!.x + 200);
});

// The browser scrolls to what the keyboard reaches, but does not know that the
// tab bar covers the end of the window.
for (const [width, height] of [[390, 700], [820, 700], [640, 450]]) {
  test(`the keyboard reaches nothing behind the tab bar at ${width} x ${height} px`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await page.goto('/teams');
    const bar = (await page.locator('.nav').boundingBox())!;
    expect(bar.y, 'the bar is at the end of the window').toBeGreaterThan(height / 2);
    const hidden: string[] = [];
    let seen = 0;
    for (let stop = 0; stop < 45; stop++) {
      await page.keyboard.press('Tab');
      const at = await page.evaluate((top) => {
        const focused = document.activeElement!;
        const box = focused.getBoundingClientRect();
        return focused.closest('main') ? { text: focused.textContent!.trim(), below: box.bottom > top } : null;
      }, bar.y);
      if (at) {
        seen++;
        if (at.below) hidden.push(at.text);
      }
    }
    expect(seen).toBeGreaterThan(15);
    expect(hidden).toEqual([]);
  });
}

// "3.67 Aug 2006" read as one value (six of six players, 2026-10-26).
test('the number of a player\'s activity keeps its distance from the next column', async ({ page }) => {
  await page.goto('/users');
  // Less at 1000 px, where seven columns leave the callsigns little room.
  for (const [width, room] of [[820, 48], [1000, 24], [1280, 48]]) {
    await page.setViewportSize({ width, height: 900 });
    const gap = await page.locator('.players-table tbody td.col-activity').first().evaluate((cell) => {
      const ends = (of: Element): DOMRect => { const range = document.createRange(); range.selectNodeContents(of); return range.getBoundingClientRect(); };
      let next = cell.nextElementSibling!;
      while (!next.checkVisibility()) next = next.nextElementSibling!;
      return Math.round(ends(next).left - ends(cell).right);
    });
    expect.soft(gap, `${width} px`).toBe(room);
  }
});

test('a sentence in a box is as quiet as one on the page, with 12 px below it', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.goto('/users/5/show');
  const lede = page.locator('section[aria-labelledby="player-bans-title"] .section-lede');
  await expect(lede).toHaveCSS('color', 'rgb(78, 84, 112)');
  expect(await lede.evaluate((line) => Math.round(line.nextElementSibling!.getBoundingClientRect().top - line.getBoundingClientRect().bottom))).toBe(12);
});

test('the sum of the record against each opponent stands out', async ({ page }) => {
  await openFirst(page, '/teams', 'main table a[href$="/show"]');
  const sum = page.locator('.team-opponents tfoot tr > *');
  expect(await sum.count()).toBeGreaterThan(4);
  expect(await sum.evaluateAll((cells) => [...new Set(cells.map((cell) => getComputedStyle(cell).borderTopWidth))])).toEqual(['2px']);
  await expect(page.locator('.team-opponents tfoot th')).toHaveCSS('color', 'rgb(23, 26, 43)');
});

test('a field answers the mouse, one with an error stays red', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/messages/create');
  for (const field of [page.getByRole('textbox', { name: 'Subject' }), page.locator('.ts-control').first(), page.locator('#theme-switcher')]) {
    await expect(field).toHaveCSS('border-top-color', 'rgb(107, 113, 144)');
    await field.hover();
    await expect(field).toHaveCSS('border-top-color', 'rgb(23, 26, 43)');
  }
  const subject = page.getByRole('textbox', { name: 'Subject' });
  await page.mouse.move(0, 0);
  await subject.evaluate((input) => { input.setAttribute('aria-invalid', 'true'); input.classList.add('is-invalid'); });
  await expect(subject).toHaveCSS('border-top-color', 'rgb(196, 43, 43)');
  await subject.hover();
  await page.waitForTimeout(300);
  await expect(subject).toHaveCSS('border-top-color', 'rgb(196, 43, 43)');
});

test('the tab bar is not printed', async ({ page }) => {
  await page.setViewportSize({ width: 794, height: 1000 });
  await page.goto('/teams');
  await expect(page.locator('.nav')).toBeVisible();
  await page.emulateMedia({ media: 'print' });
  await expect(page.locator('.nav')).toBeHidden();
  await expect(page.locator('.nav__toggle')).toBeHidden();
  await expect(page.locator('body'), 'no room left for it').toHaveCSS('padding-bottom', '0px');
  await expect(page.locator('main h1')).toBeVisible();
});

// As the line around a field (docs/design/daylight.md, "Control").
test('the arrow of a select has the grey of its line', async ({ page }) => {
  await loginAs(page, 'referee1');
  await page.goto('/matches/create');
  const selects = await page.locator('select:not([multiple]):visible').evaluateAll((all) => all.map((select) => {
    const style = getComputedStyle(select);
    return { name: select.id, arrow: decodeURIComponent(style.backgroundImage.match(/stroke='([^']+)'/)?.[1] ?? ''), line: style.borderTopColor };
  }));
  expect(selects.length).toBeGreaterThan(1);
  for (const select of selects) {
    expect(select.arrow, select.name).toBe('#6b7190');
    expect(select.line, select.name).toBe('rgb(107, 113, 144)');
  }
});
