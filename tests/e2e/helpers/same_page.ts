import type { Page, Response } from '@playwright/test';

/**
 * Loads the page behind `first` again from the same HTML, with every request
 * matching `blocked` failing, so a picture that does not load can be compared
 * with the same page where it did.
 *
 * Specs running in parallel change pages between two loads (a player comes
 * online, a team or a last login changes); the same HTML leaves only the
 * blocked requests to differ. Everything else passes through the route as
 * well: Chrome blocks a fulfilled page from loading its styles straight from
 * a local server.
 *
 * Call `page.unrouteAll({ behavior: 'ignoreErrors' })` before the next load
 * and at the end of the test: a request may still be on its way.
 */
export async function gotoSamePageWithout(page: Page, first: Response, blocked: string): Promise<void> {
  const body = await first.text();
  const headers: Record<string, string> = {};
  for (const name of ['content-type', 'content-security-policy']) {
    const value = first.headers()[name];
    if (value !== undefined) headers[name] = value;
  }
  const url = new URL(first.url());

  await page.route('**/*', async (route) => {
    const requested = new URL(route.request().url());
    if (requested.pathname === url.pathname && requested.search === url.search) {
      return route.fulfill({ status: first.status(), headers, body });
    }

    return route.fulfill({ response: await route.fetch({ maxRedirects: 0 }) });
  });
  await page.route(blocked, (route) => route.abort());
  await page.goto(first.url());
}
