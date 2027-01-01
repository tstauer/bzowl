import { test, expect, type Page, type Route } from '@playwright/test';
import { loginAs } from './helpers/auth';
import { chips, pick } from './helpers/picker';

// Private messages are the league's lifeline when something else breaks: this
// spec pins the full send/read round trip between two fixture personas, so a
// regression here fails the suite instead of silently stranding players.
test('A player can send a private message and the recipient can read it', async ({ page }) => {
  // The emoji need utf8mb4 in the tables and in DATABASE_URL; without it, sending ends in an error 500.
  const subject = `E2E test message 🦉 ${Date.now()}`;
  // Two lines: the body renders typed whitespace via `white-space: pre-wrap`,
  // so the spec pins exactly one rendered break per typed newline - free of
  // template indent around the tag and of the doubled breaks that a `nl2br`
  // regression would add on top of pre-wrap.
  const content = 'Written by the Playwright E2E suite. 🎉\nWith a second line rendered as typed.';

  // Sender: compose and send the message.
  await loginAs(page, 'player1');
  await page.goto('/messages/create');

  await page.fill('#message_edit_subject', subject);
  await page.fill('#message_edit_content', content);
  await pick(page, 'To', 'player2');
  await page.getByRole('button', { name: 'Send' }).click();

  // Sending redirects to the message view page with the fresh content.
  await expect(page.locator('.message-view__subject')).toContainText(subject);
  expect(await page.locator('.message-view__body').innerText()).toBe(content);

  // The sender's copy lives in the Sent folder: the breadcrumb says so and
  // actually returns there (an earlier back link dead-ended in the inbox).
  const senderBackLink = page.locator('nav.breadcrumb a').last();
  await expect(senderBackLink).toHaveText('Sent');
  await expect(senderBackLink).toHaveAttribute('href', '/messages/folder/outbox');

  // Recipient: the message arrives in the inbox and stays readable end to end.
  await loginAs(page, 'player2');
  await page.goto('/messages');

  const arrivedItem = page.locator('.message-list-item', { hasText: subject });
  await expect(arrivedItem).toBeVisible();

  await arrivedItem.locator('.message-list-item__link').click();
  await expect(page.locator('.message-view__subject')).toContainText(subject);
  await expect(page.locator('.message-view__author')).toContainText('player1');
  await expect(page.locator('.message-view__recipient-list')).toContainText('player2');
  expect(await page.locator('.message-view__body').innerText()).toBe(content);

  // Opened from the inbox: the breadcrumb returns to the inbox folder view.
  const recipientBackLink = page.locator('nav.breadcrumb a').last();
  await expect(recipientBackLink).toHaveText('Inbox');
  await expect(recipientBackLink).toHaveAttribute('href', '/messages/folder/inbox');
});

// Only an unread subject is bold, so unread keeps a sign that needs no colour
// beside bar, tint and "New" (WCAG 1.4.1; the user, 2026-11-12).
test('Only unread subjects are bold in the inbox', async ({ page }) => {
  const subject = `E2E bold message ${Date.now()}`;

  await loginAs(page, 'player1');
  await page.goto('/messages/create');
  await page.fill('#message_edit_subject', subject);
  await page.fill('#message_edit_content', 'Written by the Playwright E2E suite.');
  await pick(page, 'To', 'player2');
  await page.getByRole('button', { name: 'Send' }).click();
  await expect(page.locator('.message-view__subject')).toContainText(subject);

  await loginAs(page, 'player2');
  await page.goto('/messages');
  const item = page.locator('.message-list-item', { hasText: subject });
  const weight = () => item.locator('.message-list-item__subject').evaluate((el) => Number(getComputedStyle(el).fontWeight));
  await expect(item).toHaveClass(/message-list-item--unread/);
  expect(await weight()).toBeGreaterThanOrEqual(700);

  await item.locator('.message-list-item__link').click();
  await expect(page.locator('.message-view__subject')).toContainText(subject);
  await page.goto('/messages');
  await expect(item).not.toHaveClass(/message-list-item--unread/);
  expect(await weight()).toBe(400);
});

