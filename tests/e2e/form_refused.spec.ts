import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// Daylight's rule "Refused as a whole", in the browser: a form refused for no
// field's sake comes back with the summary on top, and the summary has the
// focus where the page shows it, after a Turbo answer (Turbo focuses the
// [autofocus] element, then scrolls to the top) and after a plain page load.

const REFUSED = 'Nothing was saved: this form had expired. Everything you entered is still here, so send the form again.';

const useTheme = (page: Page, theme: string): Promise<void> =>
    page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);

// A filled-in match whose one-time key is gone, as in a tab opened before the
// key existed: refused as a whole, so nothing is saved.
async function sendMatchWithoutItsKey(page: Page): Promise<void> {
    await loginAs(page, 'referee1');
    await page.goto('/matches/create');
    // The first two teams, after "Choose a team" and "No league team".
    await page.selectOption('#match_edit_results_0_team', { index: 2 });
    await page.selectOption('#match_edit_results_1_team', { index: 3 });
    await page.fill('#match_edit_results_0_score', '2');
    await page.fill('#match_edit_results_1_score', '1');
    await page.locator('input[name="match_edit[submissionKey]"]').evaluate((key) => key.remove());
    await page.getByRole('button', { name: 'Save result' }).click();
}

async function expectTheSummaryInViewWithTheFocus(page: Page): Promise<void> {
    const summary = page.locator('form[name="match_edit"] .alert--error');
    await expect(summary).toContainText('1 problem needs your attention');
    await expect(summary).toContainText(REFUSED);
    await expect(summary).toBeFocused();
    await expect(summary).toBeInViewport();
}

test('A form refused as a whole puts the summary on top, in view and focused', async ({ page }) => {
    await sendMatchWithoutItsKey(page);

    await expectTheSummaryInViewWithTheFocus(page);
    // What was entered stays: both teams are still chosen.
    for (const [row, index] of [[0, 2], [1, 3]]) {
        expect(await page.locator(`#match_edit_results_${row}_team`).evaluate((team: HTMLSelectElement) => team.selectedIndex)).toBe(index);
    }
});

test('Sending the refused form again stores the match', async ({ page }) => {
    await sendMatchWithoutItsKey(page);
    await expect(page.locator('.alert--error')).toBeVisible();

    await page.getByRole('button', { name: 'Save result' }).click();

    await expect(page).toHaveURL(/\/matches\/\d+\/show$/);

    // The stored match goes again, so the demo data stays as it was: each run
    // would otherwise add one, and the home page's "Latest results" would show
    // only these. Referees may not delete matches, so an admin removes it.
    const matchId = page.url().match(/\/matches\/(\d+)\/show$/)![1];
    await loginAs(page, 'admin1');
    await page.goto(`/matches/${matchId}/delete`);
    await page.getByRole('button', { name: 'Delete' }).click();
    await expect(page).toHaveURL(/\/matches\?_hash=/);
    expect((await page.request.get(`/matches/${matchId}/show`)).status()).toBe(404);
});

test('A confirmation page refused by the origin check says the same', async ({ page }) => {
    await loginAs(page, 'admin1');
    await page.goto('/matches');
    const show = await page.locator('a[href^="/matches/"][href$="/show"]').first().getAttribute('href');
    await page.goto(show!.replace(/show$/, 'delete'));
    // Too short to be a token of this website: the origin check refuses it.
    await page.locator('input[name="match_delete[_token]"]').evaluate((token: HTMLInputElement) => { token.value = 'x'; });
    await page.getByRole('button', { name: /delete/i }).click();

    const summary = page.locator('form[name="match_delete"] .alert--error');
    await expect(summary).toContainText(REFUSED);
    await expect(summary).toBeFocused();
});

// The summary stands below "What happens" on this page: Turbo focuses it, then
// scrolls to the top, and the page looked as if nothing had happened.
for (const [width, height] of [[360, 740], [390, 844], [1280, 640]]) {
    test(`A summary far down the page is shown after the answer (${width} × ${height})`, async ({ page }) => {
        await page.setViewportSize({ width, height });
        await loginAs(page, 'admin1');
        await page.goto('/users');
        const show = await page.getByRole('link', { name: 'player2', exact: true }).first().getAttribute('href');
        await page.goto(show!.replace(/show$/, 'ban'));
        // No reason: refused, so nobody is banned.
        await page.getByRole('button', { name: 'Ban player' }).click();

        const summary = page.locator('form[name="user_ban"] .alert--error');
        await expect(summary).toContainText('Give a reason.');
        await expect(summary).toBeFocused();
        const floor = await page.locator('.nav').evaluate((nav) => {
            const box = nav.getBoundingClientRect();
            return getComputedStyle(nav).position === 'fixed' && box.top > 0 ? box.top : window.innerHeight;
        });
        await expect.poll(async () => {
            const box = (await summary.boundingBox())!;
            return box.y >= 0 && box.y + box.height <= floor;
        }).toBe(true);
    });
}

