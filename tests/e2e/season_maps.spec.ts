import { test, expect, type Page } from '@playwright/test';

// "Most played maps" of a season. The development data has no maps, and a match
// stored for the test would have every later rating recalculated. So the spec
// turns the player list of the page into the table that SeasonMapsPageTest pins.
const THEMES = ['daylight', 'dark', 'skyblue', 'snow', 'white', 'eggshell', 'cream', 'simple-orange', 'fabulous', 'blossom', '42', '6x7'];
const LONG = 'W'.repeat(100);

async function openWithMaps(page: Page, width: number, theme = 'daylight'): Promise<void> {
  await page.setViewportSize({ width, height: 900 });
  await page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);
  await page.goto('/seasons');
  await page.locator('.season-leaderboard').evaluate((players, long) => {
    const maps = players.cloneNode(true) as HTMLElement;
    maps.className = 'page-section';
    maps.setAttribute('aria-labelledby', 'season-maps-title');
    maps.querySelector('h2')!.id = 'season-maps-title';
    maps.querySelector('h2')!.textContent = 'Most played maps';
    maps.querySelector('.section-lede')!.remove();
    maps.querySelector('caption')!.textContent = 'Most played maps';
    maps.querySelector('table')!.classList.replace('leaderboard', 'season-maps');
    const heads = maps.querySelectorAll('thead th');
    heads[1].textContent = 'Map';
    heads[4].textContent = 'Matches';
    maps.querySelectorAll('tbody tr').forEach((row, i) => {
      if (i > 10) {
        row.remove();
        return;
      }
      const name = document.createElement('bdi');
      name.textContent = i === 1 ? long : `Map ${i + 1}`;
      row.querySelector('.col-name > a')!.replaceWith(name);
      row.querySelector('.col-rank')!.textContent = String(i + 1);
      row.querySelector('.col-points')!.textContent = String(120 - i);
    });
    players.before(maps);
  }, LONG);
}

const color = (page: Page, selector: string): Promise<string> =>
  page.locator(selector).first().evaluate((el) => getComputedStyle(el).color);

for (const width of [320, 390, 640, 1280]) {
  test(`the maps of a season are a table at ${width} px, the longest name in its box`, async ({ page }) => {
    await openWithMaps(page, width);
    const table = page.getByRole('table', { name: 'Most played maps' });

    await expect(table.getByRole('rowheader', { name: LONG })).toBeVisible();
    await expect(table.locator('tbody tr').nth(10).locator('.col-rank')).toHaveText('11');
    const box = (await table.locator('..').boundingBox())!;
    for (const cell of await table.locator('tbody tr').nth(1).locator('.col-rank, .col-points').all()) {
      const { x, width: w } = (await cell.boundingBox())!;
      expect(x).toBeGreaterThanOrEqual(box.x);
      expect(x + w).toBeLessThanOrEqual(box.x + box.width + 1);
    }
    expect(await table.locator('..').evaluate((el) => [el.scrollWidth - el.clientWidth, el.getAttribute('tabindex')])).toEqual([0, null]);
    expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBe(0);
    // Official and fun matches: under the name or in columns of their own, never both.
    const wide = width >= 640;
    await expect(table.locator('tbody .col-wide').first()).toBeVisible({ visible: wide });
    await expect(table.locator('.row-meta').first()).toBeVisible({ visible: !wide });
  });
}

for (const theme of THEMES) {
  test(`the maps of a season in ${theme}: no sideways scrolling, a name is text and no heading`, async ({ page }) => {
    await openWithMaps(page, 320, theme);

    expect(await page.locator('.season-maps').evaluate((el) => el.parentElement!.scrollWidth - el.parentElement!.clientWidth)).toBe(0);
    expect(await color(page, '.season-maps tbody bdi')).toBe(await color(page, '.season-maps .col-points'));
  });
}