// Every message in the list starts with its sender's picture or initial: a
// round 36 px box beside the subject, also at 320 px without sideways scroll
// (design/daylight/README.md "Messages: the sender's picture").
for (const width of [320, 1280]) {
  test(`At ${width} px each message shows its sender in a round 36 px box`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await loginAs(page, 'player1');
    await page.goto('/messages');

    const boxes = await page.locator('.message-list-item__link').evaluateAll((links) => links.map((link) => {
      const avatar = link.firstElementChild as HTMLElement;
      const r = avatar.getBoundingClientRect();
      const subject = link.querySelector('.message-list-item__subject')!.getBoundingClientRect();
      return {
        avatar: avatar.classList.contains('avatar'),
        size: `${Math.round(r.width)}x${Math.round(r.height)}`,
        round: getComputedStyle(avatar).borderRadius === '50%',
        beside: subject.left >= r.right,
      };
    }));
    expect(boxes.length).toBeGreaterThan(0);
    for (const box of boxes) expect(box).toEqual({ avatar: true, size: '36x36', round: true, beside: true });
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
  });
}

// Deleting is a per-recipient soft delete: the recipient's inbox copy goes
// away through the CSRF-protected confirmation page, while the sender's copy
// in the Sent folder is untouched.
test('A recipient can delete a message without touching the sender copy', async ({ page }) => {
  const subject = `E2E delete message ${Date.now()}`;

  await loginAs(page, 'player1');
  await page.goto('/messages/create');
  await page.fill('#message_edit_subject', subject);
  await page.fill('#message_edit_content', 'Written by the Playwright E2E suite to be deleted.');
  await pick(page, 'To', 'player2');
  await page.getByRole('button', { name: 'Send' }).click();
  await expect(page.locator('.message-view__subject')).toContainText(subject);

  // Recipient: open the message and delete it via the confirmation page.
  await loginAs(page, 'player2');
  await page.goto('/messages');
  await page.locator('.message-list-item', { hasText: subject }).locator('.message-list-item__link').click();
  await page.locator('.message-view__footer').getByRole('link', { name: 'Delete' }).click();

  await expect(page.locator('h1')).toHaveText('Delete message');
  await expect(page.locator('.message-list-item')).toContainText(subject);
  // The CSRF double-submit listener is a lazily loaded Stimulus controller:
  // submitting before it has loaded posts the form without its cookie.
  await page.waitForLoadState('networkidle');
  await page.getByRole('button', { name: 'Delete message' }).click();

  // Back in the folder the copy lived in, without the deleted message.
  await expect(page).toHaveURL('/messages/folder/inbox');
  await expect(page.locator('.message-list-item', { hasText: subject })).toHaveCount(0);

  // Sender: the Sent copy survives the recipient's delete.
  await loginAs(page, 'player1');
  await page.goto('/messages/folder/outbox');
  await expect(page.locator('.message-list-item', { hasText: subject })).toBeVisible();
});

// The "To" picker: players and teams in one field, suggestions from the
// server in two groups, chips that can be removed with the × or with
// Backspace, and a profile link that starts the form with the player chosen.
test('Recipients are chosen and removed in the picker', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/messages/create');

  const to = page.getByRole('combobox', { name: 'To', exact: true });
  await to.fill('draw team');
  await expect(page.locator('.ts-dropdown .optgroup-header')).toContainText(['Teams']);

  await pick(page, 'To', 'player2');
  await pick(page, 'To', 'admin1');
  await pick(page, 'To', 'Draw Team A');
  await expect(chips(page, 'To')).toHaveText(['player2', 'admin1', 'Draw Team A']);
  await expect(page.locator('.ts-control > .item', { hasText: 'Draw Team A' }).locator('.picker__kind')).toHaveText('team');

  // The × removes exactly its own chip ...
  await page.getByRole('button', { name: 'Remove player2' }).click();
  await expect(chips(page, 'To')).toHaveText(['admin1', 'Draw Team A']);

  // ... and Backspace in the empty field removes the last one.
  await to.press('Backspace');
  await expect(chips(page, 'To')).toHaveText(['admin1']);

  // A name nobody has says so instead of showing an empty list.
  await to.fill('zz-nobody-zz');
  await expect(page.locator('.ts-dropdown .no-results')).toHaveText(['No player or team matches “zz-nobody-zz”.']);
  // Said too, once the answer is in, and gone with the next key.
  const said = page.locator('.picker__live');
  await expect(said).toHaveText('No player or team matches “zz-nobody-zz”.');
  // Typed back at once: the answer is known, so no request follows that would say it.
  await to.press('Backspace');
  await to.press('z');
  await page.waitForTimeout(600);
  await expect(said).toHaveText('No player or team matches “zz-nobody-zz”.');
  await to.press('Backspace');
  await expect(said).not.toContainText('zz-nobody-zz');
});

