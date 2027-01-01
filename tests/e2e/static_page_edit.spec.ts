import { test, expect, type Browser, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// Admins write the league's own texts (docs/domain/static-pages.md). One page
// per browser, one test after the other: they save, and put the text back.

test.describe.configure({ mode: 'serial' });

const pageOf = (browserName: string): string => (browserName === 'webkit' ? 'FAQ' : 'Rules');
const field = (page: Page) => page.getByRole('textbox', { name: /^(Your text|Text)/ });
const preview = (page: Page) => page.getByRole('region', { name: 'Preview' });

const openEdit = async (page: Page, name: string): Promise<void> => {
    await page.goto(`/pages/edit/${name}/`);
    // A page with a text of the old website would lose it here.
    test.skip(await page.getByRole('heading', { name: 'Old text' }).isVisible(), 'this page still has its old text');
};
const save = async (page: Page, name: string, text: string): Promise<void> => {
    await openEdit(page, name);
    await field(page).fill(text);
    await page.getByRole('button', { name: 'Save changes' }).click();
    await expect(page).toHaveURL(`/${name}/`);
};
const signedIn = async (browser: Browser): Promise<Page> => {
    const page = await (await browser.newContext()).newPage();
    await loginAs(page, 'admin1');

    return page;
};

let before = '';
test.beforeAll(async ({ browser, browserName }) => {
    const page = await signedIn(browser);
    await page.goto(`/pages/edit/${pageOf(browserName)}/`);
    before = await field(page).inputValue();
    await page.context().close();
});
test.afterAll(async ({ browser, browserName }) => {
    const page = await signedIn(browser);
    await page.goto(`/pages/edit/${pageOf(browserName)}/`);
    if (!(await page.getByRole('heading', { name: 'Old text' }).isVisible())) {
        await save(page, pageOf(browserName), before);
    }
    await page.context().close();
});

test('the preview follows the typing and keeps its focus and scroll position', async ({ page, browserName }) => {
    await loginAs(page, 'admin1');
    await openEdit(page, pageOf(browserName));
    const text = `# All teams\n\nSee the [bans](/bans).\n\n${'A match counts when both teams agreed on it.\n\n'.repeat(60)}`;
    await field(page).fill(text);
    await expect(preview(page).getByRole('heading', { name: 'All teams' })).toBeVisible();
    await expect(preview(page).getByRole('link', { name: 'bans' })).toHaveAttribute('target', '_blank');

    await preview(page).focus();
    await page.keyboard.press('End');
    await expect.poll(() => preview(page).evaluate((box) => box.scrollTop + box.clientHeight >= box.scrollHeight - 1)).toBe(true);
    const position = await preview(page).evaluate((box) => box.scrollTop);

    // As a change typed just before the reader moved on to the preview.
    await field(page).evaluate((area: HTMLTextAreaElement, value) => {
        area.value = value;
        area.dispatchEvent(new Event('input', { bubbles: true }));
    }, text.replace('# All teams', '# Our teams'));
    await expect(preview(page).getByRole('heading', { name: 'Our teams' })).toBeAttached();
    await expect(preview(page)).toBeFocused();
    expect(position).toBeGreaterThan(100);
    expect(await preview(page).evaluate((box) => box.scrollTop)).toBe(position);
});

test('the second of two admins sees the other text first, then replaces it', async ({ browser, browserName }) => {
    const name = pageOf(browserName);
    const [first, second] = [await signedIn(browser), await signedIn(browser)];
    await save(first, name, `Be kind.\n\nBe fair. ${Date.now()}`);
    await openEdit(second, name);
    await save(first, name, 'Be kind.\n\nBe quick.');

    await field(second).fill('Be kind.\n\nBe brave.');
    await second.getByRole('button', { name: 'Save changes' }).click();

    await expect(second.getByText('Your text is not saved yet')).toBeVisible();
    await expect(second.locator('.alert--error')).toBeFocused();
    await expect(field(second)).toHaveValue('Be kind.\n\nBe brave.');
    await expect(second.locator('.text-edit__changes dd').first()).toHaveText('Be quick.');
    await expect(second.getByRole('textbox', { name: 'Their whole text' })).toHaveValue('Be kind.\n\nBe quick.');

    await second.getByRole('button', { name: 'Replace their text' }).click();
    await expect(second).toHaveURL(`/${name}/`);
    await expect(second.locator('main .league-text')).toHaveText(/Be brave\./);
    await Promise.all([first.context().close(), second.context().close()]);
});

// Safari restores a typed text on Back; beside a fresh version number it would
// pass for a change of the newest text.
test('Back never pairs an old text with a new version', async ({ browser, browserName }) => {
    const name = pageOf(browserName);
    const [first, second] = [await signedIn(browser), await signedIn(browser)];
    await save(first, name, `Be kind. ${Date.now()}`);
    await openEdit(second, name);
    await field(second).fill('Typed before Back.');
    await second.evaluate(() => { location.href = '/news'; });
    await expect(second).toHaveURL(/\/news$/);
    await save(first, name, 'Be quick.');

    await second.goBack();
    await expect(field(second)).toBeVisible();
    const typed = await field(second).inputValue();
    await second.getByRole('button', { name: 'Save changes' }).click();

    // Back shows the page as it was, with its old number, or loads it new, with the new text.
    if (typed === 'Be quick.') {
        await expect(second).toHaveURL(`/${name}/`);
    } else {
        await expect(second.getByText('Your text is not saved yet')).toBeVisible();
    }
    await openEdit(first, name);
    await expect(field(first)).toHaveValue('Be quick.');
    await Promise.all([first.context().close(), second.context().close()]);
});

test('a wide table and a long address stay in their box at 320 px', async ({ page, browserName }) => {
    const name = pageOf(browserName);
    await loginAs(page, 'admin1');
    const cells = (cell: string) => `|${' a_long_cell_text |'.replace('a_long_cell_text', cell).repeat(9)}`;
    await save(page, name, `${cells('Points_for_a_win')}\n${cells('---')}\n${cells('4')}\n\nhttps://example.org/${'a-long-address-'.repeat(12)}`);
    await page.setViewportSize({ width: 320, height: 700 });

    for (const [address, box] of [[`/${name}/`, page.getByRole('region', { name })], [`/pages/edit/${name}/`, preview(page)]] as const) {
        await page.goto(address);
        await expect(box.locator('table')).toBeVisible();
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(320);
        await box.focus();
        // Pressed again when it was lost: a busy WebKit takes a moment to know the box scrolls.
        await expect.poll(async () => {
            await page.keyboard.press('ArrowRight');

            return box.evaluate((el) => el.scrollLeft);
        }).toBeGreaterThan(0);
    }
});

// Without room between the columns a row read "Corwin Ltd9". Nothing is saved here.
test('the columns of a table in a text stand apart, each under its heading', async ({ page, browserName }) => {
    await loginAs(page, 'admin1');
    await openEdit(page, pageOf(browserName));
    await field(page).fill('| Team | Points |\n|---|---|\n| Corwin Ltd | 9 |\n| Pagac, Kuhlman and Swift | 12 |');
    const table = preview(page).locator('table');
    await expect(table).toContainText('Corwin Ltd');

    for (const theme of ['daylight', 'skyblue', 'dark', '6x7']) {
        const seen = await table.evaluate((of: HTMLTableElement, chosen) => {
            document.documentElement.dataset.theme = chosen;
            const words = (cell: Element): DOMRect => { const range = document.createRange(); range.selectNodeContents(cell); return range.getBoundingClientRect(); };
            const [names, points] = [0, 1].map((column) => [...of.rows].map((row) => words(row.cells[column])));
            return {
                gap: Math.min(...points.map((box) => box.left)) - Math.max(...names.map((box) => box.right)),
                starts: [names, points].map((column) => new Set(column.map((box) => Math.round(box.left))).size),
                edge: names[0].left - of.parentElement!.getBoundingClientRect().left - parseFloat(getComputedStyle(of.parentElement!).paddingLeft),
                lines: [...of.rows].map((row) => getComputedStyle(row.cells[0]).borderBottomWidth),
            };
        }, theme);
        expect.soft(seen.gap, theme).toBeGreaterThanOrEqual(15);
        expect.soft(seen.starts, theme).toEqual([1, 1]);
        expect.soft(seen.edge, `${theme}: in line with the text`).toBeLessThanOrEqual(2);
        expect.soft(seen.lines, theme).toEqual(['1px', '1px', '0px']);
    }
});

test('a table keeps the alignment its writer chose', async ({ page, browserName }) => {
    await loginAs(page, 'admin1');
    await openEdit(page, pageOf(browserName));
    await field(page).fill('<table><thead><tr><th>Team</th><th align="right">Points</th></tr></thead><tbody><tr><td>Corwin Ltd</td><td align="right">9</td></tr><tr valign="bottom"><td align="center">one</td><td>two</td></tr><tr align="right"><th>three</th><td>four</td></tr></tbody></table>\n\n| Map | Won |\n|---|---:|\n| hix | 4 |');
    const cells = preview(page).locator('th, td');
    await expect(cells).toHaveText(['Team', 'Points', 'Corwin Ltd', '9', 'one', 'two', 'three', 'four', 'Map', 'Won', 'hix', '4']);
    expect(await cells.evaluateAll((all) => all.map((cell) => ((style) => `${style.textAlign} ${style.verticalAlign}`)(getComputedStyle(cell)).replace('-webkit-', ''))))
        .toEqual(['start top', 'right top', 'start top', 'right top', 'center bottom', 'start bottom', 'right top', 'right top', 'start top', 'right top', 'start top', 'right top']);
});

test('the white box of the preview fills its frame on tablets', async ({ page, browserName }) => {
    await page.context().addCookies([{ name: 'theme', value: 'daylight', url: 'http://nginx', sameSite: 'Lax' }]);
    await loginAs(page, 'admin1');
    await openEdit(page, pageOf(browserName));
    await field(page).fill('A match counts when both teams agreed on it.');
    await expect(preview(page)).toContainText('both teams');
    for (const width of [820, 1000, 1280]) {
        await page.setViewportSize({ width, height: 900 });
        const [before, after] = await preview(page).evaluate((box) => {
            const [inner, frame] = [box.getBoundingClientRect(), box.parentElement!.getBoundingClientRect()];
            return [Math.round(inner.left - frame.left), Math.round(frame.right - inner.right)];
        });
        expect.soft(after, `${width} px`).toBe(before);
    }
});

test('without JavaScript there is no preview, and the field takes the width', async ({ browser, browserName }) => {
    const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 1280, height: 900 } });
    const page = await context.newPage();
    await loginAs(page, 'admin1');
    await openEdit(page, pageOf(browserName));

    await expect(page.getByRole('heading', { name: 'Preview' })).toBeHidden();
    expect((await page.locator('.text-edit').evaluate((el) => getComputedStyle(el).display))).toBe('block');
    await context.close();
});
