import { test, expect } from '@playwright/test';
import { loginAs } from './helpers/auth';
import { gotoSamePageWithout } from './helpers/same_page';

// All tests here use 'teamleader1' and need it teamless at the start, so they
// run one after the other, never in parallel.
test.describe.configure({ mode: 'default' });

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

  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Create a team');

  await page.fill('#team_create_name', teamName);
  await page.fill('#team_create_rawDescription', description);
  await page.getByRole('button', { name: 'Create team' }).click();

  // Creating redirects to the new team's page — the id in that URL is the
  // handle for the cleanup at the end of this spec.
  await expect(page.locator('h1')).toContainText(teamName);
  const teamId = page.url().match(/\/teams\/(\d+)\/show/)?.[1];
  expect(teamId, 'team show URL must contain the team id').toBeTruthy();

  try {
    // And the team list shows it — the full round trip, not just the redirect.
    await page.goto('/teams');
    // A new team is active (founded in the last 45 days), so it is on the first tab.
    await expect(page.locator('table tbody th[scope="row"] a', { hasText: teamName })).toBeVisible();
  } finally {
    // Cleanup through the same GUI the players use, even after a failure:
    // delete the matchless team, which also clears the creator's membership.
    await page.goto(`/teams/${teamId}/delete`);
    // The token cookie's script loads late; a post without it is refused.
    await page.waitForLoadState('networkidle');
    await page.getByRole('button', { name: 'Delete' }).click();
    // The delete page lists no teams, so only the redirect shows that the
    // team is gone before the next test logs in as the same persona.
    await expect(page).toHaveURL(/\/teams$/);
    await expect(page.locator('table tbody td a', { hasText: teamName })).toHaveCount(0);
  }
});

// "Send invitation" is a hand-written form, not a form type. Its token field
// must load the script that adds the double-submit cookie: once the session
// sent that cookie (here with the team form), Symfony refuses every later post
// without it, and the button answers 403. Page tests run no JavaScript, so
// only a browser sees this.
//
// The stack's worker makes the invitation in the background, so the notice
// ends on "was invited" by itself. The team is deleted at the end and takes
// the invitation with it; the website's message to player2 stays.
test('A new captain can invite a teamless player', async ({ page }) => {
  // teamleader1 may not search players, so player1 looks up player2's id.
  await loginAs(page, 'player1');
  const { results } = await (await page.request.get('/autocomplete/recipient?query=player2')).json();
  const player2Id = results.options[0].value.replace('player:', '');

  const teamName = `E2E Invite ${Date.now()}`;
  await loginAs(page, 'teamleader1');
  await page.goto('/teams/create');
  await page.fill('#team_create_name', teamName);
  // The script is a lazily loaded Stimulus controller: a click before it has
  // loaded posts the form without its cookie.
  await page.waitForLoadState('networkidle');
  await page.getByRole('button', { name: 'Create team' }).click();
  await expect(page.locator('h1')).toContainText(teamName);
  const teamId = page.url().match(/\/teams\/(\d+)\/show/)?.[1];
  expect(teamId, 'team show URL must contain the team id').toBeTruthy();

  try {
    await page.goto(`/users/${player2Id}/show`);
    await page.getByRole('link', { name: 'Invite to team' }).click();
    await page.waitForURL(new RegExp(`/users/${player2Id}/invite$`));
    await page.waitForLoadState('networkidle');
    const [response] = await Promise.all([
      page.waitForResponse((r) => r.request().method() === 'POST' && r.url().endsWith('/invite')),
      page.getByRole('button', { name: 'Send invitation' }).click(),
    ]);

    // A refused token must not pass as a redirect to the login either.
    expect(response.status(), 'the invitation is sent, not refused').toBe(302);
    expect(response.headers()['location']).toMatch(new RegExp(`/users/${player2Id}/show\\?_hash=`));

    // The worker may be done before the page asks, so "Sending…" is not
    // waited for (player_invitation_notice.spec.ts has every state). The
    // notice checks again after 3 and 5 seconds; "Invite to team" stays gone.
    const status = page.locator('turbo-frame#invitation-sending[role="status"]');
    await expect(status.locator('.alert__title')).toHaveText(`player2 was invited to ${teamName}`, { timeout: 10_000 });
    await expect(page.getByRole('link', { name: 'Invite to team' })).toBeHidden();
  } finally {
    // Even after a failure: while teamleader1 owns a team, the next run cannot
    // create one. A tab of its own, because Turbo may still be rendering the
    // answer in this one.
    const cleanup = await page.context().newPage();
    await cleanup.goto(`/teams/${teamId}/delete`);
    await cleanup.waitForLoadState('networkidle');
    await cleanup.getByRole('button', { name: 'Delete' }).click();
    await expect(cleanup).toHaveURL(/\/teams$/);
    await expect(cleanup.locator('table tbody td a', { hasText: teamName })).toHaveCount(0);
    await cleanup.close();
  }
});

