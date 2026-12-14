import { test, expect, type Page } from '@playwright/test';
import { loginAs, untilForumLogin } from './helpers/auth';

// E-mail for private messages, from the account menu to the link in the
// mailbox and back (docs/domain/messaging.md). The development website hands
// its e-mails to Mailpit (compose.yml), which answers on its own address.
const MAILPIT = 'http://mailer:8025/api/v1';

// Nobody else changes these personas, and each has a run of their own.
const RUNS = [
    { label: 'phone', width: 320, persona: 'viewer1' },
    { label: 'desktop', width: 1280, persona: 'viewer2' },
];

const press = (page: Page, name: string) => page.getByRole('button', { name, exact: true }).click();

/** Whatever an interrupted run left behind. */
async function startWithoutAddress(page: Page): Promise<void> {
    await page.goto('/email-notifications');
    if (await page.getByRole('button', { name: 'Turn off e-mails' }).isVisible()) {
        await press(page, 'Turn off e-mails');
        await expect(page.getByText('E-mails are off')).toBeVisible();
    }
    if (await page.getByRole('button', { name: 'Remove address' }).isVisible()) {
        await press(page, 'Remove address');
        await expect(page.getByText('Address removed')).toBeVisible();
    }
}

async function confirmationLink(page: Page, address: string): Promise<string> {
    let id = '';
    await expect.poll(async () => {
        const found = await (await page.request.get(`${MAILPIT}/search`, { params: { query: `to:${address}` } })).json();
        id = found.messages[0]?.ID ?? '';
        return found.messages.map((message: { Subject: string }) => message.Subject);
    }).toEqual(['Confirm your e-mail address for BZOWL']);
    const { Text } = await (await page.request.get(`${MAILPIT}/message/${id}`)).json();
    const link = new URL(Text.match(/http\S+\/email-notifications\/confirm\S+/)[0]);
    return link.pathname + link.search;
}

for (const { label, width, persona } of RUNS) {
    test(`on a ${label}: enter an address, confirm it, turn e-mails off, remove the address`, async ({ page, browser }) => {
        await page.setViewportSize({ width, height: 800 });
        await loginAs(page, persona);
        await startWithoutAddress(page);

        await page.goto('/news');
        await page.getByRole('button', { name: `${persona}, your account` }).click();
        await page.locator('#account-menu').getByRole('link', { name: 'E-mail notifications' }).click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('E-mail notifications');

        // The title names the box, the text below describes it, and both can be pressed.
        const team = page.getByRole('checkbox', { name: 'Messages to your team', exact: true });
        await expect(team).toBeChecked();
        await expect(team).toHaveAccessibleDescription('Sent to everyone in your team.');
        await page.getByText('Sent to everyone in your team.').click();
        await expect(team).not.toBeChecked();

        const address = `${persona}-${Date.now()}@example.org`;
        await page.getByLabel('E-mail address').fill(address);
        await press(page, 'Send confirmation link');
        await expect(page.getByText('Not on yet: confirm your address')).toBeVisible();
        const link = await confirmationLink(page, address);

        // Opened on a device where nobody is logged in: the login leads back here.
        const phone = await (await browser.newContext()).newPage();
        await phone.goto(link);
        await expect(phone.getByText(`Log in as ${persona} to confirm.`)).toBeVisible();
        await untilForumLogin(phone, () => phone.locator('main').getByRole('link', { name: 'Login' }).click());
        await phone.goto(`/login/test/${persona}`);
        await expect(phone.getByRole('button', { name: 'Confirm and turn on e-mails' })).toBeVisible();
        await press(phone, 'Confirm and turn on e-mails');
        await expect(phone.getByText('E-mails are on')).toBeVisible();
        await phone.context().close();

        await page.reload();
        await expect(page.getByText(`E-mails go to ${address}.`)).toBeVisible();
        await expect(team).not.toBeChecked();
        await team.check();
        await press(page, 'Save');
        await expect(page.getByText('Saved', { exact: true })).toBeVisible();
        await expect(team).toBeChecked();

        await press(page, 'Turn off e-mails');
        await expect(page.getByText('E-mails are off')).toBeVisible();
        await press(page, 'Remove address');
        await expect(page.getByText('Address removed')).toBeVisible();
        await expect(page.getByLabel('E-mail address')).toHaveValue('');
    });
}

test('a refused form puts the focus on the summary, whose links lead to the fields', async ({ page }) => {
    await loginAs(page, 'player1');
    await page.goto('/email-notifications');
    await page.getByLabel('E-mail address').fill('player1@example');
    for (const kind of ['Messages to you', 'Messages to your team', 'Automatic messages']) {
        await page.getByRole('checkbox', { name: kind, exact: true }).uncheck();
    }

    await press(page, 'Send confirmation link');

    await expect(page.locator('#email_start_errors')).toBeFocused();
    await page.getByRole('link', { name: /^E-mail me about:/ }).click();
    await expect(page.getByRole('checkbox', { name: 'Messages to you', exact: true })).toBeFocused();
    await page.getByRole('link', { name: /^E-mail address:/ }).click();
    await expect(page.getByLabel('E-mail address')).toBeFocused();
});
