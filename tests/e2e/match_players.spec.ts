import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The players of a match side are searched, not listed
// (docs/design/daylight.md#pickers): an empty field shows the members of the
// chosen team, typing finds everyone else. Nothing is saved here.

const side = (page: Page, n: number) => page.locator('.match-side').nth(n);
const box = (page: Page, n: number) => side(page, n).getByRole('combobox', { name: /^Players/ });
const options = (page: Page, n: number) => side(page, n).locator('.ts-dropdown .option .picker__name');
const chips = (page: Page, n: number) => side(page, n).locator('.ts-control > .item .picker__name');

async function chooseTeam(page: Page, n: number, name: string): Promise<void> {
  await side(page, n).locator('select[name$="[team]"]').selectOption({ label: name });
}

test.beforeEach(async ({ page }) => {
  await loginAs(page, 'referee1');
  await page.goto('/matches/create');
  await expect(box(page, 0)).toBeVisible();
});

test('An empty field shows the members of the chosen team, also after a choice', async ({ page }) => {
  await chooseTeam(page, 0, 'Draw Team A');
  await box(page, 0).click();

  const headers = side(page, 0).locator('.ts-dropdown .optgroup-header');
  await expect(headers).toHaveText(['Members of Draw Team A']);
  await expect(side(page, 0).locator('.ts-dropdown')).toContainText('Type a callsign to find other players.');
  const members = await options(page, 0).allTextContents();
  expect(members.length).toBeGreaterThan(0);

  // Someone else by typing; then the field is empty and the members are back.
  await box(page, 0).fill('player2');
  await expect(side(page, 0).locator('.ts-dropdown .option.active .picker__name')).toHaveText('player2');
  await box(page, 0).press('Enter');
  await expect(chips(page, 0)).toHaveText(['player2']);
  await expect(options(page, 0)).toHaveText(members);

  // The same after the typed text is deleted.
  await box(page, 0).fill('play');
  await expect(headers).toContainText(['Other players']);
  await box(page, 0).fill('');
  await expect(options(page, 0)).toHaveText(members);

  // A chosen member leaves the list.
  await options(page, 0).first().click();
  await expect(chips(page, 0)).toHaveText(['player2', members[0]]);
  await expect(options(page, 0)).toHaveText(members.slice(1));
});

test('Another team shows its own members and keeps the chosen players', async ({ page }) => {
  await chooseTeam(page, 0, 'Draw Team A');
  await box(page, 0).fill('player2');
  await expect(side(page, 0).locator('.ts-dropdown .option.active .picker__name')).toHaveText('player2');
  await box(page, 0).press('Enter');

  await chooseTeam(page, 0, 'Draw Team B');
  await expect(chips(page, 0)).toHaveText(['player2']);
  await box(page, 0).click();
  await expect(side(page, 0).locator('.ts-dropdown .optgroup-header')).toHaveText(['Members of Draw Team B']);
  await expect(side(page, 0).locator('.picker__live')).toHaveCount(1);
  // The other side keeps its own team.
  await box(page, 1).click();
  await expect(side(page, 1).locator('.ts-dropdown .optgroup-header')).not.toHaveText(['Members of Draw Team B']);
});

test('Without a league team the field says how to find players, and finds them', async ({ page }) => {
  await side(page, 0).locator('select[name$="[team]"]').selectOption({ label: 'No league team' });
  await box(page, 0).click();
  await expect(side(page, 0).locator('.ts-dropdown')).toHaveText('Type a callsign to find players.');
  await expect(options(page, 0)).toHaveCount(0);

  await box(page, 0).fill('player2');
  await expect(side(page, 0).locator('.ts-dropdown .option.active .picker__name')).toHaveText('player2');
  await expect(side(page, 0).locator('.ts-dropdown .optgroup-header')).toHaveCount(0);

  // A team chosen after all brings its members.
  await box(page, 0).fill('');
  await chooseTeam(page, 0, 'Draw Team A');
  await box(page, 0).click();
  await expect(side(page, 0).locator('.ts-dropdown .optgroup-header')).toHaveText(['Members of Draw Team A']);
  await expect(side(page, 0).locator('.ts-dropdown')).toContainText('Type a callsign to find other players.');
});

test('A name nobody has says so', async ({ page }) => {
  await box(page, 0).fill('zz-nobody-zz');
  await expect(side(page, 0).locator('.ts-dropdown .no-results')).toHaveText(['No player matches “zz-nobody-zz”.']);
});

// The package drops a minimum of 0 letters and then asked for three in the first
// search of a page: "pl" searched nothing, and Enter chose a member instead.
for (const team of ['Draw Team A', 'No league team']) {
  test(`The first search of a page finds players from one letter on (${team})`, async ({ page }) => {
    await chooseTeam(page, 0, team);
    await box(page, 0).click();
    await box(page, 0).pressSequentially('p', { delay: 80 });

    await expect.poll(async () => {
      const names = await options(page, 0).allTextContents();
      return names.length > 0 && names.every((name) => name.toLowerCase().includes('p'));
    }).toBe(true);
  });
}

test('Enter right after typing waits for the answer and does not choose a member', async ({ page }) => {
  await chooseTeam(page, 0, 'Draw Team A');
  await box(page, 0).click();
  await expect(options(page, 0).first()).toBeVisible();
  await expect(options(page, 0).filter({ hasText: /^player2$/ })).toHaveCount(0);
  await box(page, 0).pressSequentially('player2');
  await box(page, 0).press('Enter');
  await page.waitForTimeout(1500); // the answer may still change something

  for (const name of await chips(page, 0).allTextContents()) {
    expect(name).toBe('player2');
  }
});

for (const key of ['Tab', 'Escape']) {
  test(`Without a league team the same search after ${key} finds the same again`, async ({ page }) => {
    await chooseTeam(page, 0, 'No league team');
    await box(page, 0).click();
    const list = side(page, 0).locator('.ts-dropdown');
    await expect(list).toHaveText('Type a callsign to find players.');
    await box(page, 0).pressSequentially('p');
    await expect(options(page, 0).first()).toBeVisible();
    const found = await options(page, 0).allTextContents();

    await box(page, 0).press(key);
    await expect(box(page, 0)).toHaveValue('');
    await box(page, 0).click();
    await box(page, 0).pressSequentially('p');
    await expect(options(page, 0)).toHaveText(found);
  });
}

// Tom Select waits a moment after each key before it searches.
for (const key of ['Tab', 'Escape']) {
  test(`${key} right after a letter closes the list for good`, async ({ page }) => {
    await chooseTeam(page, 0, 'Draw Team A');
    await box(page, 0).click();
    await expect(options(page, 0).first()).toBeVisible();
    await box(page, 0).press('p');
    await box(page, 0).press(key);
    await page.waitForTimeout(800);
    await expect(side(page, 0).locator('.ts-dropdown')).toBeHidden();
    if (key === 'Tab') {
      await expect(box(page, 0)).not.toBeFocused();
    }
  });
}