// The list said "No player or team matches" for names that exist.
for (const [name, answer] of [
  ['no connection', (route: Route) => route.abort('internetdisconnected')],
  ['a server error', (route: Route) => route.fulfill({ status: 500, contentType: 'text/html', body: '<h1>Error</h1>' })],
] as const) {
  test(`A search that got no answer does not say that nobody matches: ${name}`, async ({ page }) => {
    await loginAs(page, 'player1');
    await page.goto('/messages/create');
    await page.route('**/autocomplete/recipient?**', answer);
    const to = page.getByRole('combobox', { name: /^To/ });
    await to.pressSequentially('captain1');
    const failed = 'Could not load the names. Type again to retry.';
    await expect(page.locator('.ts-dropdown .no-results')).toHaveText(failed);
    await expect(page.locator('.picker__live')).toHaveText(failed);

    // The same letters again ask again.
    await page.unroute('**/autocomplete/recipient?**');
    await to.press('Backspace');
    await to.press('1');
    await expect(page.locator('.ts-dropdown').getByRole('option', { name: /captain1/ })).toBeVisible();
    await expect(page.locator('.picker__live')).toHaveText('');
  });
}

test('The initials in the player field look as everywhere else', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/messages/create');
  const to = page.getByRole('combobox', { name: /^To/ });
  await to.pressSequentially('captain1');
  const option = page.locator('.ts-dropdown').getByRole('option', { name: /captain1/ });
  const initial = option.locator('.picker__avatar');
  await expect(initial).toHaveCSS('font-size', '16px');
  await expect(initial).toHaveCSS('color', 'rgb(31, 44, 153)');
  await expect(option.locator('.picker__name')).toHaveCSS('font-weight', '500');
  await expect(option.locator('.highlight').first()).toHaveCSS('font-weight', '800');
  await option.click();
  await expect(page.locator('.ts-control .picker__avatar')).toHaveCSS('font-size', '13.6px');
});

test('The groups of the suggestions have names for a screen reader', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/messages/create');
  await page.getByRole('combobox', { name: /^To/ }).pressSequentially('a');
  for (const name of ['Players', 'Teams']) {
    await expect(page.locator('.ts-dropdown').getByRole('group', { name, exact: true })).toBeVisible();
  }
});

test('"Send message" on a profile starts the form with that player', async ({ page }) => {
  await loginAs(page, 'player1');
  // The player list is paginated; the picker's own search finds the id.
  const search = await page.request.get('/autocomplete/recipient?query=player2');
  const { results } = await search.json();
  await page.goto(`/users/${results.options[0].value.replace('player:', '')}/show`);

  await page.locator('.page-actions').getByRole('link', { name: 'Send message' }).click();

  await expect(page).toHaveURL(/\/messages\/create\?user=\d+$/);
  await expect(chips(page, 'To')).toHaveText(['player2']);
});

// A screen reader player found that form errors were not tied to their fields.
// In the picker a screen reader lands on Tom Select's own input box, not on the
// hidden <select>, so that box carries the invalid mark and points to the error
// and then the hint. After a refused send the summary on top has the focus; its
// link to the field puts the cursor in that box.
test('A refused message points the picker to its error and hint, and the summary link focuses it', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/messages/create');
  await page.fill('#message_edit_subject', `E2E no recipient ${Date.now()}`);
  await page.fill('#message_edit_content', 'Nobody gets this.');
  // The browser would stop the empty field itself; the server's answer is under test.
  await page.locator('form[name="message_edit"]').evaluate((form: HTMLFormElement) => { form.noValidate = true; });
  await page.getByRole('button', { name: 'Send' }).click();

  const box = page.getByRole('combobox', { name: 'To' });
  await expect(box).toHaveAttribute('aria-invalid', 'true');
  await expect(box).toHaveAttribute('aria-describedby', 'message_edit_recipients_error1 message_edit_recipients_help');
  await expect(page.locator('#message_edit_recipients_error1')).toHaveText('Add at least one player or team.');
  await expect(page.locator('form[name="message_edit"] .alert--error')).toBeFocused();

  await page.locator('form[name="message_edit"] .alert--error a[href="#message_edit_recipients"]').click();
  await expect(box).toBeFocused();
  // The focus alone opens no list of suggestions.
  await expect(page.locator('.ts-dropdown')).toBeHidden();
});

test('Without an error the picker points to its hint only', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/messages/create');

  const box = page.getByRole('combobox', { name: 'To' });
  await expect(box).toHaveAttribute('aria-describedby', 'message_edit_recipients_help');
  await expect(box).not.toHaveAttribute('aria-invalid', /.*/);
  await expect(box).not.toBeFocused();
});

