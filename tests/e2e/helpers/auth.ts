import { expect, type Page } from '@playwright/test';

/**
 * Logs in as one of the fixture personas from DefaultUsersStory using the
 * test-only login route (src/Security/TestLoginAuthenticator.php).
 *
 * The route only exists in the dev and test environments, so pointing the E2E
 * stack at any other deployment simply yields a 404 here — there is no way to
 * misuse this helper against production.
 */
export async function loginAs(page: Page, persona: string): Promise<void> {
  await page.goto(`/login/test/${persona}`);

  // The authenticator redirects to home on success; the account menu's
  // "Signed in as" is the proof that the session now belongs to the requested
  // persona (unknown personas fail with 403 and never reach this assertion).
  // The menu is closed, so the text is checked, not its visibility.
  await expect(page.locator('#account-menu .account-menu__signed')).toHaveText(`Signed in as ${persona}`);
}

/**
 * Does what leads to the forum's login and waits until the browser is on its
 * way there. The tests cannot log in there: loginAs() goes on from here.
 */
export async function untilForumLogin(page: Page, action: () => Promise<unknown>): Promise<void> {
  const leaving = page.waitForRequest((request) => request.isNavigationRequest() && request.url().startsWith('https://my.bzflag.org/'));
  await Promise.all([leaving, action()]);
}