// A team shows its picture alone in a fixed 64 x 64 box, else its initials in
// a tile of the same size, on its page and on its edit page; a picture that
// does not load keeps its box, so nothing beside it moves (docs/design/
// daylight.md "Team pictures"). Same persona and cleanup as above.
const PIXEL_PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', 'base64');

// Whether the picture arrived. Comparing the boxes proves nothing unless it
// did on the first load and did not on the second.
const pictureLoaded = (page: import('@playwright/test').Page, selector: string) =>
  page.locator(selector).first().evaluate((el) => (el as HTMLImageElement).complete && (el as HTMLImageElement).naturalWidth > 0);

// Measured from the parent: other tests log players in, and "Online now" above
// the player list grows with them.
const pictureBox = (page: import('@playwright/test').Page, selector: string) =>
  page.locator(selector).first().evaluate((el) => {
    const parent = el.parentElement!.getBoundingClientRect();
    const at = (r: DOMRect) => `${Math.round(r.left - parent.left)},${Math.round(r.top - parent.top)}`;
    const r = el.getBoundingClientRect();
    return { box: `${Math.round(r.width)}x${Math.round(r.height)} at ${at(r)}`, next: at((el.nextElementSibling as HTMLElement).getBoundingClientRect()), text: el.textContent!.trim() };
  });

test('A team shows its initials, then its picture, which keeps its box when it does not load', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const teamName = `E2E Picture ${Date.now()}`;
  await loginAs(page, 'teamleader1');
  await page.goto('/teams/create');
  await page.fill('#team_create_name', teamName);
  await page.getByRole('button', { name: 'Create team' }).click();
  await expect(page.locator('h1')).toContainText(teamName);
  const teamId = page.url().match(/\/teams\/(\d+)\/show/)![1];

  try {
    // No picture: the initials, E and P, in the 64 x 64 tile.
    const initials = await pictureBox(page, '.team-head__id .team-avatar');
    expect(initials.box.startsWith('64x64')).toBe(true);
    expect(initials.text).toBe('EP');
    await page.goto(`/teams/${teamId}/edit`);
    expect((await pictureBox(page, '.picture-field .team-avatar')).box.startsWith('64x64')).toBe(true);

    // Upload a picture: it stands alone in the same box on both pages.
    await page.locator('input[type="file"]').setInputFiles({ name: 'team.png', mimeType: 'image/png', buffer: PIXEL_PNG });
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    // The edit page's title names the team too, so wait for the team page.
    await expect(page).toHaveURL(new RegExp(`/teams/${teamId}/show$`));

    for (const [path, selector] of [[`/teams/${teamId}/show`, '.team-head__avatar'], [`/teams/${teamId}/edit`, '.picture-field__image']] as const) {
      await page.unrouteAll({ behavior: 'ignoreErrors' });
      const first = (await page.goto(path))!;
      await page.evaluate(() => document.fonts.ready);
      const loaded = await pictureBox(page, selector);
      expect(loaded.box.startsWith('64x64'), `${path}: ${loaded.box}`).toBe(true);
      await expect(page.locator(`${selector} ~ .team-avatar, .team-avatar`)).toHaveCount(0);
      expect(await pictureLoaded(page, selector), path).toBe(true);

      await gotoSamePageWithout(page, first, '**/uploads/avatars/**');
      await page.evaluate(() => document.fonts.ready);
      expect(await pictureBox(page, selector), path).toEqual(loaded);
      expect(await pictureLoaded(page, selector), path).toBe(false);
    }
  } finally {
    // Even after a failure: while teamleader1 owns a team, no test can create one.
    await page.unrouteAll({ behavior: 'ignoreErrors' });
    await page.goto(`/teams/${teamId}/delete`);
    // The token cookie's script loads late; a post without it is refused.
    await page.waitForLoadState('networkidle');
    await page.getByRole('button', { name: 'Delete' }).click();
    await expect(page).toHaveURL(/\/teams$/);
    await expect(page.locator('table tbody td a', { hasText: teamName })).toHaveCount(0);
  }
});

