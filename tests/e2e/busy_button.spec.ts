import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// While a form is on its way, its button says what is happening (Daylight,
// "A button while its form is on its way", 2026-11-14): after half a second
// the busy word, for everyone; the button stays focusable (aria-disabled),
// keeps its name and its width, and a second press sends nothing.
//
// The answers are faked or held, so nothing is ever deleted or sent.

type Answer = { status: number; location?: string };
type Held = { posts: () => number; release: (answer: Answer) => void };

// A request still held when its test ends went on to the server in WebKit, as
// the page closed, and deleted the message. So it is dropped first.
let dropHeld = (): void => {};
test.afterEach(async ({ page }) => {
  dropHeld();
  dropHeld = () => {};
  await page.unrouteAll({ behavior: 'wait' });
});

// Holds every POST to `path` until release() and counts them.
async function holdPosts(page: Page, path: string): Promise<Held> {
  let posts = 0;
  let answer!: (value: Answer | null) => void;
  const answered = new Promise<Answer | null>((resolve) => {
    answer = resolve;
  });
  dropHeld = () => answer(null);
  await page.route(`**${path}`, async (route) => {
    if (route.request().method() !== 'POST') {
      await route.continue();
      return;
    }
    posts += 1;
    const given = await answered;
    if (!given) {
      await route.abort();
      return;
    }
    await route.fulfill({ status: given.status, headers: given.location ? { location: given.location } : {} });
  });

  return { posts: () => posts, release: answer };
}

// The delete page of the first message in player1's inbox.
async function openMessageDelete(page: Page): Promise<string> {
  await loginAs(page, 'player1');
  await page.goto('/messages');
  const href = await page.locator('main a[href$="/show"]').first().getAttribute('href');
  const path = href!.replace(/\/show$/, '/delete');
  await page.goto(path);

  return path;
}

test('A delayed delete names its button Deleting…, keeps its width and focus, and sends once', async ({ page }) => {
  await page.clock.install();
  const path = await openMessageDelete(page);
  await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1_000));
  const { posts, release } = await holdPosts(page, path);
  const button = page.locator('main button[type="submit"]');
  await page.evaluate(() => document.fonts.ready);
  const width = (await button.boundingBox())!.width;

  await button.focus();
  await page.keyboard.press('Enter');

  // Locked from the press, but the word waits half a second.
  await expect(button).toHaveAttribute('aria-disabled', 'true');
  await expect(button).not.toHaveAttribute('data-busy');
  await page.clock.fastForward(500);

  await expect(button).toHaveAttribute('data-busy', '');
  await expect(button.locator('.btn__busy')).toBeVisible();
  await expect(button.locator('.btn__busy')).toHaveText('Deleting…');
  // The name stays the label; a status line says the word once.
  await expect(button).toHaveAccessibleName('Delete message');
  await expect(page.getByRole('status').filter({ hasText: 'Deleting…' })).toHaveCount(1);
  await expect(button).not.toHaveAttribute('disabled');
  await expect(button).toBeFocused();
  expect((await button.boundingBox())!.width).toBe(width);

  // A second press, by keyboard and by mouse, sends nothing.
  await page.keyboard.press('Enter');
  await button.click({ force: true });

  // Nothing is deleted: the held request ends without a page (WebKit cannot
  // fake a redirect).
  release({ status: 204 });
  await page.clock.fastForward(1_000);
  // Routing a second request would take real time: wait for it before counting.
  await page.waitForTimeout(500);
  expect(posts()).toBe(1);
});

// The message form: a form with fields, sent with a held or failed answer.
async function openMessageForm(page: Page): Promise<void> {
  await loginAs(page, 'player1');
  await page.goto('/messages/create');
  await page.fill('#message_edit_subject', 'E2E busy button, never sent');
  await page.fill('#message_edit_content', 'Written by the Playwright E2E suite and never sent.');
}

const statusLine = (page: Page) => page.locator('main .send-lines [role="status"]');
const alertLine = (page: Page) => page.locator('main .send-lines [role="alert"]');

