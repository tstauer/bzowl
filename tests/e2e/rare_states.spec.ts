import { test, expect, type Locator, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// States a page is rarely in: long addresses, empty boxes, refused forms, a
// pointer on a link. What the demo data does not have is put into the page in
// the browser, so nothing is stored.

const ADDRESS = 'https://league.example.org/recordings/20260926-1930-official-TreutelOlson-vs-LefflerStark.rec';

const useTheme = (page: Page, theme: string): Promise<void> =>
    page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);

test.beforeEach(({ page }) => useTheme(page, 'daylight'));

const overflow = (page: Page): Promise<number> =>
    page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

const css = (of: Locator, property: string, pseudo?: string): Promise<string> =>
    of.first().evaluate((el, [name, part]) => getComputedStyle(el, part).getPropertyValue(name!), [property, pseudo] as const);

// From the edge of a box to the text in it, or from text to text.
const textBox = (of: Locator): Promise<{ top: number; bottom: number; left: number; right: number }> =>
    of.first().evaluate((el) => {
        const range = document.createRange();
        range.selectNodeContents(el);
        const { top, bottom, left, right } = range.getBoundingClientRect();
        return { top, bottom, left, right };
    });

const openTeam = async (page: Page, rows: 'some' | 'none'): Promise<void> => {
    await page.goto(rows === 'none' ? '/teams/inactive' : '/teams');
    const row = page.locator('main table tbody tr').filter(rows === 'none' ? { hasText: 'no match yet' } : { hasNotText: 'no match yet' }).first();
    await page.goto((await row.locator('a[href$="/show"]').first().getAttribute('href'))!);
    await expect(page.locator('.team-matches__table')).toHaveCount(rows === 'none' ? 0 : 1);
};

for (const theme of ['daylight', 'skyblue', 'blossom', '6x7']) {
    test(`a long address in the news wraps on a phone (${theme})`, async ({ page }) => {
        await useTheme(page, theme);
        await page.setViewportSize({ width: 320, height: 700 });
        for (const path of ['/', '/news']) {
            await page.goto(path);
            await expect(page.locator('.news-entry__text')).not.toHaveCount(0);
            await page.locator('.news-entry__text').first().evaluate((text, address) => {
                text.innerHTML = `<p>Recordings: <a href="${address}">${address}</a></p><ul><li>${address}</li></ul>`;
            }, ADDRESS);
            expect(await overflow(page), path).toBeLessThanOrEqual(0);
        }
    });
}

test('a long address in a team\'s text wraps in the preview on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 700 });
    await loginAs(page, 'admin1');
    await openTeam(page, 'some');
    await page.goto(page.url().replace(/show$/, 'edit'));
    await page.fill('#team_edit_rawDescription', `Recordings: ${ADDRESS}\n\n- ${ADDRESS}\n\n# ${ADDRESS}`);
    await expect(page.locator('.preview .preview__body li')).toContainText('league.example.org');
    expect(await overflow(page)).toBeLessThanOrEqual(0);
});

test('a long name of a season\'s winner stays in its box on a phone', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 700 });
    await page.goto('/seasons');
    const line = page.locator('.past-seasons__meta').first();
    await line.evaluate((meta) => {
        meta.textContent = 'Winner: TheInternationalBrotherhoodOfFlagCapturingHooligan';
    });
    const box = await page.locator('.past-seasons').first().evaluate((list) => list.getBoundingClientRect().right);
    expect((await textBox(line)).right).toBeLessThanOrEqual(box);
});

test('with nobody online the sentence keeps its distance to the servers', async ({ page }) => {
    await page.goto('/users');
    // The markup of templates/components/online_players.html.twig.
    await page.locator('.online-players').first().evaluate((box) => {
        box.innerHTML = '<p class="online-players__empty">Nobody is online right now.</p><section class="online-group"><h3 class="online-group__title">A server</h3></section>';
    });
    const sentence = await textBox(page.locator('.online-players__empty'));
    const group = await page.locator('.online-group').evaluate((el) => el.getBoundingClientRect().top);
    expect(group - sentence.bottom).toBeGreaterThanOrEqual(16);
});

for (const theme of ['daylight', 'skyblue', 'blossom', '6x7']) {
    test(`the spinner beside "No." leaves the next heading free (${theme})`, async ({ page }) => {
        await useTheme(page, theme);
        await openTeam(page, 'some');
        for (const width of [320, 390, 430, 768, 820, 1280]) {
            await page.setViewportSize({ width, height: 800 });
            // As sortable_list_controller.js puts it there.
            const gap = await page.locator('.team-matches__table thead').evaluate((head) => {
                const link = head.querySelector('.team-matches__no .sort-link')!;
                if (!link.querySelector('.sort-link__icon')) {
                    link.append(head.querySelector('.sort-link__icon')!);
                }
                const spinner = link.querySelector('.spinner') ?? link.appendChild(Object.assign(document.createElement('span'), { className: 'spinner' }));
                const next = [...head.querySelectorAll('th')].slice(1).find((th) => th.getClientRects().length > 0)!;
                const words = document.createRange();
                words.selectNodeContents(next);
                // Its box turns: the width from the style is the ring's.
                const box = spinner.getBoundingClientRect();
                const right = (box.left + box.right) / 2 + parseFloat(getComputedStyle(spinner).width) / 2;
                return words.getBoundingClientRect().left - right;
            });
            expect(gap, `${width} px`).toBeGreaterThanOrEqual(1);
        }
    });
}

