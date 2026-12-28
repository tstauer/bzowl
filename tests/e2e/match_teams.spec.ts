import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';
import { nextJanuary } from './helpers/next_year';

// A match has two teams or more (design/daylight "Matches: more than two teams
// in the form"). "Add a team" adds a section; "Remove team N" ends each one
// from three teams on; the official card says what this many teams count
// toward. The one match stored here is deleted again at the end.

const TWO = 'Counts toward the team and player ratings.';
const MORE = 'Counts toward the season standings. Matches with more than two teams are not rated.';

const COLOUR = 'Counts only for the ratings of the players you enter, as one side has no league team.';
const COLOUR_MORE = 'Does not count toward ratings or the season standings.';
const NO_TEAM = 'Needs at least one league team.';

const sides = (page: Page) => page.locator('.match-side');
const legends = (page: Page) => sides(page).locator('legend.form-section__legend');
const add = (page: Page) => page.getByRole('button', { name: 'Add a team' });
const removes = (page: Page) => page.getByRole('button', { name: /^Remove team/ });
const officialText = (page: Page) => page.locator('.choice-card__text').first();

// The key of each team in the form, from its Team field: match_edit[results][KEY][team].
async function keys(page: Page): Promise<string[]> {
  return sides(page).locator('select[name$="[team]"]').evaluateAll(
    (fields) => fields.map((f) => (f as HTMLSelectElement).name),
  );
}

