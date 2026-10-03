import { test, expect } from '@playwright/test';
import { loginAs } from './helpers/auth';

// Recording matches is the referee's core task and the fuel for the whole ELO
// system: this spec walks the full GUI round trip — fill the two-team form,
// land on the rated match page with the right winner and scoreline, then
// delete the match again (as admin) so the suite stays repeatable.
//
// The timestamp is deliberately in the future: the new match is then the
// newest in the rating chain, so no existing rating is replayed while parallel
// specs run. Deleting rebuilds the chain as if the match had never existed.
test('A referee can record a two-team match with scores; an admin deletes it again', async ({ page }) => {
  await loginAs(page, 'referee1');
  await page.goto('/matches/create');

  await expect(page.locator('.card__title')).toContainText('Create a new Match');

  // Pick two distinct fixture teams and remember their names for the winner
  // assertion — the spec must not depend on a specific team order.
  const teamSelectA = page.locator('#match_edit_results_0_team');
  const teamSelectB = page.locator('#match_edit_results_1_team');
  const teamA = (await teamSelectA.locator('option').nth(0).textContent() ?? '').trim();
  const teamB = (await teamSelectB.locator('option').nth(1).textContent() ?? '').trim();

  await page.fill('#match_edit_timestamp', '2027-01-01T12:00');
  // 30 minutes = fullScoreDuration, so the rating factor is 1.
  await page.selectOption('#match_edit_duration_minutes', { label: '30 minutes' });
  await teamSelectA.selectOption({ index: 0 });
  await page.fill('#match_edit_results_0_score', '7');
  await teamSelectB.selectOption({ index: 1 });
  await page.fill('#match_edit_results_1_score', '2');
  await page.getByRole('button', { name: 'Create Match' }).click();

  // Creating redirects to the match page: the higher score wins, the
  // scoreline shows both results.
  await expect(page.locator('.match-summary__name')).toContainText(teamA);
  await expect(page.locator('.match-summary__score-value')).toContainText('7:2');
  const matchId = page.url().match(/\/matches\/(\d+)\/show/)?.[1];
  expect(matchId, 'match show URL must contain the match id').toBeTruthy();

  // Cleanup through the GUI. Referees record and edit matches but may not
  // delete them (no MATCH_DELETE in their group), so an admin removes it. The
  // URL wait matters: the deletion POST must have landed before the spec may
  // check for the 404.
  await loginAs(page, 'admin1');
  await page.goto(`/matches/${matchId}/delete`);
  await page.getByRole('button', { name: 'Delete' }).click();
  await expect(page).toHaveURL(/\/matches$/);

  const response = await page.goto(`/matches/${matchId}/show`);
  expect(response?.status()).toBe(404);
});
