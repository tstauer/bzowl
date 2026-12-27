import { test, expect } from '@playwright/test';

// The error pages say what happened and what to do next. The preview answers
// with the page visitors get, not the dev stack's debug page.
const PAGES = {
  401: ['Login needed', 'Log in to see this page.'],
  403: ['Access denied', 'Your account is not allowed to do this. If you think it should be, tell an admin.'],
  404: ['Page not found', 'There is no page at this address. It may have been removed, or the address has a typo.'],
  500: ['An error occurred', 'Oopsy daisy, we crashed. Try again in a few minutes. If it happens again, tell an admin what you did just before.'],
};

for (const [status, [heading, text]] of Object.entries(PAGES)) {
  test(`the ${status} page says what happened and what to do`, async ({ page }) => {
    await page.goto(`/_error/${status}`);
    await expect(page.locator('h1')).toHaveText(heading);
    await expect(page).toHaveTitle(`${heading} · BZOWL`);
    await expect(page.locator('main .alert')).toHaveText(text);
    await expect(page.locator('main').getByRole('link')).toHaveText('Return to Home');
  });
}
