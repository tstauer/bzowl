import { test, expect, type Locator, type Page } from '@playwright/test';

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

test('table cells stand 8 px apart from their edges, as on the reference', async ({ page }) => {
  for (const width of [320, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/teams');
    const cell = page.locator('main table tbody tr').first().locator('td, th').nth(1);
    expect(await css(cell, 'padding-left'), `at ${width}`).toBe(8);
    expect(await css(page.locator('main table thead th'), 'font-size')).toBeLessThanOrEqual(15.2);
  }
});
