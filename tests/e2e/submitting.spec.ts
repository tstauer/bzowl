import { test, expect, type ElementHandle, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// A pressed submit button stays locked until the answer is on screen
// (assets/submitting.js). Turbo disables it while the request runs, but
// enables it again as soon as the answer's headers arrive, before the page is
// read and shown. A second press in that moment sent the form again, and
// Turbo dropped the first answer.
//
// The form is "New message". Its successful answers are faked, so no message
// is ever sent: a redirect to the message list, as the server answers after
// sending, a redirect to an error page, "204 No Content" (a success that shows
// no page), or a plain-text error. The refused answer is the server's own 422:
// no recipient.

const FORM = '/messages/create';

type SubmitEndState = { success: boolean; locked: boolean; marked: boolean };
type Answer = { status: number; location?: string; contentType?: string; body?: string };
type TestWindow = Window & {
  atSubmitEnd?: SubmitEndState;
  resumeRender?: () => void;
};

async function openMessageForm(page: Page): Promise<void> {
  await loginAs(page, 'player1');
  await page.goto(FORM);
  await page.fill('#message_edit_subject', 'E2E submit lock, never sent');
  await page.fill('#message_edit_content', 'Written by the Playwright E2E suite and never sent.');
  // The picker's hidden select is "required"; without this the browser would
  // stop the form before it is sent.
  await page.locator('form[name="message_edit"]').evaluate((form: HTMLFormElement) => {
    form.noValidate = true;
  });

  // The app listens on document; a listener on window runs after it, so it
  // sees the button as the app left it.
  await page.evaluate(() => {
    window.addEventListener('turbo:submit-end', (event) => {
      const { formSubmission, success } = (event as CustomEvent).detail;
      const button = formSubmission.submitter as HTMLButtonElement;
      (window as TestWindow).atSubmitEnd = {
        success,
        locked: button.getAttribute('aria-disabled') === 'true',
        marked: button.hasAttribute('data-submitting'),
      };
    }, { once: true });
  });
}

// Holds every POST of the form until release() and counts them. A held POST
// is answered with `answer`, or goes on to the server when there is none.
async function holdPosts(page: Page, answer?: Answer): Promise<{ posts: () => number; release: () => void }> {
  let posts = 0;
  let release!: () => void;
  const released = new Promise<void>((resolve) => {
    release = resolve;
  });
  await page.route(`**${FORM}`, async (route) => {
    if (route.request().method() !== 'POST') {
      await route.continue();
      return;
    }
    posts += 1;
    await released;
    if (answer) {
      await route.fulfill({
        status: answer.status,
        headers: answer.location ? { location: answer.location } : {},
        contentType: answer.contentType,
        body: answer.body,
      });
    } else {
      await route.continue();
    }
  });

  return { posts: () => posts, release };
}

// Turbo waits before it shows the next page when turbo:before-render is
// cancelled, until detail.resume() is called: the moment between the answer
// and the new page, held open for the test.
async function pauseNextRender(page: Page): Promise<void> {
  await page.evaluate(() => {
    document.addEventListener('turbo:before-render', (event) => {
      event.preventDefault();
      (window as TestWindow).resumeRender = (event as CustomEvent).detail.resume;
    }, { once: true });
  });
}

const renderIsPaused = (page: Page): Promise<boolean> =>
  page.evaluate(() => typeof (window as TestWindow).resumeRender === 'function');

const atSubmitEnd = (page: Page): Promise<SubmitEndState | undefined> =>
  page.evaluate(() => (window as TestWindow).atSubmitEnd);

const lockState = (button: ElementHandle<HTMLElement>): Promise<{ locked: boolean; marked: boolean }> =>
  button.evaluate((element) => ({
    locked: element.getAttribute('aria-disabled') === 'true' || (element as HTMLButtonElement).disabled,
    marked: element.hasAttribute('data-submitting'),
  }));

// Sends the open form with an answer Turbo does not show, "204 No Content" by
// default, so the button stays locked on the form page.
async function sendWithAnAnswerThatShowsNoPage(page: Page, answer: Answer = { status: 204 }): Promise<void> {
  const { release } = await holdPosts(page, answer);
  release();
  await page.getByRole('button', { name: 'Send' }).click();
  await expect.poll(() => atSubmitEnd(page)).toEqual({ success: answer.status < 400, locked: true, marked: true });
}

test('The pressed button is locked from the press until the next page is on screen', async ({ page }) => {
  await openMessageForm(page);
  const { posts, release } = await holdPosts(page, { status: 303, location: '/messages' });
  await pauseNextRender(page);
  const send = page.getByRole('button', { name: 'Send' });
  const button = (await send.elementHandle()) as ElementHandle<HTMLElement>;

  await send.click();
  // While the request runs.
  await expect(send).toBeDisabled();
  await expect(send).toHaveAttribute('data-submitting', '');

  release();
  await expect.poll(() => renderIsPaused(page)).toBe(true);
  // Right after Turbo enabled the button again, and while the page waits.
  expect(await atSubmitEnd(page)).toEqual({ success: true, locked: true, marked: true });
  await expect(send).toBeDisabled();
  await expect(send).toHaveAttribute('data-submitting', '');

  // A second press, by mouse and by Enter in a field, sends nothing.
  await send.click({ force: true });
  await page.locator('#message_edit_subject').press('Enter');

  await page.evaluate(() => (window as TestWindow).resumeRender?.());
  await expect(page).toHaveURL(/\/messages$/);
  await expect(page.locator('[data-submitting]')).toHaveCount(0);
  // The new page frees every lock and its timer, also the one of the button
  // that left with the old page.
  await expect.poll(() => lockState(button)).toEqual({ locked: false, marked: false });
  expect(posts()).toBe(1);
});

test('A refused form keeps the button locked until the answer is on screen, then its new button is usable', async ({ page }) => {
  await openMessageForm(page);
  const { posts, release } = await holdPosts(page);
  await pauseNextRender(page);
  const send = page.getByRole('button', { name: 'Send' });
  const button = (await send.elementHandle()) as ElementHandle<HTMLElement>;

  const answer = page.waitForResponse((response) => response.request().method() === 'POST'
    && new URL(response.url()).pathname === FORM);
  await send.click();
  await expect(send).toHaveAttribute('data-submitting', '');
  release();
  expect((await answer).status()).toBe(422);
  await expect.poll(() => renderIsPaused(page)).toBe(true);
  // Right after Turbo enabled the button again, and while the answer waits.
  expect(await atSubmitEnd(page)).toEqual({ success: false, locked: true, marked: true });
  await send.click({ force: true });
  await page.locator('#message_edit_subject').press('Enter');

  await page.evaluate(() => (window as TestWindow).resumeRender?.());
  // The answer is shown with its errors, and its button can be pressed.
  await expect(page.locator('.form-error')).toContainText('Add at least one player or team.');
  await expect(page.getByRole('button', { name: 'Send' })).toBeEnabled();
  await expect(page.locator('[data-submitting]')).toHaveCount(0);
  await expect.poll(() => lockState(button)).toEqual({ locked: false, marked: false });
  expect(posts()).toBe(1);
});

// The error preview answers with the page visitors get, not the dev stack's
// debug page. Turbo shows a 404 like any page, and a 500 by replacing the
// whole document.
for (const { status, title } of [{ status: 404, title: 'Page not found' }, { status: 500, title: 'An error occurred' }]) {
  test(`A form the server took whose next page fails (${status}) keeps the button locked until the error page is on screen`, async ({ page }) => {
    await openMessageForm(page);
    const { posts, release } = await holdPosts(page, { status: 303, location: `/_error/${status}` });
    await pauseNextRender(page);
    const send = page.getByRole('button', { name: 'Send' });
    const button = (await send.elementHandle()) as ElementHandle<HTMLElement>;

    await send.click();
    release();
    await expect.poll(() => renderIsPaused(page)).toBe(true);
    // Turbo counts the error after the redirect as a failure, but the form went through.
    expect(await atSubmitEnd(page)).toEqual({ success: false, locked: true, marked: true });
    await send.click({ force: true });
    await page.locator('#message_edit_subject').press('Enter');

    await page.evaluate(() => (window as TestWindow).resumeRender?.());
    // The error page takes the form's place; the address stays the form's.
    await expect(page).toHaveTitle(`${title} · BZOWL`);
    await expect(page.getByRole('button', { name: 'Send' })).toHaveCount(0);
    await expect(page).toHaveURL(new RegExp(`${FORM}$`));
    await expect.poll(() => lockState(button)).toEqual({ locked: false, marked: false });
    expect(posts()).toBe(1);
  });
}

test('A request that gets no answer leaves the button usable at once', async ({ page }) => {
  await openMessageForm(page);
  await page.route(`**${FORM}`, async (route) => {
    if (route.request().method() === 'POST') {
      await route.abort('internetdisconnected');
    } else {
      await route.continue();
    }
  });
  const send = page.getByRole('button', { name: 'Send' });

  await send.click();

  await expect.poll(() => atSubmitEnd(page)).toEqual({ success: false, locked: false, marked: false });
  await expect(send).toBeEnabled();
  await expect(send).not.toHaveAttribute('data-submitting');
  await expect(page).toHaveURL(new RegExp(`${FORM}$`));
});

test('Leaving while the button is locked and coming back with Back shows it usable', async ({ page }) => {
  await openMessageForm(page);
  await sendWithAnAnswerThatShowsNoPage(page);

  // Turbo keeps a copy of the page it leaves and shows that copy on Back. It
  // copies one tick after turbo:before-cache; holding the next page makes sure
  // the copy is made before the next page is shown, as when that page needs a
  // new stylesheet first.
  await pauseNextRender(page);
  await page.getByRole('link', { name: 'Cancel' }).click();
  await expect.poll(() => renderIsPaused(page)).toBe(true);
  // One tick, so Turbo's copy is surely made before the page goes on.
  await page.evaluate(() => new Promise((resolve) => setTimeout(resolve, 0)));
  await page.evaluate(() => (window as TestWindow).resumeRender?.());
  await expect(page).toHaveURL(/\/messages$/);
  await page.goBack();

  await expect(page).toHaveURL(new RegExp(`${FORM}$`));
  await expect(page.getByRole('button', { name: 'Send' })).toBeEnabled();
  await expect(page.locator('[data-submitting]')).toHaveCount(0);
});

test('A page the browser brings back from its back-forward cache is not locked', async ({ page }) => {
  await openMessageForm(page);
  await sendWithAnAnswerThatShowsNoPage(page);

  // The browser fires this when it shows a page it kept in memory, e.g. after
  // a full page load that Turbo did not handle and then Back. Playwright's
  // Chromium runs without that cache, so the event is sent by hand.
  await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));

  const send = page.getByRole('button', { name: 'Send' });
  await expect(send).toBeEnabled();
  await expect(send).not.toHaveAttribute('data-submitting');
});