// A player's picture stands alone in the round 36 x 36 avatar before the
// callsign, in the player list and the roster, else the initial; a picture
// that does not load keeps its box, so the callsign beside it stays put
// (docs/design/daylight.md "Player pictures"). The roster needs a team, so
// the same persona and cleanup as above. That persona may not edit its own
// profile, so an admin sets and removes the picture through the same form.
const setPlayerPicture = async (browser: import('@playwright/test').Browser, userId: string, picture: Buffer | null) => {
  const admin = await browser.newPage();
  await loginAs(admin, 'admin1');
  await admin.goto(`/users/${userId}/edit`);
  if (picture) {
    await admin.locator('input[type="file"]').setInputFiles({ name: 'player.png', mimeType: 'image/png', buffer: picture });
  } else {
    await admin.locator('input[name="user_edit[removeAvatar]"]').check();
  }
  await admin.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(admin).toHaveURL(new RegExp(`/users/${userId}/show`));
  await admin.close();
};

test('A player shows the initial, then the picture, which keeps its box when it does not load', async ({ page, browser }) => {
  await page.setViewportSize({ width: 1280, height: 900 });
  const teamName = `E2E Player picture ${Date.now()}`;
  await loginAs(page, 'teamleader1');
  await page.goto('/teams/create');
  await page.fill('#team_create_name', teamName);
  await page.getByRole('button', { name: 'Create team' }).click();
  await expect(page.locator('h1')).toContainText(teamName);
  const teamId = page.url().match(/\/teams\/(\d+)\/show/)![1];
  const userHref = await page.locator('table.roster tbody th.roster__player a').first().getAttribute('href');
  const userId = userHref!.match(/\/users\/(\d+)\/show/)![1];

  const places = [
    [`/teams/${teamId}/show`, 'table.roster tbody tr:first-child th .avatar'],
    ['/users', `table tbody tr:has(a[href="/users/${userId}/show"]) .avatar`],
  ] as const;

  try {
    // No picture: the initial in the 36 x 36 disc.
    for (const [path, selector] of places) {
      await page.goto(path);
      // Fails within the expect timeout, so the cleanup below still runs.
      await expect(page.locator(selector)).toHaveCount(1);
      const initial = await pictureBox(page, selector);
      expect(initial.box.startsWith('36x36'), `${path}: ${initial.box}`).toBe(true);
      expect(initial.text).toBe('T');
    }

    // Upload a picture: it stands alone in the same box.
    await setPlayerPicture(browser, userId, PIXEL_PNG);

    for (const [path, selector] of places) {
      await page.unrouteAll({ behavior: 'ignoreErrors' });
      const first = (await page.goto(path))!;
      await page.evaluate(() => document.fonts.ready);
      const loaded = await pictureBox(page, selector);
      expect(loaded.box.startsWith('36x36'), `${path}: ${loaded.box}`).toBe(true);
      expect(await page.locator(selector).evaluate((el) => el.tagName)).toBe('IMG');
      expect(await pictureLoaded(page, selector), path).toBe(true);

      await gotoSamePageWithout(page, first, '**/uploads/avatars/**');
      await page.evaluate(() => document.fonts.ready);
      expect(await pictureBox(page, selector), path).toEqual(loaded);
      expect(await pictureLoaded(page, selector), path).toBe(false);
    }
  } finally {
    // Leave the persona as it was, even after a failure: no picture, no team.
    await page.unrouteAll({ behavior: 'ignoreErrors' });
    await setPlayerPicture(browser, userId, null);
    await page.goto(`/teams/${teamId}/delete`);
    // The token cookie's script loads late; a post without it is refused.
    await page.waitForLoadState('networkidle');
    await page.getByRole('button', { name: 'Delete' }).click();
    await expect(page).toHaveURL(/\/teams$/);
    await expect(page.locator('table tbody td a', { hasText: teamName })).toHaveCount(0);
  }
});

