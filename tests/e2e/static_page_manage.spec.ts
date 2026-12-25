import AxeBuilder from '@axe-core/playwright';
import { test, expect, type Browser, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// Admins add, rename, and delete the league's own pages, and bring an older
// version of a text back (docs/domain/static-pages.md). Each test makes a page
// with an address of its own and deletes it again, also after a failure.

let address: string;
test.beforeEach(({ browserName }) => {
    address = `E2e-${browserName}-${Date.now()}-${Math.floor(Math.random() * 1e6)}`;
});
test.afterEach(async ({ browser }) => {
    const page = await signedIn(browser);
    for (const name of [address, `${address}-new`]) {
        if ((await page.goto(`/pages/delete/${name}/`))?.ok()) {
            await page.getByRole('button', { name: 'Delete page' }).click();
            await expect(page).toHaveURL('/pages');
        }
    }
    await page.context().close();
});

const signedIn = async (browser: Browser): Promise<Page> => {
    const page = await (await browser.newContext()).newPage();
    await loginAs(page, 'admin1');

    return page;
};
const add = async (page: Page, name: string): Promise<void> => {
    await page.goto('/pages/add');
    await page.getByRole('textbox', { name: 'Name' }).fill(name);
    await page.getByRole('textbox', { name: 'Address' }).fill(address);
    await page.getByRole('button', { name: 'Add page' }).click();
    await expect(page).toHaveURL(`/pages/edit/${address}/`);
};
const write = async (page: Page, text: string): Promise<void> => {
    await page.goto(`/pages/edit/${address}/`);
    await page.getByRole('textbox', { name: /^Text/ }).fill(text);
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page).toHaveURL(`/${address}/`);
};
const sideways = (page: Page): Promise<number> => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

test('an admin adds, renames, and deletes a page', async ({ page }) => {
    await loginAs(page, 'admin1');
    await page.goto('/pages');
    await page.getByRole('link', { name: 'Add page' }).click();
    await page.getByRole('textbox', { name: 'Name' }).fill(address);
    await page.getByRole('textbox', { name: 'Address' }).fill('News');
    await page.getByRole('button', { name: 'Add page' }).click();
    await expect(page.getByRole('textbox', { name: 'Address' })).toHaveAccessibleDescription(/“News” is already an address of this website\. Choose another one\./);

    await page.getByRole('textbox', { name: 'Address' }).fill(address);
    await page.getByRole('button', { name: 'Add page' }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Edit ${address}`);
    await page.getByRole('textbox', { name: /^Text/ }).fill('Two maps.');
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.locator('main .league-text')).toHaveText('Two maps.');
    await expect(page.locator('.site-footer').getByRole('link', { name: address })).toBeVisible();

    await page.goto('/pages');
    await page.getByRole('link', { name: `Rename ${address}` }).click();
    await page.getByRole('textbox', { name: 'Name' }).fill(`${address} renamed`);
    await page.getByRole('textbox', { name: 'Address' }).fill(`${address}-new`);
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page).toHaveURL('/pages');
    expect((await page.request.get(`/${address}/`)).status()).toBe(404);

    await page.getByRole('link', { name: `Delete ${address} renamed` }).click();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Delete ${address} renamed?`);
    await page.getByRole('button', { name: 'Delete page' }).click();
    await expect(page).toHaveURL('/pages');
    await expect(page.getByRole('link', { name: new RegExp(address) })).toHaveCount(0);
});

test('an older version opens by keyboard in a new tab, and what was typed stays', async ({ page }) => {
    await loginAs(page, 'admin1');
    await add(page, address);
    await write(page, 'Two maps.');
    await write(page, 'Three maps.');
    await page.goto(`/pages/edit/${address}/`);
    await page.getByRole('textbox', { name: /^Text/ }).fill('Typed before looking.');

    const fold = page.locator('.text-edit__versions summary');
    await expect(fold).toHaveText('Older versions (1)');
    await fold.focus();
    await page.keyboard.press('Enter');
    await page.keyboard.press('Tab');
    await expect(page.locator('.text-edit__versions a')).toBeFocused();
    const [older] = await Promise.all([page.context().waitForEvent('page'), page.keyboard.press('Enter')]);

    await expect(older.getByRole('textbox', { name: 'Older version' })).toHaveValue('Two maps.');
    await expect(older.locator('.text-edit__changes dd')).toHaveText(['Two maps.', 'Three maps.']);
    await expect(older.getByRole('region', { name: 'Preview' })).toHaveText('Two maps.');
    await older.getByRole('button', { name: 'Bring this text back' }).click();
    await expect(older.locator('main .league-text')).toHaveText('Two maps.');

    await expect(page.getByRole('textbox', { name: /^Text/ })).toHaveValue('Typed before looking.');
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page.getByText('Your text is not saved yet')).toBeVisible();
    await expect(page.locator('#beside-title')).toHaveText('Their text');
});

test('a text comes back to an emptied page', async ({ page }) => {
    await loginAs(page, 'admin1');
    await add(page, address);
    await write(page, 'Two maps.');
    await write(page, '');

    await page.goto(`/pages/edit/${address}/?version=1`);
    await expect(page.getByText('The page has no text now.')).toBeVisible();
    await page.getByRole('button', { name: 'Bring this text back' }).click();

    await expect(page.locator('main .league-text')).toHaveText('Two maps.');
});

