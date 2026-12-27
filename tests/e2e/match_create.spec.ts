import { test, expect } from '@playwright/test';
import { loginAs } from './helpers/auth';
import { nextJanuary } from './helpers/next_year';

// Recording matches is the referee's core task and the fuel for the whole ELO
// system: this spec walks the full GUI round trip — fill the two-team form,
// land on the rated match page with the right winner and scoreline, check that
// a correction by an admin keeps who entered the match, then delete the match
// again (as admin) so the suite stays repeatable.
//
// The timestamp is deliberately in the future: the new match is then the
// newest in the rating chain, so no existing rating is replayed while parallel
// specs run. Deleting rebuilds the chain as if the match had never existed.
test('A referee can record a two-team match with scores; an admin corrects and deletes it', async ({ page }) => {
  await loginAs(page, 'referee1');
  await page.goto('/matches/create');

  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Enter a match result');

  // Pick two distinct fixture teams and remember their names for the winner
  // assertion — the spec must not depend on a specific team order.
  const teamSelectA = page.locator('#match_edit_results_0_team');
  const teamSelectB = page.locator('#match_edit_results_1_team');
  // "Choose a team" and "No league team" come before the teams.
  const teamA = (await teamSelectA.locator('option').nth(2).textContent() ?? '').trim();
  const teamB = (await teamSelectB.locator('option').nth(3).textContent() ?? '').trim();

  await page.fill('#match_edit_timestamp', nextJanuary(1));
  // 30 minutes = fullScoreDuration, so the rating factor is 1.
  await page.selectOption('#match_edit_duration', { label: '30 minutes' });
  // The style that hides the name of a new map must not hide a list.
  await expect(page.getByLabel('Server optional')).toHaveValue('');
  await expect(page.getByLabel('Map optional')).toHaveValue('');
  // No match was played on this map, so the referee types its name.
  await page.selectOption('#match_edit_map_known', { label: 'Another map…' });
  await page.getByLabel('Name of the map').fill('E2E Castles.bzw');
  await teamSelectA.selectOption({ label: teamA });
  await page.fill('#match_edit_results_0_score', '7');
  await page.locator('#match_edit_results_0_teamColor').getByText('Purple').click();
  await teamSelectB.selectOption({ label: teamB });
  await page.fill('#match_edit_results_1_score', '2');
  await page.getByRole('button', { name: 'Save result' }).click();

  // Creating redirects to the match page: the higher score wins, the
  // headline says so with both results.
  await expect(page.locator('h1')).toHaveText(new RegExp(`beat .+ 7–2$`));
  await expect(page.locator('.standing__row.is-winner .standing__name')).toHaveText(teamA);
  await expect(page.locator('.standing__row.is-winner .standing__colour')).toHaveText('Purple');
  await expect(page.locator('.match-head__map')).toHaveText('Map: E2E Castles');
  const matchId = page.url().match(/\/matches\/(\d+)\/show/)?.[1];
  expect(matchId, 'match show URL must contain the match id').toBeTruthy();

  // The entry line names who entered the match, and nothing else yet.
  const note = page.locator('.match-note');
  await expect(note).toHaveCount(1);
  await expect(note).toHaveText(/^Entered .+ by referee1$/);
  // The browser shows the time in each viewer's zone; the instant is the attribute.
  const enteredAt = await note.locator('time').getAttribute('datetime');
  expect(enteredAt).toMatch(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/);

  // A later correction by an admin keeps the entry and adds "last edited".
  await loginAs(page, 'admin1');
  await page.goto(`/matches/${matchId}/edit`);
  // From now on the list offers the map.
  await expect(page.locator('#match_edit_map_known option:checked')).toHaveText('E2E Castles');
  await page.fill('#match_edit_results_1_score', '3');
  await page.getByRole('button', { name: 'Save changes' }).click();
  await expect(page.locator('h1')).toHaveText(/ 7–3$/);
  await expect(note).toHaveText(/^Entered .+ by referee1 · last edited .+ by admin1$/);
  await expect(note.locator('time').first()).toHaveAttribute('datetime', enteredAt ?? '');

  // Cleanup through the GUI. Referees record and edit matches but may not
  // delete them (no MATCH_DELETE in their group), so an admin removes it. The
  // URL wait matters: the deletion POST must have landed before the spec may
  // check for the 404.
  await page.goto(`/matches/${matchId}/delete`);
  await page.getByRole('button', { name: 'Delete' }).click();
  await expect(page).toHaveURL(/\/matches\?_hash=/);

  // Back on the list, the deleter is told which match it was (design/daylight
  // "Matches: a notice after deleting a match"); it was rated, so later
  // ratings were recalculated. The time is in the browser's zone.
  const status = page.locator('turbo-frame#match-deleted[role="status"]');
  await expect(status.locator('.alert__title')).toHaveText(`Match #${matchId} was deleted`);
  await expect(status.locator('.alert__body p').nth(1)).toHaveText(/^It was played on .+\. The ratings of all later matches were recalculated\.$/);
  // The page links leave the hint behind: page 2 says nothing.
  await page.getByRole('navigation', { name: 'Match pages' }).getByRole('link', { name: 'Page 2', exact: true }).click();
  await expect(page).toHaveURL(/\/matches\?page=2$/);
  await expect(page.locator('turbo-frame#match-deleted')).toHaveCount(0);
  // Turbo's snapshot of the list leaves it out: Back does not tell it again.
  await page.goBack();
  await expect(page).toHaveURL(/\/matches\?_hash=/);
  await expect(page.locator('.match-table')).toBeVisible();
  await expect(page.locator('turbo-frame#match-deleted .alert')).toHaveCount(0);

  const response = await page.goto(`/matches/${matchId}/show`);
  expect(response?.status()).toBe(404);
});

// Styles alone show the field for a new map (match.scss), so it works before
// the scripts load and without them. Nothing is saved here.
for (const javaScriptEnabled of [true, false]) {
  test.describe(`the name of a new map, ${javaScriptEnabled ? 'with' : 'without'} scripts`, () => {
    test.use({ javaScriptEnabled });

    test('shows with "Another map…" only', async ({ page }) => {
      await loginAs(page, 'referee1');
      await page.goto('/matches/create');
      const [map, name] = [page.getByLabel('Map optional'), page.getByLabel('Name of the map')];
      await expect(map).toHaveValue('');
      await expect(name).toBeHidden();

      await map.selectOption({ label: 'Another map…' });
      await expect(name).toBeVisible();
      await map.press('Tab');
      await expect(name).toBeFocused();

      await map.selectOption({ label: 'Not known' });
      await expect(name).toBeHidden();
    });
  });
}
