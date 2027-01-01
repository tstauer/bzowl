import { test, expect, type Locator, type Page } from '@playwright/test';

// Sorting the team page's match list (assets/controllers/sortable_list_controller.js,
// templates/components/sort_headings.html.twig; Daylight: "Match list: while it
// sorts"). At the tap, the heading, aria-sort, and the line above the table
// show the new order, with a spinner beside the arrow; the rows stay until the
// sorted list replaces them. Then focus is back on the tapped heading and a
// status line names the order once.
//
// Captain Team's late entry (src/Story/DemoDataStory.php) is its newest entry
// but one of its earliest matches played, so the rows visibly change order.

const openCaptainTeam = async (page: Page): Promise<void> => {
    await page.goto('/teams');
    await page.getByRole('link', { name: 'Captain Team', exact: true }).first().click();
    await page.waitForURL(/\/teams\/\d+\/show$/);
};

// League Team plays in the random league (src/Story/DemoDataStory.php), so it
// has matches for several pages.
const openLeagueTeam = async (page: Page): Promise<void> => {
    await page.goto('/teams');
    await page.getByRole('link', { name: 'League Team', exact: true }).first().click();
    await page.waitForURL(/\/teams\/\d+\/show$/);
    await expect(page.getByRole('navigation', { name: 'Pages of matches' })).toBeVisible();
};

const frame = (page: Page): Locator => page.locator('turbo-frame#team-matches');
const heading = (page: Page, column: 'no' | 'played'): Locator => frame(page).locator(`th[data-column="${column}"]`);
// One icon, turned by the order (aria-sort).
const expectArrow = async (page: Page, column: 'no' | 'played', points: 'up' | 'down'): Promise<void> => {
    await expect(frame(page).locator('.sort-link__icon')).toHaveCount(1);
    const icon = heading(page, column).locator('.sort-link__icon');
    await expect(icon).toBeVisible();
    await expect(icon).toHaveCSS('rotate', points === 'up' ? '180deg' : 'none');
    const beside = await icon.evaluate((svg) => {
        const label = document.createRange();
        label.selectNodeContents(svg.parentElement!.firstChild!);
        const [word, arrow] = [label.getBoundingClientRect(), svg.getBoundingClientRect()];
        return { gap: Math.round(arrow.left - word.right), off: Math.abs(arrow.top + arrow.height / 2 - word.top - word.height / 2) };
    });
    expect(beside.gap, 'right after the word').toBe(3);
    expect(beside.off, 'on its line').toBeLessThanOrEqual(1.5);
};
const tap = (page: Page, column: 'no' | 'played'): Promise<void> => heading(page, column).getByRole('link').click();
const numbers = (page: Page): Promise<string[]> => frame(page).locator('tbody td.team-matches__no').allTextContents();
const caption = (page: Page): Locator => frame(page).locator('caption');
const statusLine = (page: Page): Locator => page.locator('[data-controller~="sortable-list"] > [role="status"]');
const spinner = (page: Page): Locator => frame(page).locator('.spinner');

// Waits for a list on its way. Turbo puts it in over three animation frames,
// and the status line names it one frame later. Under machine load WebKit can
// leave most of a second between frames while timers run on, on top of the
// server's answer, so these waits get 20 s instead of the 5 s default.
const arrived = expect.configure({ timeout: 20_000 });

// Two taps on one heading, pauseMs apart, as quick mouse clicks on the same
// spot (a locator click waits for the element, which under load can take
// longer than the pause). Returns the time between the two clicks as the page
// saw them: the rule counts that time.
const tapTwice = async (page: Page, column: 'no' | 'played', pauseMs: number): Promise<number> => {
    // The head's lazy frames may still move the list down when they arrive.
    await page.waitForLoadState('networkidle');
    await page.evaluate((selector) => {
        const taps: { time: number; hit: boolean }[] = [];
        document.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target : null;
            taps.push({ time: event.timeStamp, hit: target?.closest(selector) !== null });
        }, true);
        Object.assign(window, { sortTaps: taps });
    }, `turbo-frame#team-matches th[data-column="${column}"] a`);
    const link = heading(page, column).getByRole('link');
    // The mouse does not scroll: bring the heading into view first.
    await link.scrollIntoViewIfNeeded();
    const box = await link.boundingBox();
    expect(box).not.toBeNull();
    const x = box!.x + box!.width / 2;
    const y = box!.y + box!.height / 2;
    await page.mouse.click(x, y);
    await page.waitForTimeout(pauseMs);
    await page.mouse.click(x, y);
    const taps = await page.evaluate(() => (window as unknown as { sortTaps: { time: number; hit: boolean }[] }).sortTaps);
    expect(taps.map((tap) => tap.hit), 'both clicks landed on the heading').toEqual([true, true]);
    return taps[1].time - taps[0].time;
};

