import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';
import { previousSeason } from './helpers/season';

// Seasons follow the calendar quarters, so these specs read whatever season
// the demo history falls into today instead of fixed names or numbers.

const noHorizontalOverflow = (page: Page) =>
  page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

// The dev web debug toolbar sits on the bottom edge and would cover links there.
const hideDebugToolbar = (page: Page) =>
  page.evaluate(() => document.querySelectorAll('.sf-toolbar, .sf-minitoolbar').forEach((el) => el.remove()));

/**
 * A table that keeps its rows as rows: the header is shown, and the first and
 * last cell of a row sit on the same line instead of stacking into a card.
 */
async function expectRealTable(page: Page, tableSelector: string) {
  const table = page.locator(tableSelector);
  await expect(table.locator('thead')).toBeVisible();
  const firstRow = table.locator('tbody tr').first();
  const nameBox = await firstRow.locator('.col-name').boundingBox();
  const lastBox = await firstRow.locator('td').last().boundingBox();
  expect(nameBox).not.toBeNull();
  expect(lastBox).not.toBeNull();
  if (nameBox && lastBox) {
    expect(lastBox.x).toBeGreaterThan(nameBox.x);
    expect(lastBox.y).toBeLessThan(nameBox.y + nameBox.height);
  }
}

test.describe('seasons on a phone', () => {
  test.use({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });

  test('standings and leaderboard stay real tables without sideways scrolling', async ({ page }) => {
    // The previous season is always complete in the demo history.
    await page.goto('/seasons');
    await page.getByRole('link', { name: 'Previous season' }).click();
    await expect(page.locator('.season-header')).toContainText('Ended');

    await expectRealTable(page, 'table.standings');
    await expectRealTable(page, 'table.leaderboard');

    // Columns that do not fit move into the second line of the name cell.
    await expect(page.locator('table.standings .col-wide').first()).toBeHidden();
    await expect(page.locator('table.standings tbody tr .row-meta').first()).toBeVisible();

    expect(await noHorizontalOverflow(page)).toBe(true);
  });

  test('previous and next lead through the seasons and back', async ({ page }) => {
    await page.goto('/seasons');
    await hideDebugToolbar(page);
    const runningTitle = (await page.locator('h1').textContent())?.trim();

    await page.getByRole('link', { name: 'Previous season' }).click();
    await expect(page).toHaveURL(/\/seasons\/(winter|spring|summer|fall)-\d{4}$/);
    await expect(page.locator('h1')).not.toHaveText(runningTitle ?? '');

    await hideDebugToolbar(page);
    await page.getByRole('link', { name: 'Next season' }).click();
    await expect(page.locator('h1')).toHaveText(runningTitle ?? '');
    await expect(page.getByRole('link', { name: 'Next season' })).toHaveCount(0);
  });
});

test('on wide screens the standings show every column', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/seasons');
  await page.getByRole('link', { name: 'Previous season' }).click();

  await expect(page.locator('table.standings thead .col-wide').first()).toBeVisible();
  await expect(page.locator('table.standings tbody tr .row-meta').first()).toBeHidden();
});

test.describe('seasons in the daylight navigation', () => {
  test.beforeEach(async ({ context }) => {
    await context.addCookies([{ name: 'theme', value: 'daylight', url: 'http://nginx', sameSite: 'Lax' }]);
  });

  test('phones find Seasons in the menu sheet, not in the tab bar', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/teams');
    await hideDebugToolbar(page);

    const seasons = page.locator('#main-navigation-menu').getByRole('link', { name: 'Seasons' });
    await expect(seasons).toBeHidden();

    await page.locator('.nav__toggle').click();
    await expect(seasons).toBeVisible();
    await seasons.click();
    await expect(page).toHaveURL(/\/seasons$/);
  });

  test('a logged-in player still gets every entry in one row from lg', async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 900 });
    await loginAs(page, 'player1');
    const response = await page.goto('/seasons');
    expect(response?.status()).toBe(200);

    const links = page.locator('#main-navigation-menu .nav--item');
    await expect(links.first()).toBeVisible();
    const tops = await links.evaluateAll((items) => items.map((item) => Math.round(item.getBoundingClientRect().top)));
    expect(new Set(tops).size).toBe(1);
    expect(await noHorizontalOverflow(page)).toBe(true);
  });
});

const inDaylight = (page: Page) =>
  page.context().addCookies([{ name: 'theme', value: 'daylight', url: 'http://nginx', sameSite: 'Lax' }]);

test('the figures of a season look like the record of a team', async ({ page }) => {
  await inDaylight(page);
  const look = () => page.locator('.stats__item').first().evaluate((item) => {
    const [word, number] = ['dt', 'dd'].map((tag) => item.querySelector(tag)!);
    const font = (el: Element) => { const s = getComputedStyle(el); return [s.fontFamily, s.fontSize, s.fontWeight, s.color]; };
    return { word: font(word), number: font(number), wordFirst: word.getBoundingClientRect().bottom <= number.getBoundingClientRect().top + 1 };
  });
  await page.goto('/teams/11/show');
  const record = await look();
  await page.goto('/seasons');
  expect(await look()).toEqual(record);
  expect(record.wordFirst).toBe(true);
});

for (const [width, inOneRow] of [[320, 2], [402, 2], [768, 4], [1200, 4]]) {
  test(`the four figures of a season stand in rows of ${inOneRow} at ${width} px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await inDaylight(page);
    await page.goto('/seasons');
    const numbers = await page.locator('.stats__item dd').evaluateAll((all) => all.map((el) => Math.round(el.getBoundingClientRect().top)));
    expect(numbers).toHaveLength(4);
    expect(numbers.filter((top) => top === numbers[0])).toHaveLength(inOneRow);
    expect(await noHorizontalOverflow(page)).toBe(true);
  });
}

test('the head of a season keeps the distances of every page head', async ({ page }) => {
  await inDaylight(page);
  await page.goto('/users');
  const under = (above: string, below: string) => page.evaluate(([a, b]) =>
    Math.round(document.querySelector(b)!.getBoundingClientRect().top - document.querySelector(a)!.getBoundingClientRect().bottom), [above, below]);
  const lede = await under('h1', '.page-lede');
  await page.goto('/seasons');
  expect(await under('h1', '.season-header__meta')).toBe(lede);
  expect(await under('.season-header__meta', '.season-rules')).toBe(lede);
});

test('the way to the previous season starts at the edge of the page and looks like a link', async ({ page }) => {
  await inDaylight(page);
  await page.goto('/seasons');
  const link = page.getByRole('link', { name: 'Previous season' });
  const text = await link.evaluate((el) => { const r = document.createRange(); r.selectNodeContents(el); return Math.round(r.getBoundingClientRect().left); });
  expect(text).toBe(Math.round((await page.locator('h1').boundingBox())!.x));
  expect((await link.boundingBox())!.height).toBeGreaterThanOrEqual(44);
  const look = (el: Element) => { const s = getComputedStyle(el); return [s.color, s.fontWeight]; };
  const own = await link.evaluate(look);
  expect(await page.locator('.past-seasons a').first().evaluate(look)).toEqual(own);
  await page.goto(previousSeason());
  expect(await page.locator('.standings .col-name > a').first().evaluate(look)).toEqual(own);
});