test('With reduced motion the button says the word without a spinner', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.clock.install();
  const path = await openMessageDelete(page);
  await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1_000));
  await holdPosts(page, path);
  const button = page.locator('main button[type="submit"]');

  await button.click();
  await page.clock.fastForward(500);

  await expect(button.locator('.btn__busy')).toHaveText('Deleting…');
  await expect(button.locator('.btn__busy')).toBeVisible();
  await expect(button.locator('.spinner')).toBeHidden();
});

test('A spinner turns before the word when motion is allowed', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  await page.clock.install();
  const path = await openMessageDelete(page);
  await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1_000));
  await holdPosts(page, path);
  const button = page.locator('main button[type="submit"]');

  await button.click();
  await page.clock.fastForward(500);

  await expect(button.locator('.btn__busy .spinner')).toBeVisible();
});

test('Turbo’s progress bar stays hidden while a form is on its way', async ({ page }) => {
  await page.clock.install();
  const path = await openMessageDelete(page);
  await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1_000));
  await holdPosts(page, path);

  await page.locator('main button[type="submit"]').click();
  await page.clock.fastForward(600);

  // Turbo shows its bar after half a second; it is there, but not seen. Its
  // width starts at 0, so the style itself is checked.
  await expect(page.locator('.turbo-progress-bar')).toHaveCount(1);
  await expect(page.locator('.turbo-progress-bar')).toHaveCSS('visibility', 'hidden');

  // The page gives up after 30 seconds, but the request goes on: a bar that
  // grows then would contradict the alert.
  await page.clock.fastForward(30_000);
  await expect(alertLine(page)).not.toHaveText('');
  await expect(page.locator('.turbo-progress-bar')).toHaveCount(1);
  await expect(page.locator('.turbo-progress-bar')).toHaveCSS('visibility', 'hidden');
});

test('After 8 seconds a quiet line says the website is still being waited for', async ({ page }) => {
  await page.clock.install();
  const path = await openMessageDelete(page);
  await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1_000));
  await holdPosts(page, path);
  const button = page.locator('main button[type="submit"]');

  await button.click();
  await page.clock.fastForward(7_999);
  await expect(statusLine(page)).toHaveText('Deleting…');

  await page.clock.fastForward(1);
  await expect(statusLine(page)).toHaveText('Still waiting for the website’s answer…');
  await expect(statusLine(page)).toBeVisible();
  await expect(button).toHaveAttribute('data-busy', '');
  await expect(alertLine(page)).toHaveText('');
});

test('With no answer after 30 seconds the button is free again and an alert says to check', async ({ page }) => {
  await page.clock.install();
  const path = await openMessageDelete(page);
  await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1_000));
  const { posts } = await holdPosts(page, path);
  const button = page.locator('main button[type="submit"]');

  await button.focus();
  await page.keyboard.press('Enter');
  await page.clock.fastForward(29_999);
  await expect(button).toHaveAttribute('aria-disabled', 'true');

  await page.clock.fastForward(1);
  await expect(button).not.toHaveAttribute('aria-disabled');
  await expect(button).not.toHaveAttribute('data-busy');
  await expect(button.locator('.btn__label')).toBeVisible();
  // A form without fields does not speak of what was entered.
  await expect(alertLine(page)).toHaveText(
    'No answer from the website. It may still have worked, so check before you try again.',
  );
  await expect(alertLine(page).locator('svg')).toHaveAttribute('aria-hidden', 'true');
  await expect(statusLine(page)).toHaveText('');
  await expect(button).toBeFocused();
  expect(posts()).toBe(1);
});