// The orders the frame asked for, in the order it asked.
const frameRequests = (page: Page): string[] => {
    const sorts: string[] = [];
    page.on('request', (request) => {
        if (request.headers()['turbo-frame'] === 'team-matches') {
            sorts.push(new URL(request.url()).searchParams.get('sort') ?? '');
        }
    });
    return sorts;
};

// Holds back the frame's answer for one order until release() is called.
const holdAnswer = async (page: Page, sort: string): Promise<() => void> => {
    let release!: () => void;
    const released = new Promise<void>((resolve) => {
        release = resolve;
    });
    await page.route((url) => url.pathname.endsWith('/show') && url.searchParams.get('sort') === sort, async (route) => {
        const response = await route.fetch();
        await released;
        // The page may have cancelled the request meanwhile.
        await route.fulfill({ response }).catch(() => undefined);
    });
    return release;
};

test.describe('sorting the match list', () => {
    test('a tap shows the new order at once, keeps the rows, then names the order', async ({ page }) => {
        await openCaptainTeam(page);
        const before = await numbers(page);
        const release = await holdAnswer(page, 'played-desc');

        await tap(page, 'played');

        await expect(heading(page, 'played')).toHaveAttribute('aria-sort', 'descending');
        await expect(heading(page, 'no')).not.toHaveAttribute('aria-sort');
        await expectArrow(page, 'played', 'down');
        await expect(heading(page, 'no')).toHaveText('No.');
        await expect(caption(page)).toHaveText(/^Most recently played first\./);
        await expect(heading(page, 'played').locator('.spinner')).toBeVisible();
        expect(await numbers(page)).toEqual(before);
        await expect(statusLine(page)).toHaveText('');

        release();

        await arrived(statusLine(page)).toHaveText('Sorted: most recently played first.');
        await expect(spinner(page)).toHaveCount(0);
        await expect(heading(page, 'played').getByRole('link')).toBeFocused();
        // Focus came back for the keyboard; a mouse tap shows no ring.
        expect(await heading(page, 'played').getByRole('link').evaluate((link) => link.matches(':focus-visible'))).toBe(false);
        expect(await numbers(page)).not.toEqual(before);
        await expectArrow(page, 'played', 'down');
        await expect(page).toHaveURL(/[?&]sort=played-desc$/);
    });

    test('two taps 200 ms apart count as one', async ({ page }) => {
        await openCaptainTeam(page);
        const requests = frameRequests(page);
        const release = await holdAnswer(page, 'played-desc');

        const gap = await tapTwice(page, 'played', 200);
        release();

        expect(gap, 'the second tap came within half a second').toBeLessThan(500);

        await arrived(statusLine(page)).toHaveText('Sorted: most recently played first.');
        await expect(heading(page, 'played')).toHaveAttribute('aria-sort', 'descending');
        expect(requests).toEqual(['played-desc']);
    });

    test('two taps 800 ms apart turn the order round', async ({ page }) => {
        await openCaptainTeam(page);

        expect(await tapTwice(page, 'played', 800)).toBeGreaterThanOrEqual(500);

        await arrived(statusLine(page)).toHaveText('Sorted: earliest played first.');
        await expect(heading(page, 'played')).toHaveAttribute('aria-sort', 'ascending');
        await expectArrow(page, 'played', 'up');
        await expect(frame(page).locator('table')).toHaveAttribute('data-order', 'played-asc');
        await expect(page).toHaveURL(/[?&]sort=played-asc$/);
    });

    test('a late answer to an earlier tap never wins over the last tap', async ({ page }) => {
        await openCaptainTeam(page);
        const releaseFirst = await holdAnswer(page, 'played-desc');

        expect(await tapTwice(page, 'played', 800)).toBeGreaterThanOrEqual(500);
        await arrived(frame(page).locator('table')).toHaveAttribute('data-order', 'played-asc');
        const sorted = await numbers(page);

        // The answer to the first tap arrives only now.
        releaseFirst();
        await page.waitForTimeout(500);

        await expect(frame(page).locator('table')).toHaveAttribute('data-order', 'played-asc');
        expect(await numbers(page)).toEqual(sorted);
        await expect(heading(page, 'played')).toHaveAttribute('aria-sort', 'ascending');
        await expect(caption(page)).toHaveText(/^Earliest played first\./);
        await arrived(statusLine(page)).toHaveText('Sorted: earliest played first.');
        await expect(page).toHaveURL(/[?&]sort=played-asc$/);
    });

    test('an earlier list shown while the last tap loads does not undo the tap', async ({ page }) => {
        // Turbo cancels an earlier request, but not a list it is already
        // putting in: here the first list is held right before it is shown.
        await openCaptainTeam(page);
        const before = await numbers(page);
        await frame(page).evaluate((element) => {
            element.addEventListener('turbo:before-frame-render', (event) => {
                event.preventDefault();
                Object.assign(window, { showFirstList: (event as CustomEvent<{ resume: () => void }>).detail.resume });
            }, { once: true });
        });
        const releaseSecond = await holdAnswer(page, 'played-asc');

        await tap(page, 'played');
        await expect.poll(() => page.evaluate(() => 'showFirstList' in window)).toBe(true);
        await page.waitForTimeout(600);
        await tap(page, 'played');
        await page.evaluate(() => (window as unknown as { showFirstList: () => void }).showFirstList());

        // The earlier list is not put in: the rows stay until the last tap's list.
        await page.waitForTimeout(300);
        await expect(frame(page).locator('table')).toHaveAttribute('data-order', 'no-desc');
        expect(await numbers(page)).toEqual(before);
        await expect(heading(page, 'played')).toHaveAttribute('aria-sort', 'ascending');
        await expectArrow(page, 'played', 'up');
        await expect(caption(page)).toHaveText(/^Earliest played first\./);
        await expect(heading(page, 'played').locator('.spinner')).toBeVisible();
        await expect(statusLine(page)).toHaveText('');

        releaseSecond();

        await arrived(frame(page).locator('table')).toHaveAttribute('data-order', 'played-asc');
        await arrived(statusLine(page)).toHaveText('Sorted: earliest played first.');
        await expect(spinner(page)).toHaveCount(0);
        await expect(heading(page, 'played').getByRole('link')).toBeFocused();
    });

    test('a page link tapped while a sorted list loads wins, and its page is announced', async ({ page }) => {
        await openLeagueTeam(page);
        const before = await numbers(page);
        await holdAnswer(page, 'played-desc');

        await tap(page, 'played');
        await expect(heading(page, 'played')).toHaveAttribute('aria-sort', 'descending');
        await frame(page).getByRole('link', { name: 'Next' }).click();

        await page.waitForURL(/[?&]page=2/);
        await arrived(frame(page).locator('table')).toHaveAttribute('data-order', 'no-desc');
        await expect(heading(page, 'no')).toHaveAttribute('aria-sort', 'descending');
        await expect(spinner(page)).toHaveCount(0);
        expect(await numbers(page)).not.toEqual(before);
        await expect(statusLine(page)).toHaveText(/^Matches 11 to 20 of \d+$/);
    });

    // The frame replaced the link: without this the focus was gone and nothing said that other rows are here.
    test('Enter on a page link names the rows that came and keeps the focus at the list', async ({ page }) => {
        await openLeagueTeam(page);
        const next = frame(page).getByRole('link', { name: 'Next' });
        await next.focus();
        await page.keyboard.press('Enter');

        await page.waitForURL(/[?&]page=2/);
        await arrived(statusLine(page)).toHaveText(/^Matches 11 to 20 of \d+$/);
        await expect(caption(page)).toBeFocused();
        await expect(heading(page, 'no'), 'the new rows start on the screen').toBeInViewport();
        // Outside the caption the table's frame would cut the line off.
        await expect(caption(page)).toHaveCSS('outline-offset', '-2px');
        await page.keyboard.press('Tab');
        await expect(heading(page, 'no').getByRole('link')).toBeFocused();
    });

    test('a tap on the other heading right after counts', async ({ page }) => {
        await openCaptainTeam(page);
        const requests = frameRequests(page);

        await tap(page, 'played');
        await page.waitForTimeout(200);
        await tap(page, 'no');

        await arrived(statusLine(page)).toHaveText('Sorted: newest entry first.');
        await expect(heading(page, 'no')).toHaveAttribute('aria-sort', 'descending');
        await expect(frame(page).locator('table')).toHaveAttribute('data-order', 'no-desc');
        expect(requests).toEqual(['played-desc', 'no-desc']);
        await expect(page).toHaveURL(/[?&]sort=no-desc$/);
    });

    test('a server error turns the heading back and keeps the page', async ({ page }) => {
        await openCaptainTeam(page);
        const before = await numbers(page);
        await page.route((url) => url.searchParams.get('sort') === 'played-desc', (route) => route.fulfill({
            status: 500, contentType: 'text/html', body: '<!doctype html><title>Error</title><p>Server error</p>',
        }));

        await tap(page, 'played');

        await expect(heading(page, 'no')).toHaveAttribute('aria-sort', 'descending');
        await expect(heading(page, 'played')).not.toHaveAttribute('aria-sort');
        await expect(caption(page)).toHaveText(/^Newest entry first\./);
        await expect(spinner(page)).toHaveCount(0);
        expect(await numbers(page)).toEqual(before);
        await expect(page.getByRole('heading', { name: /^Recent matches/ })).toBeVisible();
        await expect(statusLine(page)).toHaveText('');
    });

    test('Enter on a heading sorts and keeps the focus there', async ({ page }) => {
        await openCaptainTeam(page);

        await heading(page, 'played').getByRole('link').focus();
        await page.keyboard.press('Enter');

        await arrived(statusLine(page)).toHaveText('Sorted: most recently played first.');
        await expect(heading(page, 'played').getByRole('link')).toBeFocused();
    });

    test('focus moved elsewhere while it sorts stays there', async ({ page }) => {
        await openCaptainTeam(page);
        const release = await holdAnswer(page, 'played-desc');

        await tap(page, 'played');
        const elsewhere = page.locator('.breadcrumb a').first();
        await elsewhere.focus();
        release();

        await arrived(statusLine(page)).toHaveText('Sorted: most recently played first.');
        await expect(elsewhere).toBeFocused();
    });

    test('without a connection the heading goes back to the order of the rows', async ({ page }) => {
        await openCaptainTeam(page);
        const before = await numbers(page);
        await page.route((url) => url.searchParams.get('sort') === 'played-desc', (route) => route.abort('internetdisconnected'));

        await tap(page, 'played');

        await expect(heading(page, 'no')).toHaveAttribute('aria-sort', 'descending');
        await expect(heading(page, 'played')).not.toHaveAttribute('aria-sort');
        await expectArrow(page, 'no', 'down');
        await expect(caption(page)).toHaveText(/^Newest entry first\./);
        await expect(spinner(page)).toHaveCount(0);
        expect(await numbers(page)).toEqual(before);
        await expect(statusLine(page)).toHaveText('');
    });

    test('Back shows the earlier order as it was, without the spinner', async ({ page }) => {
        await openCaptainTeam(page);
        const before = await numbers(page);
        await tap(page, 'played');
        await arrived(statusLine(page)).toHaveText('Sorted: most recently played first.');

        await page.goBack();
        await page.waitForURL(/\/teams\/\d+\/show$/);

        await expect(heading(page, 'no')).toHaveAttribute('aria-sort', 'descending');
        await expect(heading(page, 'played')).not.toHaveAttribute('aria-sort');
        await expect(caption(page)).toHaveText(/^Newest entry first\./);
        await expect(spinner(page)).toHaveCount(0);
        expect(await numbers(page)).toEqual(before);
    });
});