// After removing a member, the team page says so in a status line under its
// head (docs/domain/teams.md). The line must be on the page, empty, before the
// notice arrives: a live region added together with its text is often not
// read out. player2 is on the new team for a moment and gets the removal
// message; deleting the team at the end leaves it teamless in any case.
test('Removing a member fills the status line under the team head', async ({ page, browser }) => {
  const teamName = `E2E Remove ${Date.now()}`;
  await loginAs(page, 'teamleader1');
  await page.goto('/teams/create');
  await page.fill('#team_create_name', teamName);
  await page.waitForLoadState('networkidle');
  await page.getByRole('button', { name: 'Create team' }).click();
  await expect(page.locator('h1')).toContainText(teamName);
  const teamId = page.url().match(/\/teams\/(\d+)\/show/)![1];

  let release = (): void => {};
  try {
    const member = await browser.newContext();
    try {
      const memberPage = await member.newPage();
      await loginAs(memberPage, 'player2');
      await memberPage.goto(`/teams/${teamId}/join`);
      await memberPage.waitForLoadState('networkidle');
      await memberPage.getByRole('button', { name: 'Confirm join' }).click();
      await expect(memberPage.locator('h1')).toContainText(teamName);
    } finally {
      await member.close();
    }

    // Hold the notice until the empty frame has been looked at.
    const held = new Promise<void>((resolve) => { release = resolve; });
    let caught = false;
    await page.route((url) => url.pathname === `/teams/${teamId}/member-removed-notice`, async (route) => {
      caught = true;
      await held;
      await route.continue();
    });

    // Removing lives on the Edit page. The join goes through the worker, so
    // the page may need a reload before player2 is listed.
    const removeLink = page.getByRole('link', { name: 'Remove player2 from team' });
    await expect(async () => {
      await page.goto(`/teams/${teamId}/edit`);
      await expect(removeLink).toBeVisible({ timeout: 1000 });
    }).toPass();
    const player2Id = (await removeLink.getAttribute('href'))!.match(/\/members\/(\d+)\/remove/)![1];
    await removeLink.click();
    await page.waitForLoadState('networkidle');
    await page.getByRole('button', { name: 'Remove from team' }).click();
    await expect(page).toHaveURL(new RegExp(`/teams/${teamId}/show\\?removed=${player2Id}$`));

    await expect.poll(() => caught, 'the notice request is held').toBe(true);
    const status = page.locator('turbo-frame#member-removed');
    await expect(status).toHaveAttribute('role', 'status');
    await expect(status).toHaveText('');
    release();

    await expect(status).toContainText(`player2 was removed from ${teamName}`);
    await expect(status).toContainText('We sent player2 a private message in your name. Removed by mistake? Invite them again.');
    await expect(status.getByRole('link', { name: 'private message' })).toHaveAttribute('href', /\/messages\/\d+\/show$/);
  } finally {
    release();
    await page.unrouteAll({ behavior: 'ignoreErrors' });
    const cleanup = await page.context().newPage();
    await cleanup.goto(`/teams/${teamId}/delete`);
    await cleanup.waitForLoadState('networkidle');
    await cleanup.getByRole('button', { name: 'Delete' }).click();
    await expect(cleanup).toHaveURL(/\/teams$/);
    await cleanup.close();
  }
});
