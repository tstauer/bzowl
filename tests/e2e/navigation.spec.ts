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
