import { test, expect } from '@playwright/test';
import { loginAs } from './helpers/auth';

// Team creation is the league's growth path: if this GUI breaks, no new team
// can ever join. The spec walks the whole round trip for a teamless verified
// player — form, submit, redirect to the new team, presence in the list.
//
// The suite runs in parallel workers against the persistent dev database, so
// this spec logs in as the mutation-dedicated 'teamleader1' persona: while it
// briefly owns a team, no other spec may hit team- or message pages through
// the same user. It also deletes the team at the end — the domain forbids
// creating a team while already being in one, so a leftover team would 403
// every future run.
test('A teamless player can create a team and it appears in the team list', async ({ page }) => {
  const teamName = `E2E Team ${Date.now()}`;
  const description = 'Created by the Playwright E2E suite.';

  await loginAs(page, 'teamleader1');
  await page.goto('/teams/create');

  await expect(page.locator('.card__title')).toContainText('Create team');

  await page.fill('#team_create_name', teamName);
  await page.fill('#team_create_rawDescription', description);
  await page.getByRole('button', { name: 'Create team' }).click();

  // Creating redirects to the new team's page — the id in that URL is the
  // handle for the cleanup at the end of this spec.
  await expect(page.locator('h1')).toContainText(teamName);
  const teamId = page.url().match(/\/teams\/(\d+)\/show/)?.[1];
  expect(teamId, 'team show URL must contain the team id').toBeTruthy();

  // And the team list shows it — the full round trip, not just the redirect.
  await page.goto('/teams');
  await expect(page.locator('table tbody td a', { hasText: teamName })).toBeVisible();

  // Cleanup through the same GUI the players use: delete the matchless team,
  // which also clears the creator's membership again.
  await page.goto(`/teams/${teamId}/delete`);
  await page.getByRole('button', { name: 'Delete' }).click();
  await expect(page.locator('table tbody td a', { hasText: teamName })).toHaveCount(0);
});