test('When the request fails the button is free at once and the alert keeps what was typed', async ({ page }) => {
  await openMessageForm(page);
  await page.route('**/messages/create', async (route) => {
    if (route.request().method() === 'POST') {
      await route.abort('internetdisconnected');
    } else {
      await route.continue();
    }
  });
  const send = page.getByRole('button', { name: 'Send' });

  await send.focus();
  await page.keyboard.press('Enter');

  // The page cannot tell no connection from a website out of reach, and the
  // form may have arrived before the connection broke: it says only that no
  // answer came (docs/design/daylight.md "Lazy parts", the user, 2026-11-27).
  await expect(alertLine(page)).toHaveText(
    'No answer from the website. It may still have worked, so check before you try again. '
    + 'Everything you entered is still here.',
  );
  await expect(alertLine(page)).not.toContainText(/connection|online/i);
  await expect(send).not.toHaveAttribute('aria-disabled');
  await expect(send).toBeFocused();
  await expect(page.locator('#message_edit_subject')).toHaveValue('E2E busy button, never sent');
});

// A search stores nothing, so nothing warns against sending it again (the user,
// 2027-01-01).
for (const [list, field] of [['/users', '#player-q'], ['/matches', '#match-team']] as const) {
  test(`A search on ${list} without an answer only asks to try again, and the next press finds`, async ({ page }) => {
    await loginAs(page, 'player1');
    await page.goto(list);
    await page.locator('.search-fold__toggle').click();
    await page.locator(field).fill('a');
    const isSearch = (url: URL): boolean => url.pathname === list && url.search !== '';
    let asked = 0;
    await page.route(isSearch, async (route) => {
      asked += 1;
      await route.abort('internetdisconnected');
    });
    const form = page.getByRole('search');
    const search = form.getByRole('button', { name: 'Search' });

    await search.click();

    await expect(form.getByRole('alert')).toHaveText('No answer from the website. Try again.');
    expect(asked).toBe(1);
    await expect(page.locator(field)).toHaveValue('a');

    await page.unroute(isSearch);
    await search.click();
    await expect(page).toHaveURL(isSearch);
    await expect(page.getByRole('search').getByRole('alert')).toHaveText('');
  });
}

test('A new press takes away the warning under another button', async ({ page }) => {
  const path = await openMessageDelete(page);
  await page.route(`**${path}`, (route) => (route.request().method() === 'POST' ? route.abort('internetdisconnected') : route.continue()));
  // A page with two forms, as the e-mail settings have.
  const form = page.locator('main form').first();
  await form.evaluate((el) => el.after(el.cloneNode(true)));
  const buttons = page.locator('main form button[type="submit"]');
  const warnings = page.locator('main form [role="alert"]');
  await expect(buttons).toHaveCount(2);

  await buttons.nth(0).click();
  await expect(warnings.nth(0)).toContainText('No answer from the website.');
  await buttons.nth(1).click();
  await expect(warnings.nth(1)).toContainText('No answer from the website.');
  await expect(warnings.nth(0)).toHaveText('');
});

// The sentence that warns against pressing again stood below the screen's edge,
// on phones behind the tab bar.
for (const [name, width, height] of [['a phone', 390, 844], ['a desktop', 1280, 800]] as const) {
  test(`After a failed send the alert is on the screen of ${name}`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await openMessageForm(page);
    await page.route('**/messages/create', (route) => (route.request().method() === 'POST' ? route.abort('internetdisconnected') : route.continue()));
    const send = page.getByRole('button', { name: 'Send' });
    const bar = page.locator('.nav');
    const floor = (): Promise<number> => bar.evaluate((nav) => {
      const box = nav.getBoundingClientRect();
      return getComputedStyle(nav).position === 'fixed' && box.top > 0 ? box.top : window.innerHeight;
    });
    // The button ends 16 px above the bar or the window's edge.
    const edge = await floor();
    await send.evaluate((button, end) => window.scrollBy({ top: button.getBoundingClientRect().bottom - end + 16, behavior: 'instant' }), edge);
    const button = (await send.boundingBox())!;
    expect(Math.abs(button.y + button.height - (edge - 16))).toBeLessThan(2);

    await send.click();

    await expect(alertLine(page)).toContainText('No answer from the website.');
    await expect.poll(async () => {
      const line = (await alertLine(page).boundingBox())!;
      return line.y + line.height;
    }).toBeLessThanOrEqual(edge);
    await expect(send).toBeFocused();
  });
}

