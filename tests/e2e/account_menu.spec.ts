import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The avatar opens the account menu in every theme and on every width
// (docs/design/daylight.md, "Header"; templates/components/account_menu.html.twig).

async function useTheme(page: Page, theme: string): Promise<void> {
  await page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);
}

for (const theme of ['daylight', 'snow']) {
  for (const [label, width] of [['phone', 320], ['desktop', 1280]] as const) {
    test(`${theme} on a ${label}: the avatar opens the menu with Team invitations`, async ({ page }) => {
      await useTheme(page, theme);
      await page.setViewportSize({ width, height: 800 });
      await loginAs(page, 'player1');
      await page.goto('/news');

      const button = page.getByRole('button', { name: 'player1, your account' });
      const menu = page.locator('#account-menu');
      await expect(button).toBeVisible();
      await expect(menu).toBeHidden();

      await button.click();
      await expect(button).toHaveAttribute('aria-expanded', 'true');
      const entry = menu.getByRole('link', { name: 'Team invitations' });
      await expect(entry).toBeVisible();
      await expect(entry).toBeInViewport({ ratio: 1 });

      await entry.click();
      await expect(page).toHaveURL(/\/teams\/invitations$/);
    });
  }
}

test('Escape closes the menu and returns focus to the avatar', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await loginAs(page, 'player1');
  await page.goto('/news');

  const button = page.getByRole('button', { name: 'player1, your account' });
  await button.click();
  await expect(page.locator('#account-menu')).toBeVisible();

  await page.keyboard.press('Escape');
  await expect(page.locator('#account-menu')).toBeHidden();
  await expect(button).toHaveAttribute('aria-expanded', 'false');
  await expect(button).toBeFocused();
});

test('A click outside or focus leaving closes the menu', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await loginAs(page, 'player1');
  await page.goto('/news');

  const button = page.getByRole('button', { name: 'player1, your account' });
  const menu = page.locator('#account-menu');

  await button.click();
  // The page heading sits left of the open menu and leads nowhere.
  await page.locator('main h1').first().click({ position: { x: 2, y: 2 } });
  await expect(menu).toBeHidden();

  await button.click();
  await menu.getByRole('link', { name: 'Log out' }).focus();
  await page.keyboard.press('Tab');
  await expect(menu).toBeHidden();
  await expect(button).toHaveAttribute('aria-expanded', 'false');
});

test('On a phone, opening the menu sheet closes the account menu', async ({ page }) => {
  await useTheme(page, 'snow');
  await page.setViewportSize({ width: 390, height: 800 });
  await loginAs(page, 'player1');
  await page.goto('/news');

  await page.getByRole('button', { name: 'player1, your account' }).click();
  await page.locator('.nav__toggle').click();

  await expect(page.locator('#account-menu')).toBeHidden();
  await expect(page.locator('#main-navigation-menu')).toBeVisible();
});

test('Back after following an entry shows the menu closed', async ({ page }) => {
  // The page is cached as it was left; an open menu must not come back open.
  await page.setViewportSize({ width: 1280, height: 800 });
  await loginAs(page, 'player1');
  await page.goto('/news');

  await page.getByRole('button', { name: 'player1, your account' }).click();
  await page.locator('#account-menu').getByRole('link', { name: 'Team invitations' }).click();
  await expect(page).toHaveURL(/\/teams\/invitations$/);
  await page.goBack();

  await expect(page).toHaveURL(/\/news$/);
  await expect(page.locator('#account-menu')).toBeHidden();
  await expect(page.getByRole('button', { name: 'player1, your account' })).toHaveAttribute('aria-expanded', 'false');
});

test('On a phone, opening the account menu closes the menu sheet', async ({ page }) => {
  await useTheme(page, 'snow');
  await page.setViewportSize({ width: 390, height: 800 });
  await loginAs(page, 'player1');
  await page.goto('/news');

  await page.locator('.nav__toggle').click();
  await page.getByRole('button', { name: 'player1, your account' }).click();

  await expect(page.locator('#main-navigation-menu')).toBeHidden();
  await expect(page.locator('#account-menu')).toBeVisible();
});

test('Escape closes the menu sheet and returns focus to its toggle', async ({ page }) => {
  await useTheme(page, 'snow');
  await page.setViewportSize({ width: 390, height: 800 });
  await page.goto('/news');

  const toggle = page.locator('.nav__toggle');
  await toggle.click();
  await page.keyboard.press('Escape');

  await expect(page.locator('#main-navigation-menu')).toBeHidden();
  await expect(toggle).toHaveAttribute('aria-expanded', 'false');
  await expect(toggle).toBeFocused();
});
