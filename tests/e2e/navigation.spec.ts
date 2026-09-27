import { test, expect } from '@playwright/test';

test('Burger menu toggles the navigation on mobile viewports', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 900 });
  await page.goto('/');

  const toggle = page.locator('.nav__toggle');
  const menu = page.locator('#main-navigation-menu');

  await expect(toggle).toBeVisible();
  await expect(menu).toBeHidden();
  await expect(toggle).toHaveAttribute('aria-expanded', 'false');

  await toggle.click();
  await expect(menu).toBeVisible();
  await expect(toggle).toHaveAttribute('aria-expanded', 'true');

  await toggle.click();
  await expect(menu).toBeHidden();
  await expect(toggle).toHaveAttribute('aria-expanded', 'false');

  // The theme switcher lives in the footer and stays rendered while the menu is collapsed
  await expect(page.locator('.site-footer #theme-switcher')).toBeAttached();
});

test('Navigation is always visible without a burger toggle on desktop viewports', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/');

  await expect(page.locator('.nav__toggle')).toBeHidden();
  await expect(page.locator('#main-navigation-menu')).toBeVisible();
  await expect(page.locator('#theme-switcher')).toBeVisible();

  // The header band must not cause horizontal overflow
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
});

// Daylight replaces the burger with a bottom tab bar below lg (1024px): the
// primary entries stay one tap away, the toggle ("Menu") opens everything else
// as a sheet, and login is a header button instead of a menu entry. From lg on
// the nav moves into the header band. The theme is chosen via its cookie, the
// same way theme_controller.js persists it.
test.describe('daylight theme navigation', () => {
  test.beforeEach(async ({ context }) => {
    await context.addCookies([{ name: 'theme', value: 'daylight', url: 'http://nginx', sameSite: 'Lax' }]);
  });

  // The dev web debug toolbar is pinned to the bottom edge, exactly where the
  // tab bar lives, and would swallow the clicks.
  const hideDebugToolbar = (page: import('@playwright/test').Page) =>
    page.evaluate(() => document.querySelectorAll('.sf-toolbar, .sf-minitoolbar').forEach((el) => el.remove()));

  const noHorizontalOverflow = (page: import('@playwright/test').Page) =>
    page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);

  test('phones get a tab bar with the primary entries and a menu sheet for the rest', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/teams');
    await hideDebugToolbar(page);

    const menu = page.locator('#main-navigation-menu');
    await expect(menu.getByRole('link', { name: 'Teams' })).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Home' })).toBeHidden();
    await expect(page.locator('.site-header__login')).toBeVisible();

    const toggle = page.locator('.nav__toggle');
    await expect(toggle).toBeVisible();
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(menu.getByRole('link', { name: 'Home' })).toBeVisible();

    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    expect(await noHorizontalOverflow(page)).toBe(true);
  });

  test('tablets keep the tab bar: the header row would not fit below lg', async ({ page }) => {
    await page.setViewportSize({ width: 820, height: 1180 });
    await page.goto('/teams');

    await expect(page.locator('.nav__toggle')).toBeVisible();
    await expect(page.locator('.site-brand')).toBeVisible();
    expect(await noHorizontalOverflow(page)).toBe(true);
  });

  test('desktops show every entry in the header band and login as its button', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/teams');

    await expect(page.locator('.nav__toggle')).toBeHidden();
    await expect(page.locator('.site-header__actions')).toBeHidden();
    await expect(page.locator('#main-navigation-menu').getByRole('link', { name: 'Home' })).toBeVisible();
    await expect(page.locator('.nav__user--login')).toBeVisible();
    expect(await noHorizontalOverflow(page)).toBe(true);
  });
});