test('While one form is on its way no other form on the page is sent', async ({ page }) => {
  const path = await openMessageDelete(page);
  const { posts } = await holdPosts(page, path);
  let others = 0;
  await page.route('**/e2e-other-form', async (route) => {
    others += 1;
    await route.fulfill({ status: 204 });
  });
  // A second form, as Decline stands beside Accept.
  await page.evaluate(() => {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = '/e2e-other-form';
    form.innerHTML = '<button type="submit" id="other">Other</button>';
    document.querySelector('main')!.append(form);
  });

  await page.locator('main button[type="submit"]').first().click();
  await expect(page.locator('main button[type="submit"]').first()).toHaveAttribute('aria-disabled', 'true');
  await page.locator('#other').click();
  await page.locator('#other').evaluate((button) => (button as HTMLButtonElement).form!.requestSubmit());

  // Routing a request takes real time: wait for one before counting none.
  await page.waitForTimeout(500);
  expect(others).toBe(0);
  expect(posts()).toBe(1);
});

test('Leaving after a failure and coming back with Back shows neither lock nor line', async ({ page }) => {
  await page.clock.install();
  const path = await openMessageDelete(page);
  await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1_000));
  await holdPosts(page, path);
  const button = page.locator('main button[type="submit"]');
  await button.click();
  await page.clock.fastForward(30_000);
  await expect(alertLine(page)).not.toHaveText('');

  // Turbo keeps a copy of the page it leaves and shows that copy on Back.
  await page.clock.resume();
  await page.getByRole('link', { name: 'Cancel' }).click();
  await expect(page).toHaveURL(/\/show$/);
  await page.goBack();

  await expect(page).toHaveURL(/\/delete$/);
  await expect(button).not.toHaveAttribute('data-busy');
  await expect(button).not.toHaveAttribute('aria-disabled');
  await expect(statusLine(page)).toHaveText('');
  await expect(alertLine(page)).toHaveText('');
  await expect(page.locator('html')).not.toHaveAttribute('data-submitting');
});

// Invite stands in the page head beside Edit, in a form of its own: its line
// takes a row of its own there and wraps, also on the narrowest phone.
for (const width of [320, 1280]) {
  test(`A failure line in the page head stays inside the page at ${width} px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 800 });
    await loginAs(page, 'player1');
    const { results } = await (await page.request.get('/autocomplete/recipient?query=player2')).json();
    const player2Id = results.options[0].value.replace('player:', '');
    await loginAs(page, 'captain1');
    // "Invite to team" asks first; its "Send invitation" is the busy button.
    await page.goto(`/users/${player2Id}/invite`);
    await page.route('**/invite', (route) => route.request().method() === 'POST' ? route.abort('internetdisconnected') : route.continue());

    await page.getByRole('button', { name: 'Send invitation' }).click();

    const line = alertLine(page);
    await expect(line).toContainText('No answer from the website.');
    const box = (await line.boundingBox())!;
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(width);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
  });
}

test('A link pressed while a form is on its way still leads away and frees the page', async ({ page }) => {
  const path = await openMessageDelete(page);
  await holdPosts(page, path);
  await page.locator('main button[type="submit"]').click();
  await expect(page.locator('html')).toHaveAttribute('data-submitting', '');

  await page.getByRole('link', { name: 'Cancel' }).click();

  await expect(page).toHaveURL(/\/show$/);
  await expect(page.locator('html')).not.toHaveAttribute('data-submitting');
});

test('A page the browser brings back from its back-forward cache shows neither lock nor line', async ({ page }) => {
  await page.clock.install();
  const path = await openMessageDelete(page);
  await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1_000));
  await holdPosts(page, path);
  const button = page.locator('main button[type="submit"]');
  await button.click();
  await page.clock.fastForward(8_000);
  await expect(statusLine(page)).not.toHaveText('');

  // Playwright's Chromium runs without that cache, so the event is sent by hand.
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));

  await expect(button).not.toHaveAttribute('aria-disabled');
  await expect(button).not.toHaveAttribute('data-busy');
  await expect(statusLine(page)).toHaveText('');
  await expect(page.locator('html')).not.toHaveAttribute('data-submitting');
});
