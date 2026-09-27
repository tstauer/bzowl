import { test, expect } from '@playwright/test';
import { loginAs } from './helpers/auth';

// "Online now" on the player list is fed by a passive heartbeat: while a
// logged-in player's tab is visible, presence_controller.js sends a beacon to
// POST /presence. This pins the full loop — browser beacon, server record,
// the player appearing in the block.
test('A logged-in player sends a presence heartbeat and shows up under "Online now"', async ({ page }) => {
  const heartbeat = page.waitForRequest((request) => request.url().endsWith('/presence') && request.method() === 'POST');
  await loginAs(page, 'player2');
  await heartbeat;

  // The beacon is fire-and-forget: allow the server a moment to record it.
  await expect(async () => {
    await page.goto('/users');
    await expect(page.locator('section.online-players .online-player__name', { hasText: 'player2' })).toBeVisible({ timeout: 1000 });
  }).toPass({ timeout: 10000 });
});

test('Anonymous visitors do not send presence heartbeats', async ({ page }) => {
  const heartbeats: string[] = [];
  page.on('request', (request) => {
    if (request.url().endsWith('/presence')) {
      heartbeats.push(request.url());
    }
  });

  await page.goto('/users');
  await expect(page.locator('section.online-players')).toBeVisible();
  expect(heartbeats).toHaveLength(0);
});
