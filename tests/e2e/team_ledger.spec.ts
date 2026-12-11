import { test, expect, type Locator, type Page } from '@playwright/test';

// The rating list folded under the team page's rating line, in pages
// (assets/controllers/ledger_pages_controller.js; docs/design/daylight.md
// "Rating ledger pages"). A choice or a page link loads only the list; the
// rows stay until the new ones are there, and when none come.
//
// League Team plays in the random league (src/Story/DemoDataStory.php), so it
// has more than 40 matches.

const openLeagueTeam = async (page: Page): Promise<void> => {
  await page.goto('/teams');
  await page.getByRole('link', { name: 'League Team', exact: true }).first().click();
  await page.waitForURL(/\/teams\/\d+\/show$/);
  await page.waitForLoadState('networkidle');
  await fold(page).locator('summary').click();
};
const fold = (page: Page): Locator => page.locator('details.team-rating__details');
const choice = (page: Page): Locator => fold(page).getByLabel('Rows per page');
const rows = (page: Page): Locator => page.locator('turbo-frame#team-ledger tbody tr');
const firstRow = (page: Page): Promise<string> => rows(page).first().locator('a').first().getAttribute('href').then(String);
const status = (page: Page): Locator => fold(page).getByRole('status');
const notice = (page: Page): Locator => fold(page).locator('.alert--warning');
const isLedger = (rowsShown: string) => (url: URL): boolean => url.searchParams.get('ledger_rows') === rowsShown;

test('a choice loads only the list, keeps the focus, and says in words what shows', async ({ page }) => {
  await openLeagueTeam(page);
  const before = await rows(page).count();
  expect(before).toBeGreaterThan(40);
  let release!: () => void;
  const released = new Promise<void>((resolve) => { release = resolve; });
  await page.route(isLedger('20'), async (route) => {
    const response = await route.fetch();
    await released;
    await route.fulfill({ response });
  });

  await choice(page).focus();
  await choice(page).selectOption('20');
  await expect(fold(page).locator('.spinner')).toBeVisible();
  await expect(rows(page)).toHaveCount(before);
  release();

  await expect(rows(page)).toHaveCount(20);
  await expect(fold(page).locator('.spinner')).toBeHidden();
  await expect(choice(page)).toBeFocused();
  await expect(fold(page)).toHaveAttribute('open', '');
  await expect(status(page)).toHaveText(/^Matches 1 to 20 of \d+$/);
  await expect(page).toHaveURL(/[?&]ledger_rows=20/);

  // The next page: the focus goes to the list's caption.
  const first = await firstRow(page);
  await fold(page).getByRole('navigation', { name: 'Pages of the rating changes' }).getByRole('link', { name: 'Next' }).click();
  await expect(status(page)).toHaveText(/^Matches 21 to 40 of \d+$/);
  await expect(page.locator('turbo-frame#team-ledger caption')).toBeFocused();
  expect(await firstRow(page)).not.toBe(first);

  // The address shows the same list, with the fold open.
  const second = await firstRow(page);
  await page.goto(page.url());
  await expect(choice(page)).toHaveValue('20');
  await expect(rows(page).first()).toBeVisible();
  expect(await firstRow(page)).toBe(second);
});

test('a failed load keeps the rows, turns the choice back, and loads again by hand only', async ({ page }) => {
  await openLeagueTeam(page);
  const before = await rows(page).count();
  let failing = true;
  let requests = 0;
  await page.route(isLedger('20'), (route) => {
    requests += 1;
    return failing ? route.fulfill({ status: 500, contentType: 'text/html', body: '<!doctype html><title>Error</title><p>Server error</p>' }) : route.continue();
  });
  await expect(notice(page)).toBeHidden();

  await choice(page).selectOption('20');
  await expect(notice(page)).toContainText('Could not load the matches.');
  await expect(choice(page)).toHaveValue('100');
  await expect(rows(page)).toHaveCount(before);
  await expect(fold(page).locator('.spinner')).toBeHidden();
  await expect(status(page)).toHaveText('Could not load the matches.');

  // Failing again: the notice stays, and so does the focus.
  const again = notice(page).getByRole('button', { name: 'Try again: the matches' });
  await again.click();
  await expect.poll(() => requests).toBe(2);
  await expect(notice(page)).toBeVisible();
  await expect(again).toBeFocused();

  failing = false;
  await again.click();
  await expect(rows(page)).toHaveCount(20);
  await expect(notice(page)).toBeHidden();
  await expect(choice(page)).toHaveValue('20');
  await expect(choice(page)).toBeFocused();
});

test('without a connection a page link keeps the rows', async ({ page }) => {
  await openLeagueTeam(page);
  await choice(page).selectOption('20');
  await expect(status(page)).toHaveText(/^Matches 1 to 20 of/);
  const first = await firstRow(page);
  await page.route((url) => url.searchParams.get('ledger_page') === '2', (route) => route.abort('internetdisconnected'));

  await fold(page).getByRole('link', { name: 'Next' }).click();

  await expect(notice(page)).toBeVisible();
  expect(await firstRow(page)).toBe(first);
  await expect(choice(page)).toHaveValue('20');
});

test.describe('without JavaScript', () => {
  test.use({ javaScriptEnabled: false });

  test('a button sends the choice', async ({ page }) => {
    await page.goto('/teams');
    await page.getByRole('link', { name: 'League Team', exact: true }).first().click();
    await fold(page).locator('summary').click();
    await choice(page).selectOption('20');
    await fold(page).getByRole('button', { name: 'Show' }).click();

    await expect(fold(page)).toHaveAttribute('open', '');
    await expect(rows(page)).toHaveCount(20);
  });
});

test('the choice and the page links fit at 320 px', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 800 });
  await openLeagueTeam(page);
  await choice(page).selectOption('20');
  await expect(rows(page)).toHaveCount(20);

  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
  const label = (await fold(page).getByText('Rows per page').boundingBox())!;
  const select = (await choice(page).boundingBox())!;
  expect(select.height).toBeGreaterThanOrEqual(44);
  // On one line.
  expect(label.y).toBeGreaterThan(select.y - 1);
  expect(label.y + label.height).toBeLessThan(select.y + select.height + 1);
});
