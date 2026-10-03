import { test, expect } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The server tracker is admin territory: this spec proves an admin can add a
// server through the GUI and remove it again — and that plain users never see
// those controls (the list renders without action buttons for them).
test('An admin can add a server and delete it again', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.goto('/servers/add');

  await expect(page.locator('.card__title')).toContainText('Add server');

  const serverName = `E2E Server ${Date.now()}`;
  await page.fill('#server_edit_name', serverName);
  await page.fill('#server_edit_owner', 'E2E suite');
  await page.fill('#server_edit_host', 'e2e.example.org');
  await page.fill('#server_edit_port', '5154');
  await page.getByRole('button', { name: 'Add server' }).click();

  // Adding redirects to the server list; the new row is visible.
  const row = page.locator('table tbody tr').filter({ hasText: serverName });
  await expect(row).toBeVisible();

  // Cleanup through the same GUI the admins use.
  const deleteHref = await row.locator('a[href*="/delete"]').first().getAttribute('href');
  expect(deleteHref, 'the admin row must offer a delete link').toBeTruthy();
  await page.goto(deleteHref ?? '/');
  await page.getByRole('button', { name: 'Delete server' }).click();
  await expect(page.locator('table tbody tr').filter({ hasText: serverName })).toHaveCount(0);
});

test('A plain player never sees server admin controls', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/servers');

  // Read-only view: the action column (edit/delete links) must not exist for
  // non-admins, and the add button is not offered either.
  await expect(page.locator('a[href="/servers/add"]')).toHaveCount(0);
  await expect(page.locator('td[data-label="Actions"]')).toHaveCount(0);
});
