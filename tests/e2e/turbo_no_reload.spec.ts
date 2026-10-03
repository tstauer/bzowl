import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// Turbo reloads the whole page when the scripts marked with
// data-turbo-track="reload" differ between the current page and the next one.
// Symfony's importmap polyfill loader used to carry the per-request CSP nonce
// inside its script text, so the scripts never matched. Every Turbo visit
// became a full reload, and a form that failed validation (HTTP 422) was
// fetched again with GET: the error messages and the typed input were lost.
//
// Turbo fires "turbo:render" when it swaps in the next page itself. A full
// reload skips that event and throws away the window object, so the flag set
// below only survives when Turbo rendered the page in place.
type FlaggedWindow = Window & { turboRenderedInPlace?: boolean };

async function watchForInPlaceRender(page: Page): Promise<void> {
  await page.evaluate(() => {
    document.addEventListener('turbo:render', () => {
      (window as FlaggedWindow).turboRenderedInPlace = true;
    }, { once: true });
  });
}

async function renderedInPlace(page: Page): Promise<boolean> {
  try {
    return await page.evaluate(() => (window as FlaggedWindow).turboRenderedInPlace === true);
  } catch {
    // The page is in the middle of a full reload.
    return false;
  }
}

test('A form that fails validation shows its errors and keeps the input', async ({ page }) => {
  const subject = `E2E message without recipients ${Date.now()}`;
  const content = 'Written by the Playwright E2E suite and never sent.';

  await loginAs(page, 'player1');
  await page.goto('/messages/create');
  await watchForInPlaceRender(page);

  // No recipient: the server rejects the message and answers with 422. The
  // picker's hidden select is "required", so the browser would stop the form
  // before it is sent. Switch that check off to reach the server's validation,
  // the way it happens for rules only the server knows (e.g. a team that was
  // deactivated after it was picked).
  await page.fill('#message_edit_subject', subject);
  await page.fill('#message_edit_content', content);
  await page.locator('form[name="message_edit"]').evaluate((form: HTMLFormElement) => {
    form.noValidate = true;
  });
  // Match the form's own POST: other requests (e.g. the presence heartbeat) post too.
  const responsePromise = page.waitForResponse((response) => response.request().method() === 'POST'
    && new URL(response.url()).pathname === '/messages/create');
  await page.getByRole('button', { name: 'Send' }).click();
  expect((await responsePromise).status()).toBe(422);

  await expect.poll(() => renderedInPlace(page), {
    message: 'the 422 response must render without a full page reload',
  }).toBe(true);
  await expect(page.locator('.form-error')).toContainText('Add at least one player or team.');
  await expect(page.locator('#message_edit_subject')).toHaveValue(subject);
  await expect(page.locator('#message_edit_content')).toHaveValue(content);
});

test('A link visit renders the next page without a full reload', async ({ page }) => {
  await loginAs(page, 'admin1');
  await page.goto('/news/add');
  await watchForInPlaceRender(page);

  await page.getByRole('link', { name: 'Cancel' }).click();

  await expect.poll(() => renderedInPlace(page), {
    message: 'a Turbo link visit must not reload the page',
  }).toBe(true);
  await expect(page).toHaveURL(/\/news$/);
});
