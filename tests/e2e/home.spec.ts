import { test, expect } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The home page's "Your team" is a lazy Turbo frame (/home/your-team); its
// loading and failure states are checked in lazy_parts.spec.ts. captain1 owns
// "Captain Team", which the fixtures put into "Latest results" with a late
// entry (src/Story/DemoDataStory.php).

// The newest news entry shows in full with its Markdown formatting: the
// fixture "New season starting soon" is a paragraph and a two-item list.
test('Home page: the newest news shows its paragraph and list', async ({ page }) => {
  await page.goto('/');
  const first = page.locator('.news-feed .news-entry').first();
  await expect(first.locator('.news-entry__title')).toHaveText('New season starting soon');
  await expect(first.locator('.news-entry__text p').first()).toHaveText('The new season starts next week.');
  await expect(first.locator('.news-entry__text ul li')).toHaveText(['Register your team', 'Schedule your matches']);
});

// The demo data has no text of a league, so the test puts one in the place of
// the sentence, with what old texts have: a fixed table and a long address.
test("Home page: the league's own text fits a phone and stays below the page's titles", async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 900 });
  // Skyblue's link blue is too light on its page.
  await page.context().addCookies([{ name: 'theme', value: 'skyblue', url: 'http://nginx', sameSite: 'Lax' }]);
  await page.goto('/');
  await page.locator('.home-intro__text').evaluate((sentence) => {
    const text = document.createElement('div');
    text.className = 'home-intro__text user-content';
    text.innerHTML = `<p>Read the <a href="/Rules/">rules</a>.</p><h2>How to play</h2><p>https://forum.example.org/${'viewtopic'.repeat(12)}</p>`
      + '<table width="800"><tr><td>One</td><td>Two</td></tr></table>';
    sentence.replaceWith(text);
    // Old news have such tables too.
    document.querySelector('.news-entry__text')!.innerHTML = '<table width="800"><tr><td width="400">One</td><td width="400">Two</td></tr></table>';
  });

  expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth), 'no sideways scrolling').toBeLessThanOrEqual(0);
  const size = (selector: string) => page.locator(selector).first().evaluate((el) => parseFloat(getComputedStyle(el).fontSize));
  expect(await size('.home-intro__text h2')).toBeLessThan(await size('.section-head__title'));
  await expect(page.locator('.home-intro__text a')).toHaveCSS('color', 'rgb(12, 74, 110)');
});

test.describe('Home page: Your team', () => {
  test('loads lazily and marks the team in Latest results', async ({ page }) => {
    await loginAs(page, 'captain1');

    const frame = page.locator('turbo-frame#home-your-team');
    // The frame loads lazily, when it comes into view: below the news on most screens.
    await frame.scrollIntoViewIfNeeded();
    await expect(frame.locator('.your-team__name')).toHaveText('Captain Team');
    await expect(frame.locator('.stats')).toContainText('Official matches');

    const teamId = await frame.locator('[data-your-team-id]').getAttribute('data-your-team-id');
    expect(teamId).toBeTruthy();
    const rows = page.locator(`.home-results tr[data-team-id="${teamId}"]`);
    await expect(rows.first()).toHaveClass(/is-your-team/);
    await expect(rows.first().locator('.your-team-label')).toHaveText('Your team');
    await expect(page.locator('.home-results tr.is-your-team')).toHaveCount(await rows.count());
  });

  test('visitors get no Your team block', async ({ page }) => {
    await page.goto('/');

    await expect(page.locator('.home-results')).toBeVisible();
    await expect(page.locator('turbo-frame#home-your-team')).toHaveCount(0);
  });
});

// On a 320 px phone the last matches must fit the box: no column cut off and
// no word split across two lines ("agains t"). Breaks at a hyphen are fine.
test.describe('Home page: Your team on a narrow phone', () => {
  test.use({ viewport: { width: 320, height: 800 } });

  test('the last matches fit the box without splitting words', async ({ page }) => {
    await loginAs(page, 'captain1');

    const frame = page.locator('turbo-frame#home-your-team');
    await frame.scrollIntoViewIfNeeded();
    const wrapper = frame.locator('.your-team__matches');
    await expect(wrapper.locator('table tbody tr')).toHaveCount(3);

    const fit = await wrapper.evaluate((box) => {
      const overflowing = [...box.querySelectorAll('th, td')]
        .filter((cell) => cell.scrollWidth > cell.clientWidth + 1)
        .map((cell) => cell.textContent?.trim());
      const split: string[] = [];
      const walker = document.createTreeWalker(box.querySelector('table')!, NodeFilter.SHOW_TEXT);
      for (let node = walker.nextNode(); node; node = walker.nextNode()) {
        for (const word of (node as Text).data.matchAll(/[^\s-]+/g)) {
          const range = document.createRange();
          range.setStart(node, word.index!);
          range.setEnd(node, word.index! + word[0].length);
          const lines = new Set([...range.getClientRects()].filter((r) => r.width > 0).map((r) => Math.round(r.top)));
          if (lines.size > 1) split.push(word[0]);
        }
      }
      return { box: box.clientWidth, table: box.scrollWidth, overflowing, split };
    });

    expect(fit.table, 'table wider than its box').toBeLessThanOrEqual(fit.box);
    expect(fit.overflowing, 'cells whose content overflows').toEqual([]);
    expect(fit.split, 'words split across lines').toEqual([]);
  });
});
