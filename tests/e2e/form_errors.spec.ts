import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// Daylight's rule "Errors at the field", in the browser: after a refused save the
// first field with an error has the focus (Turbo honours autofocus when it shows
// the answer), the field wears the theme's error red, and a group of controls is
// a fieldset that looks like any other field.

const useTheme = (page: Page, theme: string): Promise<void> =>
    page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);

// Daylight's signal red; Dark uses its error text red, which reaches 4.98:1 on
// its card (the fallback red reached only 2.85:1).
const errorRed: Record<string, string> = { daylight: 'rgb(196, 43, 43)', dark: 'rgb(248, 113, 113)' };

// A match whose first team scored -1: refused, so nothing is saved.
async function sendMatchWithANegativeScore(page: Page): Promise<void> {
    await loginAs(page, 'referee1');
    await page.goto('/matches/create');
    await page.fill('#match_edit_results_0_score', '-1');
    // The browser would stop the number itself; the server's answer is under test.
    await page.locator('form[name="match_edit"]').evaluate((form: HTMLFormElement) => { form.noValidate = true; });
    await page.getByRole('button', { name: 'Create Match' }).click();
    await expect(page.locator('#match_edit_results_0_score_error1')).toBeVisible();
}

for (const theme of Object.keys(errorRed)) {
    test(`A field with an error is framed in the theme's error red (${theme})`, async ({ page }) => {
        await useTheme(page, theme);
        await sendMatchWithANegativeScore(page);

        const score = page.locator('#match_edit_results_0_score');
        await expect(score).toHaveAttribute('aria-invalid', 'true');
        await expect(score).toHaveCSS('border-top-color', errorRed[theme]);
    });
}

test('A refused save puts the cursor in the first field with an error', async ({ page }) => {
    await sendMatchWithANegativeScore(page);

    await expect(page.locator('#match_edit_results_0_score')).toBeFocused();
});

test('A group of controls looks like any other field: no frame, no indent', async ({ page }) => {
    await loginAs(page, 'referee1');
    await page.goto('/matches/create');

    const group = page.locator('fieldset.form-group').filter({ has: page.locator('#match_edit_type') });
    await expect(group).toHaveCSS('border-top-width', '0px');
    await expect(group).toHaveCSS('padding-left', '0px');
    await expect(group).toHaveCSS('margin-left', '0px');
    const legend = group.locator('legend');
    await expect(legend).toHaveCSS('padding-left', '0px');
    const legendBox = await legend.boundingBox();
    const fieldBox = await page.locator('#match_edit_timestamp').boundingBox();
    expect(legendBox?.x).toBe(fieldBox?.x);
});
