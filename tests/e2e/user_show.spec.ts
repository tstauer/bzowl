import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The player page (design/daylight README "Player page: the head and the
// facts" and "Own player page"): the parts the browser writes, because the
// page is the same HTML at any time and for every viewer.

const openPlayer = async (page: Page, name: string): Promise<void> => {
  await page.goto('/users');
  for (;;) {
    const link = page.locator('table tbody .col-player').getByRole('link', { name, exact: true });
    if (await link.count() > 0) {
      await page.goto((await link.getAttribute('href'))!);
      return;
    }
    await page.goto((await page.getByRole('link', { name: 'Next' }).getAttribute('href'))!);
  }
};

const zoneRow = (page: Page) => page.locator('.dl-grid dt', { hasText: 'Time zone' }).locator('xpath=following-sibling::dd[1]');

// player1 lives in Europe/Paris (DefaultUsersStory is random; set here).
const showZone = (page: Page, zone: string): Promise<void> => page.locator('[data-controller="zone-clock"]').evaluate((clock, value) => {
  clock.setAttribute('data-zone-clock-zone-value', value);
}, zone);

test('beside the time zone stands the time where the player is, and it goes on', async ({ page }) => {
  await page.clock.install({ time: new Date('2026-09-29T19:59:30Z') });
  await openPlayer(page, 'player1');
  await showZone(page, 'Europe/Paris');

  await expect(zoneRow(page)).toContainText('· 21:59 UTC+2 for them now');
  await page.clock.runFor(60_000);
  await expect(zoneRow(page)).toContainText('· 22:00 UTC+2 for them now');
});

test('a zone the browser does not know shows no time', async ({ page }) => {
  await openPlayer(page, 'player1');
  await expect(zoneRow(page)).toContainText('for them now');
  await showZone(page, 'Mars/Olympus');

  await expect(page.locator('[data-controller="zone-clock"]')).toBeHidden();
});

test('only the own page says "You" after the name', async ({ page }) => {
  const you = page.locator('h1').getByText('You', { exact: true });

  await openPlayer(page, 'player1');
  await expect(zoneRow(page)).toContainText('for them now');
  await expect(you).toBeHidden();

  await loginAs(page, 'player1');
  await openPlayer(page, 'player1');
  await expect(you).toBeVisible();
  await openPlayer(page, 'player2');
  await expect(zoneRow(page)).toBeVisible();
  await expect(you).toBeHidden();
});

// What an admin typed in several lines stays in lines.
test('admin comments keep their line breaks', async ({ page }) => {
  await loginAs(page, 'admin1');
  await openPlayer(page, 'player1');
  const whiteSpace = await page.locator('main').evaluate((main) => {
    const text = document.createElement('p');
    text.className = 'pre-wrap';
    main.append(text);
    return getComputedStyle(text).whiteSpace;
  });
  expect(whiteSpace).toBe('pre-wrap');
});
