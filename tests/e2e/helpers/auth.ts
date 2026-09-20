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

  // The authenticator redirects to home on success; the layout's greeting is
  // the visible proof that the session now belongs to the requested persona
  // (unknown personas fail with 403 and never reach this assertion).
  await expect(page.locator('.nav__user')).toContainText(`Hello ${persona}!`);
}
