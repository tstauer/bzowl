import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// "Map: hix" in "Latest results". The newest matches of the development data name
// no map, a match entered later may name any, and a match stored for the test
// would have every later rating recalculated. So the spec writes the markup that
// HomePageTest pins into the page, in the place of a map the page shows.
const LONG = 'W'.repeat(100);

async function nameMaps(page: Page, maps: string[]): Promise<void> {
  await expect(page.locator('.home-results tbody')).toHaveCount(4);
  await page.locator('.home-results .match-table__date-row time').evaluateAll((dates, names) => {
    dates.forEach((date, i) => {
      date.closest('th')!.querySelector('.match-table__map')?.remove();
      const map = document.createElement('span');
      map.className = 'match-table__map';
      const name = document.createElement('bdi');
      name.textContent = names[i];
      map.append('Map: ', name);
      date.after(' ', map);
    });
  }, maps);
}

/** Where the parts of each date row stand, as drawn: x and y of their first line. */
const parts = (page: Page) => page.locator('.home-results .match-table__date-row th').evaluateAll((rows) => rows.map((row) => {
  const first = (selector: string) => {
    const el = row.querySelector(selector);
    const box = el && [...el.getClientRects()].find((rect) => rect.width > 0);
    return box ? { x: Math.round(box.x), y: Math.round(box.y), right: Math.round(box.right) } : null;
  };
  // The text itself: the map's own box starts with the line break.
  const text = row.querySelector('.match-table__map')!.firstChild!;
  const range = document.createRange();
  range.selectNodeContents(text);
  const map = range.getBoundingClientRect();
  return { link: first('a')!, date: first('time')!, map: { x: Math.round(map.x), y: Math.round(map.y) }, draw: first('.badge'), late: first('.match-table__note--late') };
}));

const fits = async (page: Page, width: number): Promise<void> => {
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(width);
  const box = (await page.locator('.home-results .match-table-wrapper').boundingBox())!;
  for (const map of await page.locator('.home-results .match-table__map').all()) {
    const { x, width: w } = (await map.boundingBox())!;
    expect(x).toBeGreaterThanOrEqual(box.x);
    expect(x + w).toBeLessThanOrEqual(box.x + box.width + 1);
  }
};

// 1024: the narrowest column beside "Your team".
for (const [who, width] of [['', 320], ['', 402], ['captain1', 1024]] as const) {
  test(`at ${width} px the map starts the line under the date`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await (who ? loginAs(page, who) : page.goto('/'));
    await nameMaps(page, ['hix', 'Two Castles', LONG, 'hix']);

    for (const { link, date, map, late } of await parts(page)) {
      expect(map.x).toBe(link.x);
      expect(map.y).toBeGreaterThan(date.y);
      if (late && width < 480) {
        expect(late.y).toBeGreaterThan(map.y + 10);
      }
    }
    await fits(page, width);
  });
}

test('a label follows the map on its line', async ({ page }) => {
  await page.setViewportSize({ width: 402, height: 900 });
  await page.goto('/');
  await nameMaps(page, ['hix', 'hix', 'hix', 'hix']);

  const labelled = (await parts(page)).filter(({ draw }) => draw);
  expect(labelled.length).toBeGreaterThan(0);
  for (const { map, draw } of labelled) {
    expect(Math.abs(draw!.y - map.y)).toBeLessThan(10);
  }
});

for (const [who, width] of [['captain1', 1280], ['', 1280]] as const) {
  test(`at ${width} px ${who ? 'beside "Your team"' : 'alone'} the map follows the date`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await (who ? loginAs(page, who) : page.goto('/'));
    await nameMaps(page, ['hix', 'Two Castles', LONG, 'hix']);

    for (const { date, map } of (await parts(page)).filter((_, i) => i !== 2)) {
      expect(Math.abs(map.y - date.y)).toBeLessThan(6);
      expect(map.x - date.right).toBeGreaterThanOrEqual(11);
      expect(map.x - date.right).toBeLessThanOrEqual(13);
    }
    await fits(page, width);
  });
}
