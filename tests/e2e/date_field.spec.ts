import { test, expect } from '@playwright/test';
import { loginAs } from './helpers/auth';

// An iPhone draws its own date field, which adds its padding to the width and
// runs out of the card. No browser here does, so the test asks for the rule.
test('a date field is drawn like the other fields', async ({ page }) => {
  await loginAs(page, 'referee1');
  await page.goto('/matches/create');
  await expect(page.locator('input[type="datetime-local"]')).toHaveCSS('appearance', 'none');
});
