import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// On phones the buttons of a page stand 16 px below its title (the user,
// 2027-01-01). One theme of each font.
const underTheTitle = async (page: Page) => {
  const head = page.locator('.has-page-actions').first();
  await head.locator('.page-actions .btn').first().waitFor();
  return head.evaluate((box) => Math.round(
    box.querySelector('.page-actions')!.getBoundingClientRect().top - box.firstElementChild!.getBoundingClientRect().bottom));
};

for (const theme of ['daylight', 'skyblue', 'blossom', '6x7']) {
  test(`Buttons below a title in ${theme} stand 16 px under it on a phone`, async ({ page, context, baseURL }) => {
    await context.addCookies([{ name: 'theme', value: theme, url: baseURL! }]);
    await page.setViewportSize({ width: 390, height: 900 });
    await loginAs(page, 'admin1');

    for (const address of ['/rules', '/pages']) {
      await page.goto(address);
      expect.soft(await underTheTitle(page), address).toBe(16);
    }
    for (const [list, entry] of [['/matches', 'main a[href^="/matches/"][href$="/show"]'], ['/teams', 'main a:text-is("Captain Team")'], ['/news', '.news-entry__title a']]) {
      await page.goto(list);
      await page.goto((await page.locator(entry).first().getAttribute('href'))!);
      expect.soft(await underTheTitle(page), `from ${list}`).toBe(16);
    }

    // A player's buttons stand in a card, the welcome has its own room.
    for (const address of ['/users/5/show', '/']) {
      await page.goto(address);
      expect.soft(await underTheTitle(page), address).toBe(12);
    }
  });
}
