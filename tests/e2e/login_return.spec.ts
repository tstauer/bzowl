import { test, expect, type Page } from '@playwright/test';
import { loginAs, untilForumLogin } from './helpers/auth';

// After the login a player is back where they wanted to be
// (src/Security/LoginReturn.php). In every browser, because Turbo tries a link
// on its own first, and which page it names as the one before is the browser's.

// In the header on a phone, in the navigation on a desktop.
const pressLogin = (page: Page) => page.locator('.site-header').getByRole('link', { name: 'Login' }).click();

for (const { label, width } of [{ label: 'phone', width: 320 }, { label: 'desktop', width: 1280 }]) {
    test(`on a ${label}: Log in leads back to the page it was pressed on`, async ({ page }) => {
        await page.setViewportSize({ width, height: 800 });
        await page.goto('/news');
        await page.goto('/users?sort=name');

        await untilForumLogin(page, () => pressLogin(page));
        await loginAs(page, 'player1');

        await expect(page).toHaveURL(/\/users\?sort=name$/);
    });
}

test('a page reached by Turbo counts, not the one loaded before it', async ({ page }) => {
    await page.goto('/news');
    await page.getByRole('link', { name: 'Teams', exact: true }).first().click();
    await expect(page).toHaveURL(/\/teams$/);

    await untilForumLogin(page, () => pressLogin(page));
    await loginAs(page, 'player1');

    await expect(page).toHaveURL(/\/teams$/);
});

test('the link to a message leads to the message after the login', async ({ page, browser }) => {
    await loginAs(page, 'player1');
    await page.goto('/messages');
    const message = (await page.locator('a.message-list-item__link').first().getAttribute('href'))!;

    const signedOut = await (await browser.newContext()).newPage();
    await untilForumLogin(signedOut, () => signedOut.goto(message, { waitUntil: 'commit' }).catch(() => null));
    await loginAs(signedOut, 'player1');

    await expect(signedOut).toHaveURL(new RegExp(`${message}$`));
    await signedOut.context().close();
});
