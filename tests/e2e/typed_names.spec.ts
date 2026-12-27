import { test, expect } from '@playwright/test';
import { loginAs } from './helpers/auth';

// A phone's keyboard writes "Cap" for "cap" and turns a callsign it does not
// know into a word.
for (const [persona, path, field] of [
  ['admin1', '/messages/create', '.ts-control input'],
  ['referee1', '/matches/create', '.ts-control input'],
  ['referee1', '/matches/create', '#match_edit_map_name'],
  ['admin1', '/users/6/edit', '#user_edit_username'],
  ['player1', '/players', '#player-q'],
  ['player1', '/matches', '#match-team'],
  ['player1', '/matches', '#match-against'],
]) {
  test(`${path} ${field}: the keyboard leaves a name as it is typed`, async ({ page }) => {
    await loginAs(page, persona);
    await page.goto(path);
    const input = page.locator(field).first();
    await expect(input).toHaveAttribute('autocapitalize', 'none');
    await expect(input).toHaveAttribute('autocorrect', 'off');
    await expect(input).toHaveAttribute('spellcheck', 'false');
  });
}
