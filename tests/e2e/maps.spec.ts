import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';
import { nextJanuary } from './helpers/next_year';

// The page "Maps" lists the maps of the matches, so this spec stores two matches
// of its own and deletes them again. They are fun matches: the ratings stay as
// they are while parallel specs run.
async function play(page: Page, day: number, map: string): Promise<string> {
  await page.goto('/matches/create');
  await page.locator('input[name="match_edit[type]"][value="fun"]').check({ force: true });
  await page.fill('#match_edit_timestamp', nextJanuary(day));
  await page.selectOption('#match_edit_map_known', { label: 'Another map…' });
  await page.getByLabel('Name of the map').fill(map);
  for (const side of [0, 1]) {
    await page.locator(`#match_edit_results_${side}_team`).selectOption({ index: 2 + side });
    await page.fill(`#match_edit_results_${side}_score`, '1');
  }
  await page.getByRole('button', { name: 'Save result' }).click();
  await expect(page).toHaveURL(/\/matches\/\d+\/show$/);
  return page.url().match(/\/matches\/(\d+)\/show/)![1];
}

/** How far the page and its table scroll sideways. */
const overflow = (page: Page): Promise<number[]> => page.evaluate(() =>
  [document.documentElement, ...document.querySelectorAll('main .table-wrapper')].map((el) => Math.max(0, el.scrollWidth - el.clientWidth)));

test('One name of a map counts as another, and separately again', async ({ page }) => {
  await loginAs(page, 'referee1');
  // Parallel runs can start in the same millisecond.
  const run = `${Date.now().toString(36)}${Math.random().toString(36).slice(2, 6)}`;
  // As long as a name can be, without a place to wrap.
  const [map, other] = [`E2E Castles ${run}`, `E2E-${run}-`.padEnd(100, 'W')];
  const matches: string[] = [];
  const row = page.locator('.league-pages tbody tr').filter({ has: page.locator('th > bdi', { hasText: other }) });
  try {
    matches.push(await play(page, 4, map), await play(page, 5, other));

    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto('/matches/maps');
    expect(await overflow(page)).toEqual([0, 0]);
    await row.locator('.row-action').getByRole('link', { name: `Count as…: ${other}` }).click();
    await expect(page.locator('h1')).toHaveText(`Count ${other} as another map`);
    expect(await overflow(page)).toEqual([0]);
    await page.getByLabel('Counts as').selectOption({ label: map });
    await page.getByRole('button', { name: 'Save changes' }).click();

    await expect(page).toHaveURL('/matches/maps');
    await expect(page.locator('.alert--success')).toHaveText(`${other} now counts as ${map}.`);
    await expect(row.locator('.league-pages__state')).toHaveText(`Counts as ${map}`);
    expect(await overflow(page)).toEqual([0, 0]);

    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto(`/matches/${matches[1]}/show`);
    await expect(page.locator('.match-head__map')).toHaveText(`Map: ${map}`);
    await page.goto('/matches/maps');
    await row.locator('td').getByRole('button', { name: `Count separately: ${other}` }).click();
    await expect(page.locator('.alert--success')).toHaveText(`${other} counts separately again.`);
    await expect(row.locator('.league-pages__state')).toHaveCount(0);
  } finally {
    // A rule outlives its matches, so it goes first.
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/matches/maps');
    const undo = row.locator('td').getByRole('button', { name: 'Count separately' });
    if (await undo.count() > 0) {
      await undo.click();
      await expect(page.locator('.alert--success')).toBeVisible();
    }
    await loginAs(page, 'admin1');
    for (const id of matches) {
      await page.goto(`/matches/${id}/delete`);
      await page.getByRole('button', { name: /^Delete match/ }).click();
      await expect(page).toHaveURL(/\/matches\?_hash=/);
    }
  }
});