test.describe('as a referee', () => {
  test.beforeEach(async ({ page }) => {
    await loginAs(page, 'referee1');
    await page.goto('/matches/create');
    await expect(add(page)).toBeVisible();
  });

  test('Two teams have nothing to remove; a third brings Remove to every team', async ({ page }) => {
    await expect(legends(page)).toHaveText(['Team 1', 'Team 2']);
    await expect(removes(page)).toHaveCount(0);
    await expect(officialText(page)).toHaveText(TWO);

    await add(page).click();

    await expect(legends(page)).toHaveText(['Team 1', 'Team 2', 'Team 3']);
    // The new team's Team field has the focus, to choose the team at once.
    await expect(sides(page).nth(2).locator('select[name$="[team]"]')).toBeFocused();
    await expect(removes(page)).toHaveText(['Remove team 1', 'Remove team 2', 'Remove team 3']);
    await expect(officialText(page)).toHaveText(MORE);
  });

  test('Removing a team renumbers the others and leads back to Add a team', async ({ page }) => {
    await add(page).click();
    await add(page).click();
    await sides(page).nth(1).locator('input[name$="[score]"]').fill('7');

    await page.getByRole('button', { name: 'Remove team 2' }).click();

    await expect(legends(page)).toHaveText(['Team 1', 'Team 2', 'Team 3']);
    await expect(removes(page)).toHaveText(['Remove team 1', 'Remove team 2', 'Remove team 3']);
    await expect(sides(page).locator('input[name$="[score]"][value="7"]')).toHaveCount(0);
    await expect(add(page)).toBeFocused();

    await page.getByRole('button', { name: 'Remove team 3' }).click();
    await expect(legends(page)).toHaveText(['Team 1', 'Team 2']);
    await expect(removes(page)).toHaveCount(0);
    await expect(officialText(page)).toHaveText(TWO);

    // A team added after a removal takes a key of its own.
    await add(page).click();
    const fields = await keys(page);
    expect(new Set(fields).size).toBe(3);
    const ids = await page.locator('form[name="match_edit"] [id]').evaluateAll((nodes) => nodes.map((n) => n.id));
    expect(new Set(ids).size).toBe(ids.length);
  });

  // docs/design/daylight.md "Match form": a forgotten field is noticed, and the
  // card follows the choice at once.
  test('Every side starts on Choose a team, and the card follows No league team', async ({ page }) => {
    const team = (n: number) => sides(page).nth(n).locator('select[name$="[team]"]');
    await expect(team(0)).toHaveValue('');
    await expect(team(0).locator('option:checked')).toHaveText('Choose a team');
    await expect(officialText(page)).toHaveText(TWO);

    await team(0).selectOption({ label: 'No league team' });
    await expect(officialText(page)).toHaveText(COLOUR);
    await team(1).selectOption({ label: 'No league team' });
    await expect(officialText(page)).toHaveText(NO_TEAM);
    await team(1).selectOption({ label: 'Draw Team A' });
    await add(page).click();
    await expect(officialText(page)).toHaveText(COLOUR_MORE);
    await page.getByRole('button', { name: 'Remove team 1' }).click();
    await expect(officialText(page)).toHaveText(TWO);
  });

  test('A forgotten team or score is asked for by the page, not by the browser', async ({ page }) => {
    await add(page).click();
    await expect(sides(page)).toHaveCount(3);
    for (const score of await sides(page).locator('input[name$="[score]"]').all()) {
      await expect(score).toHaveValue('');
    }
    await page.getByRole('button', { name: 'Save result' }).click();

    await expect(page.locator('.alert--error a')).toHaveText([1, 2, 3].flatMap((n) => [`Team ${n}: Choose a team.`, `Score ${n}: Enter the score.`]));
  });

  test('An added team finds the members of its team', async ({ page }) => {
    await add(page).click();
    const third = sides(page).nth(2);
    await third.locator('select[name$="[team]"]').selectOption({ label: 'Draw Team A' });
    await third.getByRole('combobox', { name: /^Players/ }).click();

    await expect(third.locator('.ts-dropdown .optgroup-header')).toHaveText(['Members of Draw Team A']);
  });

  test('A page Turbo brings back with Back adds teams with keys of their own', async ({ page }) => {
    // Keys 0 to 3, then a gap: 0, 2, 3. Counting the teams would give 3 again.
    await add(page).click();
    await add(page).click();
    await page.getByRole('button', { name: 'Remove team 2' }).click();
    await page.getByRole('link', { name: 'Cancel' }).click();
    await expect(page).toHaveURL(/\/matches$/);
    await page.goBack();
    await expect(add(page)).toBeVisible();

    await add(page).click();

    const fields = await keys(page);
    expect(fields).toHaveLength(4);
    expect(new Set(fields).size).toBe(4);
  });

  // As the reference (the user, 2026-12-16): on phones the team's name gets
  // the whole width and Score stands under it; from 768 px they share a line.
  for (const [width, under] of [[320, true], [375, true], [768, false], [1280, false]] as const) {
    test(`At ${width} px Score stands ${under ? 'under' : 'beside'} Team`, async ({ page }) => {
      await page.setViewportSize({ width, height: 800 });
      const side = sides(page).first();
      const team = await side.locator('select[name$="[team]"]').boundingBox();
      const score = await side.locator('input[name$="[score]"]').boundingBox();
      expect(score!.y >= team!.y + team!.height).toBe(under);
    });
  }

  test('At 320 px four teams fit the screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await add(page).click();
    await add(page).click();

    await expect(legends(page)).toHaveCount(4);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow).toBe(0);
  });
});

test('Without the script the form shows no buttons that do nothing', async ({ browser }) => {
  const context = await browser.newContext({ javaScriptEnabled: false });
  const page = await context.newPage();
  await loginAs(page, 'referee1');
  await page.goto('/matches/create');

  await expect(legends(page)).toHaveText(['Team 1', 'Team 2']);
  await expect(add(page)).toHaveCount(0);
  await expect(removes(page)).toHaveCount(0);
  await context.close();
});

