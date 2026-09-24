import { test, expect } from '@playwright/test';
import { loginAs } from './helpers/auth';

// Private messages are the league's lifeline when something else breaks: this
// spec pins the full send/read round trip between two fixture personas, so a
// regression here fails the suite instead of silently stranding players.
test('A player can send a private message and the recipient can read it', async ({ page }) => {
  const subject = `E2E test message ${Date.now()}`;
  // Two lines: the body renders typed whitespace via `white-space: pre-wrap`,
  // so the spec pins exactly one rendered break per typed newline - free of
  // template indent around the tag and of the doubled breaks that a `nl2br`
  // regression would add on top of pre-wrap.
  const content = 'Written by the Playwright E2E suite.\nWith a second line rendered as typed.';

  // Sender: compose and send the message.
  await loginAs(page, 'player');
  await page.goto('/messages/create');

  await page.fill('#message_edit_subject', subject);
  await page.fill('#message_edit_content', content);
  await page.selectOption('#message_edit_addressedUsers', { label: 'player2' });
  await page.getByRole('button', { name: 'Create a message' }).click();

  // Sending redirects to the message view page with the fresh content.
  await expect(page.locator('.message-view__subject')).toContainText(subject);
  expect(await page.locator('.message-view__body').innerText()).toBe(content);

  // The sender's copy lives in the Sent folder: the back link says so and
  // actually returns there (it used to dead-end as "Back to Inbox").
  const senderBackLink = page.locator('nav[aria-label="Message controls"] a.btn--secondary');
  await expect(senderBackLink).toHaveText('← Back to Sent');
  await expect(senderBackLink).toHaveAttribute('href', '/messages/folder/outbox');

  // Recipient: the message arrives in the inbox and stays readable end to end.
  await loginAs(page, 'player2');
  await page.goto('/messages');

  const arrivedItem = page.locator('.message-list-item', { hasText: subject });
  await expect(arrivedItem).toBeVisible();

  await arrivedItem.locator('.message-list-item__link').click();
  await expect(page.locator('.message-view__subject')).toContainText(subject);
  await expect(page.locator('.message-view__author')).toContainText('player');
  await expect(page.locator('.message-view__recipient-list')).toContainText('player2');
  expect(await page.locator('.message-view__body').innerText()).toBe(content);

  // Opened from the inbox: the back link returns to the inbox folder view.
  const recipientBackLink = page.locator('nav[aria-label="Message controls"] a.btn--secondary');
  await expect(recipientBackLink).toHaveText('← Back to Inbox');
  await expect(recipientBackLink).toHaveAttribute('href', '/messages/folder/inbox');
});
