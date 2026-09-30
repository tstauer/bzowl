import { expect, type Page } from '@playwright/test';

/**
 * Chooses a player or team in a picker field (docs/design/daylight.md#pickers):
 * types the name into the field with the given label, waits for the server's
 * suggestion, and takes it with Enter, the way a keyboard user would.
 */
export async function pick(page: Page, fieldLabel: string, name: string): Promise<void> {
  const field = page.getByRole('combobox', { name: fieldLabel, exact: true });
  await field.fill(name);

  // The exact name is ranked first and highlighted.
  const active = page.locator('.ts-dropdown .option.active');
  await expect(active.locator('.picker__name')).toHaveText(name);
  await field.press('Enter');

  await expect(chips(page, fieldLabel)).toContainText([name]);
}

/** The chips of the picker with the given label. */
export function chips(page: Page, fieldLabel: string) {
  return page.locator('.form-group', { has: page.getByRole('combobox', { name: fieldLabel, exact: true }) })
    .locator('.ts-control > .item .picker__name');
}
