import { test, expect } from '@playwright/test';

test('Secondary button has correct background color in skyblue theme', async ({ page }) => {
  await page.goto('/');

  // Inject a secondary button and apply the theme to test its computed style
  const backgroundColor = await page.evaluate(() => {
    document.documentElement.setAttribute('data-theme', 'skyblue');
    const btn = document.createElement('button');
    btn.className = 'btn btn--secondary';
    document.body.appendChild(btn);
    return window.getComputedStyle(btn).backgroundColor;
  });

  expect(backgroundColor).toBe('rgb(255, 255, 255)');
});
