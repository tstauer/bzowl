import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// Daylight's rule "Errors at the field", in the browser: after a refused save the
// summary on top has the focus (Turbo honours autofocus when it shows the
// answer), the field wears the theme's error red, and a group of controls is a
// fieldset that looks like any other field.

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
    await page.getByRole('button', { name: 'Save result' }).click();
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

test('A refused save puts the focus on the summary on top, which links to the field', async ({ page }) => {
    await sendMatchWithANegativeScore(page);

    const summary = page.locator('form[name="match_edit"] .alert--error');
    await expect(summary).toBeFocused();
    await expect(summary.locator('a[href="#match_edit_results_0_score"]')).toHaveCount(1);
});

// A summary link jumps to its field and leaves room above it for the field's
// label (the reference's scroll padding of 5rem), instead of the very top edge.
test('A summary link puts the cursor in its field, with room above for the label', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 500 });
    await sendMatchWithANegativeScore(page);
    // Starting below the field, so the jump has to scroll.
    await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));

    await page.locator('form[name="match_edit"] .alert--error a[href="#match_edit_results_0_score"]').dispatchEvent('click');

    const score = page.locator('#match_edit_results_0_score');
    await expect(score).toBeFocused();
    const top = await score.evaluate((field) => field.getBoundingClientRect().top);
    expect(top).toBeGreaterThanOrEqual(5 * 16 - 1);
});

// On the team edit page the summary is one more item of the form's column: as
// far from the first section as the sections are from each other. A refused
// save stores nothing.
test('The summary on the team edit page keeps the spacing of the column', async ({ page }) => {
    await loginAs(page, 'admin1');
    await page.goto('/teams');
    const links = page.locator('main a[href$="/show"][href*="/teams/"]');
    const [own, other] = [await links.nth(0).getAttribute('href'), await links.nth(1).getAttribute('href')];
    // The other team's name as stored, so the save is always refused.
    await page.goto(other!.replace(/\/show$/, '/edit'));
    const otherName = await page.locator('#team_edit_name').inputValue();
    await page.goto(own!.replace(/\/show$/, '/edit'));
    await page.fill('#team_edit_name', otherName);
    await page.getByRole('button', { name: 'Save', exact: true }).click();

    const summary = page.locator('form[name="team_edit"] .alert--error');
    await expect(summary).toBeFocused();
    const [toSummary, betweenSections] = await summary.evaluate((box) => {
        const sections = [...box.closest('form')!.querySelectorAll(':scope > fieldset.form-section')].map((s) => s.getBoundingClientRect());
        return [sections[0].top - box.getBoundingClientRect().bottom, sections[1].top - sections[0].bottom];
    });
    expect(toSummary).toBeCloseTo(betweenSections, 0);
});

test('A group of controls looks like any other field: no frame, no indent', async ({ page }) => {
    await loginAs(page, 'referee1');
    await page.goto('/matches/create');

    const group = page.locator('fieldset.form-group').filter({ has: page.locator('#match_edit_results_0_teamColor') });
    await expect(group).toHaveCSS('border-top-width', '0px');
    await expect(group).toHaveCSS('padding-left', '0px');
    await expect(group).toHaveCSS('margin-left', '0px');
    const legend = group.locator('legend');
    const label = page.locator('label[for="match_edit_results_0_team"]');
    for (const property of ['padding-left', 'font-size', 'font-weight']) {
        await expect(legend).toHaveCSS(property, await label.evaluate((l, p) => getComputedStyle(l).getPropertyValue(p), property));
    }
    expect((await legend.boundingBox())?.x).toBe((await label.boundingBox())?.x);
});