// The timestamp lies in the future, after every other spec's match, so no
// rating is replayed while parallel specs run.
test('A match of three teams is entered, corrected to two, and deleted', async ({ page }) => {
  await loginAs(page, 'referee1');
  await page.goto('/matches/create');
  await add(page).click();
  await page.fill('#match_edit_timestamp', nextJanuary(2));
  const options = await sides(page).first().locator('select[name$="[team]"] option').allTextContents();
  const teams = options.slice(2, 5).map((o) => o.trim());
  for (const [n, score] of ['5', '3', '1'].entries()) {
    await sides(page).nth(n).locator('select[name$="[team]"]').selectOption({ label: teams[n] });
    await sides(page).nth(n).locator('input[name$="[score]"]').fill(score);
  }
  await page.getByRole('button', { name: 'Save result' }).click();

  await expect(page).toHaveURL(/\/matches\/\d+\/show$/);
  const matchId = page.url().match(/\/matches\/(\d+)\/show/)?.[1];
  await expect(page.locator('.standing__row .standing__name')).toHaveText(teams);

  await page.goto(`/matches/${matchId}/edit`);
  await expect(officialText(page)).toHaveText(MORE);
  await page.getByRole('button', { name: 'Remove team 3' }).click();
  await page.getByRole('button', { name: 'Save changes' }).click();
  await expect(page).toHaveURL(new RegExp(`/matches/${matchId}/show$`));
  await expect(page.locator('h1')).toHaveText(/ 5–3$/);

  await loginAs(page, 'admin1');
  await page.goto(`/matches/${matchId}/delete`);
  await page.getByRole('button', { name: /^Delete match/ }).click();
  await expect(page).toHaveURL(/\/matches\?_hash=/);
});

// Later than every other spec's match, as above.
test('A match of a color against a team is entered, shown, and deleted', async ({ page }) => {
  await loginAs(page, 'referee1');
  await page.goto('/matches/create');
  await page.fill('#match_edit_timestamp', nextJanuary(3));
  await sides(page).nth(0).locator('select[name$="[team]"]').selectOption({ label: 'No league team' });
  await sides(page).nth(0).locator('input[name$="[score]"]').fill('8');
  await sides(page).nth(1).locator('select[name$="[team]"]').selectOption({ label: 'Draw Team A' });
  await sides(page).nth(1).locator('input[name$="[score]"]').fill('4');
  await page.getByRole('button', { name: 'Save result' }).click();

  // The color is the side's name, so it is asked for.
  const missing = page.locator('.alert--error a');
  await expect(missing).toHaveText('Team color 1: Choose a color: this side has no league team.');
  await missing.click();
  await expect(sides(page).nth(0).getByRole('radio', { name: 'Red' })).toBeFocused();
  await expect(officialText(page)).toHaveText(COLOUR);
  await sides(page).nth(0).getByText('Red', { exact: true }).click();
  await page.getByRole('button', { name: 'Save result' }).click();

  await expect(page).toHaveURL(/\/matches\/\d+\/show$/);
  const matchId = page.url().match(/\/matches\/(\d+)\/show/)?.[1];
  await expect(page.locator('h1')).toHaveText('Red beat Draw Team A 8–4');
  await expect(page.locator('.standing__row .standing__name a')).toHaveText(['Draw Team A']);
  const teamPage = await page.locator('.standing__row .standing__name a').getAttribute('href');

  // Everywhere else the side is named the same way: its color, and no link.
  await page.goto('/matches');
  const row = page.locator(`table.match-table tbody:has(a[href="/matches/${matchId}/show"])`);
  await expect(row).toContainText('Red');
  await expect(row.locator('a[href^="/teams/"]')).toHaveText(['Draw Team A']);
  await page.goto(teamPage!);
  await expect(page.locator('main')).toContainText('Red');

  await loginAs(page, 'admin1');
  await page.goto(`/matches/${matchId}/delete`);
  await page.getByRole('button', { name: /^Delete match/ }).click();
  await expect(page).toHaveURL(/\/matches\?_hash=/);
});

// The teams stand side by side and need more room than a form of one column
// (design/daylight .form, .field--score).
test('on a wide screen the form is 60rem wide with room for the score', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  await loginAs(page, 'referee1');
  await page.goto('/matches/create');
  const rem = await page.evaluate(() => parseFloat(getComputedStyle(document.documentElement).fontSize));
  expect((await page.locator('form.sectioned-form').boundingBox())!.width / rem).toBeCloseTo(60, 1);
  expect((await page.locator('.form-row--number > .form-group:last-child').first().boundingBox())!.width / rem).toBeCloseTo(7, 1);
});

test('a team without its Remove button ends like the other sections', async ({ page }) => {
  await loginAs(page, 'referee1');
  await page.goto('/matches/create');
  const last = sides(page).first().locator('> .form-group').last();
  await expect(last).toHaveCSS('margin-bottom', '0px');
});
