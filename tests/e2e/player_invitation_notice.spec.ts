import { test, expect, type Page, type Route } from '@playwright/test';
import { loginAs } from './helpers/auth';

// After "Invite to team" the player's page follows the invitation in a status
// that checks by itself (invitation_notice_controller.js; design/daylight
// "Invitations: while the invitation is on its way"). How fast the worker is
// must not decide, so these tests answer the frame themselves, one state per
// answer; the real invitation is in team_create.spec.ts. The page shows the frame
// for any hint: the frame's own address checks the signature, not the page.

const NOTICE = '**/invitation-notice?*';

const notice = (state: string, title = '', extra = '') => `<turbo-frame id="invitation-sending" target="_top">
  <div data-state="${state}">${state === 'none' ? '' : `<div class="alert alert--info"${state === 'refused' ? ' role="alert"' : ''}>
    <div class="alert__body"><p class="alert__title" tabindex="-1">${title}</p>${extra}</div></div>`}</div>
</turbo-frame>`;

const SENDING = notice('sending', 'Sending the invitation…');
const LATE = notice('late', 'The invitation has not gone out yet',
  '<p><button class="btn btn--secondary btn--small" type="button" data-action="invitation-notice#check"><span class="btn__text"><span class="btn__label">Check again</span> <span class="btn__busy" aria-hidden="true"><span class="spinner"></span>Checking…</span></span></button></p>');
const SENT = notice('sent', 'player2 was invited');

const status = (page: Page) => page.locator('turbo-frame#invitation-sending');

/** Answers the frame with the given notices in turn, the last one from then on. */
async function answerWith(page: Page, answers: string[]): Promise<{ count: () => number }> {
  let calls = 0;
  await page.route(NOTICE, (route: Route) => {
    const body = answers[Math.min(calls, answers.length - 1)];
    calls += 1;
    return route.fulfill({ status: 200, contentType: 'text/html', body });
  });

  return { count: () => calls };
}

/** player1 may search players; another viewer logs in after the search. */
async function openPlayer2WithAHint(page: Page, viewer = 'player1'): Promise<void> {
  await loginAs(page, 'player1');
  const { results } = await (await page.request.get('/autocomplete/recipient?query=player2')).json();
  const player2Id = results.options[0].value.replace('player:', '');
  if (viewer !== 'player1') {
    await loginAs(page, viewer);
  }
  await page.goto(`/users/${player2Id}/show?_hash=stub&at=1&by=1&invited=1`);
}

async function setHidden(page: Page, hidden: boolean): Promise<void> {
  await page.evaluate((value) => {
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => value });
    Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => (value ? 'hidden' : 'visible') });
    document.dispatchEvent(new Event('visibilitychange'));
  }, hidden);
}

test('It checks after 3 and 5 seconds and shows only a change of state', async ({ page }) => {
  await page.clock.install();
  const answers = await answerWith(page, [SENDING, SENDING, LATE]);
  await openPlayer2WithAHint(page);
  await expect(status(page)).toHaveAttribute('role', 'status');
  await expect(status(page).locator('.alert__title')).toHaveText('Sending the invitation…');
  // Marked, to see whether the same state is drawn again (and read out again).
  await status(page).locator('.alert').evaluate((el) => el.setAttribute('data-first', ''));

  await page.clock.runFor(3000);
  await expect.poll(answers.count).toBe(2);
  await expect(status(page).locator('.alert[data-first]'), 'the same state is not drawn again').toHaveCount(1);

  await page.clock.runFor(5000);
  await expect(status(page).locator('.alert__title')).toHaveText('The invitation has not gone out yet');
});

test('"Check again" checks at once; a final answer ends the checks', async ({ page }) => {
  await page.clock.install();
  const answers = await answerWith(page, [LATE, SENT]);
  await openPlayer2WithAHint(page);
  const again = status(page).getByRole('button', { name: 'Check again' });
  await again.focus();

  await again.click();
  await expect(status(page).locator('.alert__title')).toHaveText('player2 was invited');
  await expect(status(page).locator('.alert__title'), 'the focus was in the notice: it goes to the new title').toBeFocused();
  expect(answers.count()).toBe(2);

  await page.clock.runFor(10 * 60 * 1000);
  expect(answers.count(), 'sent is final').toBe(2);
});

