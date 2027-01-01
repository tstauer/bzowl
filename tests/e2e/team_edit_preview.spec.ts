import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The Edit page's preview follows the typing (design/daylight README "Team
// edit: the preview follows the typing"). Nothing here is saved: the tests
// type and look, they never press Save.

const openEdit = async (page: Page): Promise<void> => {
    await loginAs(page, 'admin1');
    await page.goto('/teams');
    // Not a click: the debug toolbar of the dev environment can lie over the row.
    const show = await page.getByRole('link', { name: 'Captain Team', exact: true }).first().getAttribute('href');
    expect(show).toMatch(/\/teams\/\d+\/show$/);
    await page.goto(show!.replace(/\/show$/, '/edit'));
};

const preview = (page: Page) => page.locator('section.preview');
const description = (page: Page) => page.getByRole('textbox', { name: /About the team/ });

test('the preview shows the text as the team page will, and follows the typing', async ({ page }) => {
    await openEdit(page);
    await expect(preview(page)).toBeVisible();

    await description(page).fill('**Summer cup** winners\n\n# Practice');
    await expect(preview(page).locator('.preview__body:not([hidden]) strong')).toHaveText('Summer cup');
    await expect(preview(page).locator('.preview__body:not([hidden]) h3')).toHaveText('Practice');

    await description(page).fill('');
    await expect(preview(page).locator('.preview__body:not([hidden])')).toHaveText('Empty, so the team page shows no description.');
});

test('a picture is named instead of shown, and the note fits at 320 px', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await openEdit(page);
    await description(page).fill('Hello ![Our crest](https://i.imgur.example/a-long-name-without-a-break-in-it.png)');

    const note = preview(page).locator('.preview-blocked');
    await expect(note).toHaveText(/^Picture not shown: “Our crest” from i\.imgur\.example\. Pictures are removed when you save;/);
    await expect(preview(page).locator('img')).toHaveCount(0);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);

    await description(page).fill('Hello');
    await expect(note).toHaveCount(0);
});

test('a failed preview says so and loads again on "Try again"', async ({ page }) => {
    await openEdit(page);
    await expect(preview(page).locator('.preview__body:not([hidden])')).toBeVisible();

    await page.route('**/description-preview', (route) => route.abort());
    await description(page).fill('Wednesdays on Practice');
    const failed = preview(page).locator('.failed-line');
    await expect(failed).toBeVisible();
    await expect(failed).toContainText('Could not load the preview.');
    // In the box of the text, as the only one.
    await expect(preview(page).locator('.preview__body:visible')).toHaveCount(1);
    await expect(preview(page).locator('.preview__body:not([hidden]) .failed-line')).toBeVisible();

    await page.unroute('**/description-preview');
    await failed.getByRole('button', { name: 'Try again: the preview' }).click();
    await expect(failed).toBeHidden();
    await expect(preview(page).locator('.preview__body:not([hidden])')).toHaveText('Wednesdays on Practice');
});

test('a preview answered by a redirect (the session ran out) shows the failed line, not that page', async ({ page }) => {
    await openEdit(page);
    await expect(preview(page).locator('.preview__body:not([hidden])')).toBeVisible();

    await page.route('**/description-preview', (route) => route.fulfill({ status: 302, headers: { location: '/teams' } }));
    await description(page).fill('After the session');
    await expect(preview(page).locator('.failed-line')).toBeVisible();
    await expect(preview(page).locator('[data-description-preview-target="body"]')).toBeEmpty();
});

test('without JavaScript there is no preview box', async ({ browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false });
    const page = await context.newPage();
    try {
        await openEdit(page);
        await expect(preview(page)).toBeHidden();
    } finally {
        await context.close();
    }
});

// Beside the text on wide screens, below it on phones (design/daylight README
// "Team edit": "with a preview beside it on wide screens and below it on phones").
for (const [width, beside] of [[1280, true], [375, false]] as const) {
    test(`at ${width} px the preview stands ${beside ? 'beside' : 'below'} the text`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 });
        await openEdit(page);
        await expect(preview(page)).toBeVisible();

        const text = (await description(page).boundingBox())!;
        const box = (await preview(page).boundingBox())!;
        if (beside) {
            expect(box.x, 'to the right of the text').toBeGreaterThanOrEqual(text.x + text.width);
            expect(Math.abs(box.y - text.y), 'at the same height').toBeLessThan(40);
        } else {
            expect(box.y, 'under the text').toBeGreaterThan(text.y + text.height);
        }
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    });
}
