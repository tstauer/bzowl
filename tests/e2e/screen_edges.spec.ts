import { test, expect, type Locator, type Page } from '@playwright/test';

// docs/design/daylight.md "Width": on a phone on its side the bars reach the
// edge of the screen, and nothing to read or tap lies under its cut-out.
const SIDE = 62;
const BOTTOM = 20;
const PHONE = { width: 874, height: 300 };

test.skip(({ browserName }) => browserName !== 'chromium', 'the cut-out is emulated through Chromium only');
// Away from UTC, so a date has a UTC time to show.
test.use({ viewport: PHONE, timezoneId: 'Europe/Berlin' });

async function openWithCutOut(page: Page, path: string): Promise<void> {
  const cdp = await page.context().newCDPSession(page);
  await cdp.send('Emulation.setSafeAreaInsetsOverride', {
    insets: { left: SIDE, leftMax: SIDE, right: SIDE, rightMax: SIDE, bottom: BOTTOM, bottomMax: BOTTOM },
  });
  await page.goto(path);
  // The debug toolbar of the dev server lies on the tab bar.
  await page.evaluate(() => document.querySelectorAll<HTMLElement>('.sf-toolbar').forEach((bar) => { bar.style.display = 'none'; }));
}

// Distance to the left and right edge of the screen.
async function sides(part: Locator, padding = false): Promise<number[]> {
  return part.evaluate((el, inner) => {
    const box = el.getBoundingClientRect();
    const { paddingLeft, paddingRight } = getComputedStyle(el);
    const [left, right] = inner ? [parseFloat(paddingLeft), parseFloat(paddingRight)] : [0, 0];
    return [box.left + left, document.documentElement.clientWidth - box.right + right].map(Math.round);
  }, padding);
}

// Wider than 768 px, the other themes would trade the burger for a row of links.
test('only daylight asks for the whole screen', async ({ page, context }) => {
  for (const [theme, cover] of [['daylight', true], ['snow', false]] as const) {
    await context.addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);
    await page.goto('/teams');
    const content = await page.locator('meta[name="viewport"]').getAttribute('content');
    expect(content!.includes('viewport-fit=cover'), theme).toBe(cover);
  }
});

test('header, content and footer stay 16 px clear of the cut-out', async ({ page }) => {
  await openWithCutOut(page, '/teams');
  for (const container of await page.locator('.container').all()) {
    expect.soft(await sides(container, true)).toEqual([SIDE + 16, SIDE + 16]);
  }
});

test('the tab bar reaches the edges, its five tabs share the room between', async ({ page }) => {
  await openWithCutOut(page, '/teams');
  expect(await sides(page.locator('.nav'))).toEqual([0, 0]);

  const boxes = await page.locator('.nav li:visible, .nav__toggle').evaluateAll((tabs) => tabs
    .map((tab) => tab.getBoundingClientRect())
    .sort((a, b) => a.left - b.left)
    .map(({ left, width, bottom }) => [left, width, window.innerHeight - bottom].map(Math.round)));
  expect(boxes).toEqual([0, 1, 2, 3, 4].map((slot) => [SIDE + slot * 150, 150, BOTTOM]));
});

test('the open menu keeps its entries clear of the cut-out', async ({ page }) => {
  await openWithCutOut(page, '/teams');
  await page.locator('.nav__toggle').click();
  const sheet = page.locator('#main-navigation-menu');
  expect(await sides(sheet)).toEqual([0, 0]);
  expect(await sides(sheet.locator('> li:visible').first())).toEqual([SIDE + 16, SIDE + 16]);
});

test('the band is lower on a low screen only', async ({ page }) => {
  await page.goto('/teams');
  const band = page.locator('.site-header__inner');
  for (const [width, height, expected] of [[874, 300, 64], [874, 900, 76], [1280, 400, 76], [390, 800, 64]]) {
    await page.setViewportSize({ width, height });
    expect.soft((await band.boundingBox())!.height, `${width} × ${height}`).toBeCloseTo(expected, 0);
  }
});

test('the skip link stays clear of the cut-out', async ({ page }) => {
  await openWithCutOut(page, '/teams');
  const link = page.locator('.skip-link');
  await link.focus();
  expect((await sides(link))[0]).toBe(SIDE + 8);
});

test('the UTC time of a date stays clear of the cut-out', async ({ page }) => {
  await openWithCutOut(page, '/news');
  await page.evaluate(() => {
    const time = document.createElement('time');
    time.id = 'probe';
    time.className = 'when';
    time.dateTime = '2026-09-26T23:30:00+00:00';
    time.dataset.controller = 'when';
    time.dataset.whenStyleValue = 'datetime';
    document.querySelector('main')!.append(time);
  });
  const time = page.locator('#probe');
  for (const [edge, side] of [['left', 0], ['right', 1]] as const) {
    // At the very edge, where centring alone would push it off the screen.
    await time.evaluate((el, at) => { Object.assign(el.style, { position: 'fixed', top: '20px', left: 'auto', right: 'auto', [at]: '0' }); }, edge);
    await time.locator('.when__trigger').click();
    await expect(time.locator('.when__tip')).toBeVisible();
    // It is placed just after it opens.
    await expect.poll(async () => (await sides(time.locator('.when__tip')))[side], edge).toBe(SIDE + 8);
    await page.keyboard.press('Escape');
  }
});