// Addresses in a message are links (rule "Addresses in written text are
// links" in docs/design/daylight.md). The fixture message "Links in a
// message" (DemoDataStory) holds one address of this site (DEFAULT_URI),
// one of another site and one of 120 characters. PHPUnit pins the HTML;
// these check what the browser does with it. Neither site is reached: the
// route answers in their place.
const LINKS_SUBJECT = 'Links in a message';

const openLinksMessage = async (page: Page) => {
  await loginAs(page, 'player1');
  await page.goto('/messages');
  await page.locator('.message-list-item', { hasText: LINKS_SUBJECT }).locator('.message-list-item__link').click();
  await expect(page.locator('.message-view__subject')).toContainText(LINKS_SUBJECT);
  return page.locator('.message-view__body a');
};

test('An address of this site opens in the same tab', async ({ page, context }) => {
  const links = await openLinksMessage(page);
  const link = links.filter({ hasText: /\/teams$/ });
  const href = (await link.getAttribute('href'))!;
  await expect(link).toHaveText(href);
  await expect(link).not.toHaveAttribute('target', /.*/);
  await expect(link.locator('svg.link__ext')).toHaveCount(0);

  await context.route(href, (route) => route.fulfill({ contentType: 'text/html', body: '<title>here</title>' }));
  await link.click();
  await expect(page).toHaveURL(href);
  expect(context.pages()).toHaveLength(1);
});

test('An address of another site opens in a new tab without a way back', async ({ page, context }) => {
  const links = await openLinksMessage(page);
  const link = links.and(page.locator('[href="https://example.org/replays"]'));
  await expect(link).toHaveAttribute('target', '_blank');
  await expect(link).toHaveAttribute('rel', 'noopener noreferrer');
  await expect(link.locator('svg.link__ext')).toHaveCount(1);

  await context.route('https://example.org/**', (route) => route.fulfill({ contentType: 'text/html', body: '<title>there</title>' }));
  const [tab] = await Promise.all([context.waitForEvent('page'), link.click()]);
  await expect(tab).toHaveURL('https://example.org/replays');
  expect(await tab.evaluate(() => window.opener)).toBeNull();
  expect(page.url()).toMatch(/\/messages\/\d+\/show$/);
});

test.describe('at 320 px', () => {
  test.use({ viewport: { width: 320, height: 800 } });

  test('a 120-character address wraps instead of widening the page', async ({ page }) => {
    const links = await openLinksMessage(page);
    const long = links.filter({ hasText: /^https:\/\/example\.org\/replays\?file=/ });
    expect((await long.getAttribute('href'))!.length).toBe(120);

    const width = await page.evaluate(() => document.documentElement.clientWidth);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    const lines = await long.evaluate((a) => a.getClientRects().length);
    expect(lines, 'the address takes several lines').toBeGreaterThan(1);
    const box = (await long.boundingBox())!;
    expect(box.x + box.width).toBeLessThanOrEqual(width);
  });
});

test('The same search after the field was emptied finds the same again', async ({ page }) => {
  await loginAs(page, 'player1');
  await page.goto('/messages/create');
  const to = page.getByRole('combobox', { name: /^To/ });
  const names = page.locator('.ts-dropdown .option .picker__name');
  await to.fill('p');
  await expect(names.first()).toBeVisible();
  const found = await names.allTextContents();

  await to.fill('');
  await expect(names).toHaveCount(0);
  await to.fill('p');
  await expect(names).toHaveText(found);
});

for (const key of ['Tab', 'Escape']) {
  test(`The same search after ${key} emptied the field finds the same again`, async ({ page }) => {
    await loginAs(page, 'player1');
    await page.goto('/messages/create');
    const to = page.getByRole('combobox', { name: /^To/ });
    const names = page.locator('.ts-dropdown .option .picker__name');
    await to.pressSequentially('p');
    await expect(names.first()).toBeVisible();
    const found = await names.allTextContents();

    await to.press(key);
    await expect(to).toHaveValue('');
    await to.click();
    await to.pressSequentially('p');
    await expect(names).toHaveText(found);
  });
}

// Holds back the answer for "p" until the test lets it go.
const holdAnswerForP = async (page: Page) => {
  let letGo = () => {};
  const held = new Promise<void>((resolve) => { letGo = resolve; });
  await page.route((url) => url.searchParams.get('query') === 'p', async (route) => {
    await held;
    await route.continue();
  });

  return async () => {
    const answer = page.waitForResponse((response) => new URL(response.url()).searchParams.get('query') === 'p');
    letGo();
    await (await answer).finished();
  };
};

