import { test, expect } from '@playwright/test';

// Themes without a navigation of their own share the burger menu
// (assets/styles/components/_navigation.scss). The test picks one of them by
// its cookie instead of taking the default theme, which may bring its own
// navigation (daylight does, see below).
test('Themes without their own navigation toggle it with a burger menu on phones', async ({ page, context }) => {
  await context.addCookies([{ name: 'theme', value: 'snow', url: 'http://nginx', sameSite: 'Lax' }]);
  await page.setViewportSize({ width: 390, height: 900 });
  await page.goto('/');

  const toggle = page.locator('.nav__toggle');
  const menu = page.locator('#main-navigation-menu');

  await expect(toggle).toBeVisible();
  await expect(menu).toBeHidden();
  await expect(toggle).toHaveAttribute('aria-expanded', 'false');

  // The brand is the way home in every theme; the menu has no "Home" entry.
  await expect(page.locator('.site-brand')).toBeVisible();
  await expect(page.locator('.site-brand')).toHaveAttribute('href', '/');
  await expect(page.locator('.site-brand')).toHaveAttribute('aria-current', 'page');
  await expect(menu.getByRole('link', { name: 'Home' })).toHaveCount(0);

  await toggle.click();
  await expect(menu).toBeVisible();
  await expect(toggle).toHaveAttribute('aria-expanded', 'true');

  await toggle.click();
  await expect(menu).toBeHidden();
  await expect(toggle).toHaveAttribute('aria-expanded', 'false');

  // The theme switcher lives in the footer and stays rendered while the menu is collapsed
  await expect(page.locator('.site-footer #theme-switcher')).toBeAttached();
});

test('The skip link is the first focus stop and jumps past the header', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/news');

  const skip = page.getByRole('link', { name: 'Skip to content' });
  // Hidden until focused: a 1px box, clipped.
  expect((await skip.boundingBox())?.width).toBeLessThanOrEqual(1);

  await page.keyboard.press('Tab');
  await expect(skip).toBeFocused();
  expect((await skip.boundingBox())?.width).toBeGreaterThan(40);

  await page.keyboard.press('Enter');
  await expect(page).toHaveURL(/#content$/);
  // The next Tab lands in the content, not on the brand or the menu.
  await page.keyboard.press('Tab');
  expect(await page.evaluate(() => document.activeElement?.closest('#content') !== null)).toBe(true);
});

test('Navigation is always visible without a burger toggle on desktop viewports', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/');

  await expect(page.locator('.nav__toggle')).toBeHidden();
  await expect(page.locator('#main-navigation-menu')).toBeVisible();
  await expect(page.locator('#theme-switcher')).toBeVisible();
  await expect(page.locator('.site-brand')).toBeVisible();
  await expect(page.locator('#main-navigation-menu').getByRole('link', { name: 'Home' })).toHaveCount(0);

  // The header band must not cause horizontal overflow
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);

  // Only the home page marks the brand as the current page.
  await page.goto('/news');
  await expect(page.locator('.site-brand')).not.toHaveAttribute('aria-current');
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
    await expect(page.locator('.site-header__login')).toBeVisible();
    // The logo in the header band is the way home; there is no "Home" entry.
    await expect(page.locator('.site-brand')).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Home' })).toHaveCount(0);

    const toggle = page.locator('.nav__toggle');
    await expect(toggle).toBeVisible();
    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(menu).toHaveClass(/is-open/);
    await expect(menu.getByRole('link', { name: 'News' })).toBeVisible();

    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    expect(await noHorizontalOverflow(page)).toBe(true);
  });

  // A phone on its side is too low for every entry.
  test('a low screen scrolls the menu sheet as one list', async ({ page }) => {
    await page.setViewportSize({ width: 750, height: 300 });
    await page.goto('/teams');
    await hideDebugToolbar(page);
    const toggle = page.locator('.nav__toggle');
    await toggle.click();

    const entries = page.locator('#main-navigation-menu > li:visible');
    const lefts = await entries.evaluateAll((items) => items.map((item) => Math.round(item.getBoundingClientRect().left)));
    expect(new Set(lefts).size).toBe(1);
    // The entries pass under the toggle.
    await expect(toggle).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    const last = entries.last();
    await last.scrollIntoViewIfNeeded();
    await last.getByRole('link').click({ trial: true });
  });

  // With a mouse the band's dark hover background must not reach the white
  // tab bar and sheet: grey text on it was unreadable.
  test('hovering a tab or a sheet entry keeps the white ground and turns the text blue', async ({ page }) => {
    await page.setViewportSize({ width: 700, height: 800 });
    await page.goto('/teams');
    await hideDebugToolbar(page);

    const style = (link: import('@playwright/test').Locator) =>
      link.evaluate(async (el) => {
        await Promise.all(el.getAnimations().map((a) => a.finished));
        const s = getComputedStyle(el);
        return { color: s.color, background: s.backgroundColor };
      });
    const blueOnWhite = { color: 'rgb(45, 62, 201)', background: 'rgba(0, 0, 0, 0)' };

    const menu = page.locator('#main-navigation-menu');
    const players = menu.getByRole('link', { name: 'Players' });
    await players.hover();
    expect(await style(players)).toEqual(blueOnWhite);

    const toggle = page.locator('.nav__toggle');
    await toggle.hover();
    expect(await style(toggle)).toEqual(blueOnWhite);

    await toggle.click();
    const news = menu.getByRole('link', { name: 'News' });
    await news.hover();
    expect(await style(news)).toEqual(blueOnWhite);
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
    await expect(page.locator('#main-navigation-menu').getByRole('link', { name: 'News' })).toBeVisible();
    await expect(page.locator('#main-navigation-menu').getByRole('link', { name: 'Home' })).toHaveCount(0);
    await expect(page.locator('.nav__user--login')).toBeVisible();
    expect(await noHorizontalOverflow(page)).toBe(true);
  });

  test('desktops keep the dark hover ground in the blue band', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/teams');

    const players = page.locator('#main-navigation-menu').getByRole('link', { name: 'Players' });
    await players.hover();
    const style = await players.evaluate(async (el) => {
      await Promise.all(el.getAnimations().map((a) => a.finished));
      const s = getComputedStyle(el);
      return { color: s.color, background: s.backgroundColor };
    });
    expect(style).toEqual({ color: 'rgb(255, 255, 255)', background: 'rgb(31, 44, 153)' });
  });
});