// The user, 2027-01-01: without a word nothing showed that the press arrived,
// as the same state is not drawn again.
test('"Check again" says "Checking…" at once and for a second, also when nothing changed', async ({ page }) => {
  await page.clock.install();
  const answers = await answerWith(page, [LATE]);
  await openPlayer2WithAHint(page);
  const again = status(page).getByRole('button', { name: 'Check again' });
  const said = page.locator('[data-controller="invitation-notice"] > p[role="status"]');
  await expect(again.locator('.btn__busy')).toBeHidden();
  await expect(said).toHaveText('');
  const width = (await again.boundingBox())!.width;
  await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1_000));

  await again.click();
  await expect(again.locator('.btn__busy')).toBeVisible();
  await expect(again.locator('.btn__label')).toHaveCSS('opacity', '0');
  // Said outside the notice, or all of it would be read again.
  await expect(said).toHaveText('Checking…');
  await expect(again, 'the name stays').toBeFocused();
  expect((await again.boundingBox())!.width).toBe(width);

  await expect.poll(answers.count).toBe(2);
  await page.clock.runFor(900);
  await expect(again.locator('.btn__busy'), 'the answer was faster than the eye').toBeVisible();
  await page.clock.runFor(200);
  await expect(again.locator('.btn__busy')).toBeHidden();
  await expect(said).toHaveText('');
});

test('"Checking…" stays while no answer comes, and goes when the check fails', async ({ page }) => {
  await page.clock.install();
  let calls = 0;
  let fail!: () => void;
  const failed = new Promise<void>((resolve) => { fail = resolve; });
  await page.route(NOTICE, async (route) => {
    calls += 1;
    if (calls > 1) {
      await failed;
      return route.abort('internetdisconnected');
    }
    return route.fulfill({ status: 200, contentType: 'text/html', body: LATE });
  });
  await openPlayer2WithAHint(page);
  const again = status(page).getByRole('button', { name: 'Check again' });

  await again.click();
  await expect.poll(() => calls).toBe(2);
  await page.clock.runFor(10_000);
  await expect(again.locator('.btn__busy')).toBeVisible();

  fail();
  await expect(again.locator('.btn__busy')).toBeHidden();
  await expect(status(page).locator('.alert__title')).toHaveText('The invitation has not gone out yet');
});

test('A check by itself shows no "Checking…"', async ({ page }) => {
  await page.clock.install();
  let calls = 0;
  let answer!: () => void;
  const answered = new Promise<void>((resolve) => { answer = resolve; });
  await page.route(NOTICE, async (route) => {
    calls += 1;
    if (calls > 1) {
      await answered;
    }
    return route.fulfill({ status: 200, contentType: 'text/html', body: LATE });
  });
  await openPlayer2WithAHint(page);
  await expect(status(page).getByRole('button', { name: 'Check again' })).toBeVisible();

  await page.clock.runFor(3000);
  await expect.poll(() => calls).toBe(2);
  await expect(status(page).locator('.btn__busy')).toBeHidden();
  await expect(page.locator('[data-controller="invitation-notice"] > p[role="status"]')).toHaveText('');
  answer();
});

test('A refusal interrupts and ends the checks', async ({ page }) => {
  await page.clock.install();
  const answers = await answerWith(page, [SENDING, notice('refused', 'The invitation could not be sent')]);
  await openPlayer2WithAHint(page);
  await expect(status(page).locator('.alert__title')).toHaveText('Sending the invitation…');

  await page.clock.runFor(3000);
  await expect(status(page).getByRole('alert')).toContainText('The invitation could not be sent');
  // Not an alert inside a status: screen readers would say it twice.
  await expect(status(page)).not.toHaveAttribute('role');
  await page.clock.runFor(10 * 60 * 1000);
  expect(answers.count()).toBe(2);
});