test('A late answer for fewer letters neither replaces the list nor stops Enter', async ({ page }) => {
  await loginAs(page, 'player1');
  const letGo = await holdAnswerForP(page);
  await page.goto('/messages/create');
  const to = page.getByRole('combobox', { name: /^To/ });
  const first = page.locator('.ts-dropdown .option .picker__name').first();
  const asked = page.waitForRequest((request) => new URL(request.url()).searchParams.get('query') === 'p');
  await to.pressSequentially('p');
  await asked;
  await to.pressSequentially('layer2');
  await expect(first).toHaveText('player2');

  await letGo();
  await page.waitForTimeout(300);
  await expect(first).toHaveText('player2');
  await to.press('Enter');
  await expect(page.locator('.ts-control .item .picker__name')).toHaveText(['player2']);
});

test('An answer that comes after the field was emptied shows no list, and Enter adds nobody', async ({ page }) => {
  await loginAs(page, 'player1');
  const letGo = await holdAnswerForP(page);
  await page.goto('/messages/create');
  const to = page.getByRole('combobox', { name: /^To/ });
  const asked = page.waitForRequest((request) => new URL(request.url()).searchParams.get('query') === 'p');
  await to.pressSequentially('p');
  await asked;
  await to.press('Backspace');
  await expect(to).toHaveValue('');

  await letGo();
  await page.waitForTimeout(300);
  await expect(page.locator('.ts-dropdown .option')).toHaveCount(0);
  // Without a list, Enter sends the form, as in any field: here the page stays.
  await page.evaluate(() => window.addEventListener('submit', (event) => { event.preventDefault(); event.stopImmediatePropagation(); }, true));
  await to.press('Enter');
  await expect(page.locator('.ts-control .item')).toHaveCount(0);

  // What came too late is asked again.
  await to.pressSequentially('p');
  await expect(page.locator('.ts-dropdown .option').first()).toBeVisible();
});

// A field that loads its list in parts, as the one for a new captain does.
// The second part waits until the test lets it go.
const answerInParts = async (page: Page) => {
  let letGo = () => {};
  const held = new Promise<void>((resolve) => { letGo = resolve; });
  await page.route((url) => url.pathname.startsWith('/autocomplete/') && url.searchParams.has('query'), async (route) => {
    const url = new URL(route.request().url());
    const [query, part] = [url.searchParams.get('query')!, url.searchParams.get('page') ?? '1'];
    const names = Array.from({ length: 10 }, (_, n) => `${query}-${part}-${n}`);
    url.searchParams.set('page', '2');
    if (part === '2') {
      await held;
    }
    await route.fulfill({ json: { results: names.map((name) => ({ value: name, text: name, kind: 'player', meta: '' })), next_page: part === '1' ? url.pathname + url.search : null } });
  });

  return letGo;
};

test('Enter still works when the next part of a list comes after another letter was typed and deleted', async ({ page }) => {
  await loginAs(page, 'player1');
  const letGo = await answerInParts(page);
  await page.goto('/messages/create');
  const to = page.getByRole('combobox', { name: /^To/ });
  const names = page.locator('.ts-dropdown .option .picker__name');
  await to.pressSequentially('p');
  await expect(names).toHaveCount(10);
  const asked = page.waitForRequest((request) => new URL(request.url()).searchParams.get('page') === '2');
  await page.locator('.ts-dropdown-content').evaluate((list) => { list.scrollTop = list.scrollHeight; });
  await asked;
  // Deleted before Tom Select searches for "pl", 300 ms after the key.
  await to.press('l');
  letGo();
  await page.waitForTimeout(100);
  await to.press('Backspace');
  await page.waitForTimeout(600);
  await to.press('Enter');
  await expect(page.locator('.ts-control .item .picker__name')).toHaveText([/^p-1-\d$/]);
});

test('The next part of a list on its way leaves no name of the search before', async ({ page }) => {
  await loginAs(page, 'player1');
  await answerInParts(page);
  await page.goto('/messages/create');
  const to = page.getByRole('combobox', { name: /^To/ });
  const names = page.locator('.ts-dropdown .option .picker__name');
  await to.pressSequentially('p');
  await expect(names).toHaveCount(10);
  const asked = page.waitForRequest((request) => new URL(request.url()).searchParams.get('page') === '2');
  await page.locator('.ts-dropdown-content').evaluate((list) => { list.scrollTop = list.scrollHeight; });
  await asked;
  await to.pressSequentially('l');
  await expect(names.filter({ hasText: 'pl-1-0' })).toHaveCount(1);
  await to.press('Enter');
  await expect(page.locator('.ts-control .item .picker__name')).toHaveText(['pl-1-0']);
});
