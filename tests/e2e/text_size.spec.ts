import { test, expect } from '@playwright/test';

// On its side, an iPhone enlarges the paragraphs it finds long, and leaves the
// text beside them. No test browser does so: the test asks for the rule.
test('a phone on its side leaves the size of the text alone', async ({ page, browserName }) => {
  test.skip(browserName !== 'chromium', 'only Chromium reports the rule');
  await page.goto('/teams');
  expect(await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('text-size-adjust'))).toBe('100%');
});