test.describe('sorting with reduced motion', () => {
    test('shows no spinner; the arrow and the line say it', async ({ page }) => {
        // test.use({ reducedMotion }) is no option of the test runner: it
        // would be ignored silently.
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await openCaptainTeam(page);
        const release = await holdAnswer(page, 'played-desc');

        await tap(page, 'played');

        await expect(heading(page, 'played')).toHaveAttribute('aria-sort', 'descending');
        await expect(caption(page)).toHaveText(/^Most recently played first\./);
        expect(await page.evaluate(() => matchMedia('(prefers-reduced-motion: reduce)').matches)).toBe(true);
        await expect(spinner(page)).toHaveCount(1);
        await expect(spinner(page)).toBeHidden();

        release();
        await arrived(statusLine(page)).toHaveText('Sorted: most recently played first.');
    });
});

test.describe('sorting without JavaScript', () => {
    // Tall: the development toolbar stays over the foot of the window here.
    test.use({ javaScriptEnabled: false, viewport: { width: 1280, height: 1600 } });

    test('the heading is a link that loads the sorted page', async ({ page }) => {
        await openCaptainTeam(page);

        await tap(page, 'played');

        await page.waitForURL(/[?&]sort=played-desc$/);
        await expect(heading(page, 'played')).toHaveAttribute('aria-sort', 'descending');
        await expect(caption(page)).toHaveText(/^Most recently played first\./);
    });
});