// The browser keeps a copy of the page with its summary, which must not move the next one.
test.describe('After a refused form was left', () => {
    const refusedBan = async (page: Page) => {
        await page.setViewportSize({ width: 390, height: 600 });
        await loginAs(page, 'admin1');
        await page.goto('/users');
        await page.goto((await page.getByRole('link', { name: 'player2', exact: true }).first().getAttribute('href'))!);
        await page.getByRole('link', { name: 'Ban player' }).click();
        await page.getByRole('button', { name: 'Ban player' }).click();
        await expect(page.locator('form[name="user_ban"] .alert--error')).toBeFocused();
        await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(50);
    };

    test('Back leaves the page where it was', async ({ page }) => {
        await refusedBan(page);
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.waitForTimeout(200);
        await page.locator('.breadcrumb__link', { hasText: 'player2' }).click();
        await expect(page).toHaveURL(/\/show$/);
        await page.goBack();
        await expect(page.locator('form[name="user_ban"] .alert--error')).toBeAttached();
        await page.waitForTimeout(300);
        expect(await page.evaluate(() => window.scrollY)).toBe(0);
    });

    test('a new form starts at its top', async ({ page }) => {
        await refusedBan(page);
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.locator('.breadcrumb__link', { hasText: 'player2' }).click();
        await expect(page).toHaveURL(/\/show$/);
        await page.getByRole('link', { name: 'Ban player' }).click();
        await expect(page.locator('form[name="user_ban"]')).toBeVisible();
        await expect(page.locator('.alert--error')).toHaveCount(0);
        await page.waitForTimeout(300);
        expect(await page.evaluate(() => window.scrollY)).toBe(0);
    });
});

test.describe('Without JavaScript', () => {
    test.use({ javaScriptEnabled: false });

    test('the browser itself focuses the summary after the refused send', async ({ page }) => {
        await sendMatchWithoutItsKey(page);

        await expectTheSummaryInViewWithTheFocus(page);
    });
});

test.describe('320 px wide', () => {
    test.use({ viewport: { width: 320, height: 640 } });

    test('the summary fits and the page does not scroll sideways', async ({ page }) => {
        await sendMatchWithoutItsKey(page);

        await expectTheSummaryInViewWithTheFocus(page);
        const by = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
        expect(by).toBeLessThanOrEqual(0);
    });
});

// The error pages use "alert" for their own boxes: only the summary's modifier is red.
test('The not-found box keeps its own look', async ({ page }) => {
    await useTheme(page, 'daylight');
    // The error preview shows the page visitors get; the dev stack would show its debug page.
    await page.goto('/_error/404');

    const box = page.locator('.alert-info');
    await expect(box).toBeVisible();
    await expect(box).not.toHaveCSS('background-color', 'rgb(253, 232, 232)');
    await expect(box).not.toHaveCSS('display', 'flex');
});

// The summary's tint and its red title per theme (contrast in the theme files).
const looks: Record<string, { background: string; title: string; border: string }> = {
    daylight: { background: 'rgb(253, 232, 232)', title: 'rgb(180, 35, 35)', border: 'rgb(243, 185, 185)' },
    dark: { background: 'rgb(59, 31, 34)', title: 'rgb(248, 113, 113)', border: 'rgb(248, 113, 113)' },
};

for (const [theme, look] of Object.entries(looks)) {
    test(`The summary wears the theme's error tint (${theme})`, async ({ page }) => {
        await useTheme(page, theme);
        await sendMatchWithoutItsKey(page);

        const summary = page.locator('.alert--error');
        await expect(summary).toHaveCSS('background-color', look.background);
        await expect(summary).toHaveCSS('border-top-color', look.border);
        await expect(summary.locator('.alert__title')).toHaveCSS('color', look.title);
    });
}