test('without JavaScript the older versions open below the buttons', async ({ browser, page }) => {
    await loginAs(page, 'admin1');
    await add(page, address);
    await write(page, 'Two maps.');
    await write(page, 'Three maps.');
    const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 1280, height: 900 } });
    const plain = await context.newPage();
    await loginAs(plain, 'admin1');
    await plain.goto(`/pages/edit/${address}/`);

    const fold = plain.locator('.text-edit__versions');
    const [buttons, versions] = [await plain.locator('main .form-actions').boundingBox(), await fold.boundingBox()];
    expect(versions!.y - buttons!.y - buttons!.height).toBeGreaterThanOrEqual(8);
    await fold.locator('summary').click();
    await expect(fold.getByRole('link')).toBeVisible();
    await context.close();
});

test('a long name without a space stays on a phone', async ({ page }) => {
    address = `${address}-${'a'.repeat(100)}`.slice(0, 100);
    await page.setViewportSize({ width: 320, height: 800 });
    await loginAs(page, 'admin1');
    await add(page, 'N'.repeat(100));
    await write(page, 'Two maps.');
    await write(page, 'Three maps.');

    for (const url of ['/pages', `/${address}/`, `/pages/edit/${address}/`, `/pages/edit/${address}/?version=1`, `/pages/rename/${address}/`, `/pages/delete/${address}/`]) {
        await page.goto(url);
        expect(await sideways(page), url).toBeLessThanOrEqual(0);
    }
    await page.goto('/pages');
    expect(await page.locator('.table-wrapper').evaluate((box) => box.scrollWidth - box.clientWidth)).toBeLessThanOrEqual(0);
    for (const action of ['Edit', 'Rename', 'Delete']) {
        const box = await page.getByRole('link', { name: `${action} ${'N'.repeat(100)}` }).boundingBox();
        expect(box!.height, action).toBeGreaterThanOrEqual(44);
        expect(box!.x + box!.width, action).toBeLessThanOrEqual(320);
    }
});

test.describe('in every theme', () => {
    // axe is a page script, which the Content Security Policy would stop.
    test.use({ bypassCSP: true });

    test('the new parts are readable', async ({ page }) => {
        test.slow();
        await loginAs(page, 'admin1');
        await add(page, address);
        await write(page, 'Two maps.');
        await write(page, 'Three maps.');

        const themes = await page.getByRole('combobox', { name: 'Theme' }).locator('option').evaluateAll((options) => options.map((option) => (option as HTMLOptionElement).value));
        expect(themes).toContain('daylight');
        for (const theme of themes) {
            await page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);
            for (const url of [`/pages/edit/${address}/`, `/pages/edit/${address}/?version=1`, `/pages/delete/${address}/`, '/pages/edit']) {
                await page.goto(url);
                if (url === '/pages/edit') {
                    await expect(page.locator('.preview .home-intro__text')).not.toBeEmpty();
                }
                await page.locator('.text-edit__versions summary').evaluateAll((folds) => folds.forEach((fold) => (fold as HTMLElement).click()));
                const { violations } = await new AxeBuilder({ page }).exclude('.sf-toolbar').exclude('.sf-toolbarreset').withRules(['color-contrast']).analyze();
                expect(violations.flatMap((violation) => violation.nodes.map((node) => String(node.target))), `${theme} ${url}`).toEqual([]);
            }
        }
    });
});

test.describe('in Daylight', () => {
    test.use({ storageState: { cookies: [{ name: 'theme', value: 'daylight', domain: 'nginx', path: '/', expires: -1, httpOnly: false, secure: false, sameSite: 'Lax' }], origins: [] } });

    // A heading belongs to what follows it (design/daylight: .league-text).
    test('a heading in the text stands closer to its own part than to the one before', async ({ page }) => {
        await loginAs(page, 'admin1');
        await add(page, address);
        await write(page, '# Teams\n\nTwo to twenty.\n\n# Matches\n\nTwo teams.\n\n## Length\n\n- 20 minutes\n\n### Pause\n\nNone.');
        for (const [width, [h2, h3, h4]] of [[375, [25.5, 20.4, 17]], [1280, [27, 21.6, 18]]] as const) {
            await page.setViewportSize({ width, height: 900 });
            expect(await page.locator('main .league-text').evaluate((text) => [...text.querySelectorAll('h2, h3, h4')].map((heading) => {
                const box = heading.getBoundingClientRect();
                const before = heading.previousElementSibling?.getBoundingClientRect().bottom;
                return [heading.tagName, Math.round(parseFloat(getComputedStyle(heading).fontSize) * 10) / 10, before === undefined ? null : Math.round(box.top - before), Math.round(heading.nextElementSibling!.getBoundingClientRect().top - box.bottom)];
            })), `at ${width} px`).toEqual([['H2', h2, null, 8], ['H2', h2, 24, 8], ['H3', h3, 24, 8], ['H4', h4, 24, 8]]);
        }
    });

    test('the lines under the name of a page are alike', async ({ page }) => {
        await loginAs(page, 'admin1');
        await add(page, address);
        await page.goto('/pages');
        await page.setViewportSize({ width: 375, height: 900 });
        const look = (line: Element): string[] => ((style) => [style.fontSize, style.lineHeight, style.color])(getComputedStyle(line));
        const state = await page.locator('.league-pages__state').first().evaluate(look);
        expect(state).toEqual(await page.locator('.league-pages .row-meta').first().evaluate(look));
        expect(state.slice(0, 2)).toEqual(['14px', '22.4px']);
    });
});