test('a team without matches: the empty boxes are alike', async ({ page }) => {
    await loginAs(page, 'admin1');
    await openTeam(page, 'none');
    for (const width of [390, 820, 1100]) {
        await page.setViewportSize({ width, height: 900 });
        const notes = page.locator('.page-section .team-empty, .page-section .team-invitations__none');
        await expect(page.locator('.page-section .team-invitations__none')).toBeVisible();
        const room = await notes.evaluateAll((all) => all.map((note) => {
            const box = note.closest('.card__body')!.getBoundingClientRect();
            const range = document.createRange();
            range.selectNodeContents(note);
            const text = range.getBoundingClientRect();
            return { left: text.left - box.left, top: text.top - box.top, bottom: box.bottom - text.bottom };
        }));
        expect(room.length, 'matches, rating, and invitations at least').toBeGreaterThanOrEqual(3);
        for (const { left, top, bottom } of room) {
            expect(Math.abs(left - room[0].left), `${width} px, left`).toBeLessThan(1);
            expect(top, `${width} px, above`).toBeLessThan(22);
            expect(bottom, `${width} px, below`).toBeLessThan(23);
        }
    }
});

test('the summary in a white box stands as on any form', async ({ page }) => {
    await page.setViewportSize({ width: 768, height: 1000 });
    await loginAs(page, 'admin1');
    await page.goto('/users');
    const show = await page.getByRole('link', { name: 'player2', exact: true }).first().getAttribute('href');
    await page.goto(show!.replace(/show$/, 'ban'));
    await page.getByRole('button', { name: 'Ban player' }).click();
    const summary = page.locator('form[name="user_ban"] .alert--error');
    await expect(summary.locator('p')).not.toHaveCount(0);
    expect(await summary.locator('p').evaluateAll((lines) => lines.map((line) => getComputedStyle(line).marginBottom))).toEqual(['0px', '0px', '0px']);
    const field = await page.locator('form[name="user_ban"] .form-group').first().evaluate((el) => el.getBoundingClientRect().top);
    const box = (await summary.boundingBox())!;
    expect(field - (box.y + box.height)).toBeCloseTo(24, 0);

    // A confirmation page shows one only when the form had expired.
    await page.goto('/matches');
    await page.goto((await page.locator('a[href^="/matches/"][href$="/show"]').first().getAttribute('href'))!.replace(/show$/, 'delete'));
    await page.locator('input[name="match_delete[_token]"]').evaluate((token: HTMLInputElement) => { token.value = 'x'; });
    await page.getByRole('button', { name: /delete/i }).click();
    const refused = page.locator('form[name="match_delete"] .alert--error');
    await expect(refused).toBeVisible();
    const room = await refused.evaluate((alert) => {
        const above = alert.closest('form')!.previousElementSibling!;
        return alert.getBoundingClientRect().top - above.getBoundingClientRect().bottom;
    });
    expect(room).toBeCloseTo(24, 0);
});

test('links in the trail and the footer, and Log in, answer the pointer', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await openTeam(page, 'some');
    const login = page.locator('.nav__user--login');
    await expect(login).toHaveCSS('background-color', 'rgb(255, 140, 36)');
    await login.hover();
    await expect(login).toHaveCSS('background-color', 'rgb(255, 255, 255)');
    await expect(login).toHaveCSS('color', 'rgb(23, 26, 43)');

    // An admin sees the links to the league's pages also while these are empty.
    await loginAs(page, 'admin1');
    await openTeam(page, 'some');
    for (const selector of ['.breadcrumb__link', '.site-footer__pages a', '.site-footer__timezone a']) {
        const link = page.locator(selector).first();
        await expect(link, selector).toHaveCSS('color', 'rgb(45, 62, 201)');
        await link.hover();
        await expect(link, selector).toHaveCSS('color', 'rgb(31, 44, 153)');
    }
});

test('ratings and activity use the mono font, and the ledger has the room of the other tables', async ({ page }) => {
    await page.goto('/users');
    await expect(page.locator('.players-table tbody .col-activity')).not.toHaveCount(0);
    expect(await css(page.locator('.players-table tbody .col-activity'), 'font-family')).toContain('Hyperlegible Mono');
    await loginAs(page, 'captain1');
    await page.goto('/');
    await expect(page.locator('.ledger tbody .ledger__after')).not.toHaveCount(0);
    expect(await css(page.locator('.ledger tbody .ledger__after'), 'font-family')).toContain('Hyperlegible Mono');
    expect(await css(page.locator('.ledger tbody th'), 'padding-inline')).toBe('8px');
});

test('with forced colours a rating change keeps its arrow', async ({ page }) => {
    await page.emulateMedia({ forcedColors: 'active' });
    await page.goto('/matches');
    await page.goto((await page.locator('a[href^="/matches/"][href$="/show"]').first().getAttribute('href'))!);
    const change = page.locator('.rating-cell--up .rating-change').first();
    await expect(change).toBeVisible();
    const [arrow, canvas] = [await css(change, 'background-color', '::before'), await css(page.locator('body'), 'background-color')];
    expect(arrow).not.toBe(canvas);
});