// Turbo shows only HTML: a plain-text error, as a proxy may send, leaves the
// form page as it is, like a success without content.
const answersThatShowNoPage: { name: string; answer: Answer }[] = [
  { name: 'A successful answer', answer: { status: 204 } },
  { name: 'A plain-text error', answer: { status: 502, contentType: 'text/plain', body: 'Bad Gateway' } },
];
for (const { name, answer } of answersThatShowNoPage) {
  test(`${name} that never shows a page frees the button after 30 seconds`, async ({ page }) => {
    // Fakes setTimeout and friends. Time stands still from pauseAt() on, so the
    // 30 seconds are counted only by fastForward().
    await page.clock.install();
    await openMessageForm(page);
    await page.clock.pauseAt(await page.evaluate(() => Date.now() + 1_000));
    const send = page.getByRole('button', { name: 'Send' });

    await sendWithAnAnswerThatShowsNoPage(page, answer);

    await page.clock.fastForward(29_999);
    await expect(send).toBeDisabled();
    await expect(send).toHaveAttribute('data-submitting', '');

    await page.clock.fastForward(1);
    await expect(send).toBeEnabled();
    await expect(send).not.toHaveAttribute('data-submitting');
    await expect(page).toHaveURL(new RegExp(`${FORM}$`));
  });
}