// captain1 may invite player2, so their page has the link. A reload would
// not offer it beside any of the notices, and a press beside "was invited"
// reads as "not done yet" (docs/design/daylight.md, "Invite to team" is hidden).
for (const state of ['sending', 'late', 'sent', 'refused']) {
  test(`"Invite to team" is hidden beside the notice "${state}"`, async ({ page }) => {
    await answerWith(page, [notice(state, state)]);
    await openPlayer2WithAHint(page, 'captain1');
    await expect(status(page).locator('.alert__title')).toHaveText(state);
    await expect(page.getByRole('link', { name: 'Invite to team' })).toBeHidden();
  });
}

test('"Invite to team" is there when the notice has nothing to say', async ({ page }) => {
  await answerWith(page, [notice('none')]);
  await openPlayer2WithAHint(page, 'captain1');
  await expect(status(page).locator('[data-state="none"]')).toBeAttached();
  await expect(page.getByRole('link', { name: 'Invite to team' })).toBeVisible();
});

test('A hidden tab does not check; shown again, it checks at once', async ({ page }) => {
  await page.clock.install();
  const answers = await answerWith(page, [SENDING, SENDING, SENT]);
  await openPlayer2WithAHint(page);
  await expect(status(page).locator('.alert__title')).toHaveText('Sending the invitation…');

  await setHidden(page, true);
  await page.clock.runFor(5 * 60 * 1000);
  expect(answers.count()).toBe(1);

  await setHidden(page, false);
  await expect.poll(answers.count).toBe(2);
});

test('A failed check keeps the notice, and the next one goes ahead', async ({ page }) => {
  await page.clock.install();
  let calls = 0;
  await page.route(NOTICE, (route) => {
    calls += 1;
    return calls === 2 ? route.abort('internetdisconnected') : route.fulfill({ status: 200, contentType: 'text/html', body: calls === 1 ? SENDING : SENT });
  });
  await openPlayer2WithAHint(page);
  await expect(status(page).locator('.alert__title')).toHaveText('Sending the invitation…');

  await page.clock.runFor(3000);
  await expect.poll(() => calls).toBe(2);
  await expect(status(page).locator('.alert__title')).toHaveText('Sending the invitation…');

  await page.clock.runFor(5000);
  await expect(status(page).locator('.alert__title')).toHaveText('player2 was invited');
});

test('Back from Turbo\'s cache it checks at once, then on the short schedule', async ({ page }) => {
  await page.clock.install();
  const answers = await answerWith(page, [SENDING]);
  await openPlayer2WithAHint(page);
  await expect(status(page).locator('.alert__title')).toHaveText('Sending the invitation…');
  await expect.poll(answers.count).toBe(1);

  await page.getByRole('navigation', { name: 'Breadcrumb' }).getByRole('link', { name: 'Players' }).click();
  await expect(page).toHaveURL(/\/users$/);
  await page.goBack();
  await expect.poll(answers.count, 'the cached notice is old: checked at once').toBe(2);

  await page.clock.runFor(3000);
  await expect.poll(answers.count, 'then after 3 seconds, not 30').toBe(3);
});

test('Checks that keep failing end after 15 minutes', async ({ page }) => {
  await page.clock.install();
  let calls = 0;
  await page.route(NOTICE, (route) => {
    calls += 1;
    return calls === 1
      ? route.fulfill({ status: 200, contentType: 'text/html', body: SENDING })
      : route.fulfill({ status: 500, contentType: 'text/html', body: '<p>Server error</p>' });
  });
  await openPlayer2WithAHint(page);
  await expect(status(page).locator('.alert__title')).toHaveText('Sending the invitation…');

  await page.clock.runFor(16 * 60 * 1000);
  await expect(status(page).locator('.alert__title'), 'a failed check keeps the notice').toHaveText('Sending the invitation…');
  const after = calls;
  await page.clock.runFor(30 * 60 * 1000);
  expect(calls).toBe(after);
});
