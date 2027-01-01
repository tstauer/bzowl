import { test, expect } from '@playwright/test';
import { loginAs } from './helpers/auth';

// The home page's "Your team" is a Turbo frame (/home/your-team); its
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

test.describe('Home page in Daylight: the welcome', () => {
  test.use({ storageState: { cookies: [{ name: 'theme', value: 'daylight', domain: 'nginx', path: '/', expires: -1, httpOnly: false, secure: false, sameSite: 'Lax' }], origins: [] } });

  const ownText = '<p>We play all year.</p><h2>How to play</h2><p>Join a team.</p><h3>Times</h3><ul><li>Agree on one.</li></ul>';

  // A heading belongs to what follows it (docs/design/daylight.md, "The league's own texts").
  const headings = (text: Element) => [...text.querySelectorAll('h2, h3')].map((heading) => {
    const box = heading.getBoundingClientRect();
    const { fontSize, color } = getComputedStyle(heading);
    return [heading.tagName, fontSize, color, Math.round(box.top - heading.previousElementSibling!.getBoundingClientRect().bottom), Math.round(heading.nextElementSibling!.getBoundingClientRect().top - box.bottom)];
  });

  test('a heading in the own text belongs to what follows it, and the preview looks the same', async ({ page }) => {
    await loginAs(page, 'admin1');
    for (const width of [375, 1280]) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto('/');
      const text = page.locator('.home-intro__text');
      await text.evaluate((old, html) => {
        const own = document.createElement('div');
        own.className = 'home-intro__text user-content';
        own.innerHTML = html;
        old.replaceWith(own);
      }, ownText);
      const shown = await text.evaluate(headings);
      expect(shown.map((heading) => heading.slice(3)), `at ${width} px`).toEqual([[24, 8], [24, 8]]);
      const sentence = await text.locator('p').first().evaluate((line) => getComputedStyle(line).color);

      // The preview saves nothing.
      await page.goto('/pages/edit');
      await page.locator('main textarea:not([readonly])').fill('We play all year.\n\n# How to play\n\nJoin a team.\n\n## Times\n\n- Agree on one.');
      const preview = page.locator('[data-description-preview-target="body"]');
      await expect(preview.locator('h3')).toHaveText('Times');
      expect(await preview.evaluate(headings), `preview at ${width} px`).toEqual(shown);
      expect(await preview.locator('p').first().evaluate((line) => getComputedStyle(line).color)).toBe(sentence);
    }
  });

  test('the text is as far from the title for an admin as for everybody', async ({ page }) => {
    const gap = (from: string) => page.locator('.home-intro').evaluate((intro, selector) =>
      Math.round(intro.querySelector('.home-intro__text')!.getBoundingClientRect().top - intro.querySelector(selector)!.getBoundingClientRect().bottom), from);
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/');
    expect(await gap('h1')).toBe(8);

    await loginAs(page, 'admin1');
    await page.goto('/');
    expect(await gap('.has-page-actions')).toBe(8);

    // On phones the button stands between the two, with room on both sides.
    await page.setViewportSize({ width: 375, height: 900 });
    expect(await gap('.page-actions')).toBe(16);
  });
});

// The parts of a page stand 32 px apart (the user, 2026-12-19); the welcome was
// left out. One theme of each font.
for (const theme of ['daylight', 'skyblue', 'blossom', '6x7']) {
  test(`Home page in ${theme}: what follows the welcome stands 32 px below it, with and without news`, async ({ page, context }) => {
    await context.addCookies([{ name: 'theme', value: theme, domain: 'nginx', path: '/' }]);
    const room = () => page.locator('.home-intro').evaluate((welcome) =>
      Math.round(welcome.nextElementSibling!.getBoundingClientRect().top - welcome.getBoundingClientRect().bottom));
    for (const width of [390, 1280]) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto('/');
      await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
      await expect(page.locator('.home-intro + .news-strip')).toBeVisible();
      expect(await room(), `news at ${width}`).toBe(32);
      await page.locator('.news-strip').evaluate((news) => news.remove());
      await expect(page.locator('.home-intro + .home-cols')).toBeVisible();
      expect(await room(), `results at ${width}`).toBe(32);
    }
  });
}

test.describe('Home page: Your team', () => {
  test('loads on its own and marks the team in Latest results', async ({ page }) => {
    await loginAs(page, 'captain1');

    const frame = page.locator('turbo-frame#home-your-team');
    // At once, not when it comes into view: "Latest results" waits for it.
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

// Phones and tablets show a short block, so "Latest results" stays in place
// (lazy_parts.spec.ts); beside it there is room for everything.
test('Home page: Your team is short in one column and full beside Latest results', async ({ page }) => {
  await loginAs(page, 'captain1');
  const team = page.locator('.your-team');
  for (const width of [320, 768, 1023]) {
    await page.setViewportSize({ width, height: 900 });
    await expect(team.locator('.your-team__line'), `at ${width} px`).toHaveText(['3 won · 0 drawn · 1 lost', /^Last match: won 6:1, \+\d+$/]);
    await expect(team.locator('.your-team__history a')).toBeVisible();
    expect((await team.locator('.your-team__history a').boundingBox())!.height).toBeGreaterThanOrEqual(40);
    await expect(team.locator('.your-team__details')).toBeHidden();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
  }
  for (const width of [1024, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    await expect(team.locator('.your-team__details'), `at ${width} px`).toBeVisible();
    await expect(team.locator('.your-team__summary')).toBeHidden();
  }
});

// The link beside a heading is a tall target; that must not push the heading.
for (const theme of ['daylight', 'skyblue']) {
  test(`Home page in ${theme}: a link beside a heading does not move it`, async ({ page }) => {
    await page.context().addCookies([{ name: 'theme', value: theme, url: 'http://nginx', sameSite: 'Lax' }]);
    await loginAs(page, 'captain1');
    for (const width of [320, 402, 768, 1024, 1280]) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto('/');
      await expect(page.locator('.your-team__line, .your-team__details').filter({ visible: true }).first()).toBeVisible();
      const heads = await page.locator('main .section-head').evaluateAll((all) => all.map((head) => {
        const title = head.querySelector('.section-head__title')!.getBoundingClientRect();
        const next = head.nextElementSibling!.getBoundingClientRect();
        const link = head.querySelector('.section-head__more')?.getBoundingClientRect();
        return { top: title.top, below: Math.round(next.top - title.bottom), tall: link?.height ?? 44, over: link ? link.bottom - next.top : 0 };
      }));
      expect(heads, `at ${width} px`).toHaveLength(3);
      for (const head of heads) {
        expect(Math.abs(head.below - 12), `room under a heading at ${width} px: ${head.below}`).toBeLessThanOrEqual(1);
        expect(head.tall).toBeGreaterThanOrEqual(44);
        expect(head.over, 'the target ends where the content starts').toBeLessThanOrEqual(1);
      }
      if (width >= 1024) {
        expect(Math.abs(heads[1].top - heads[2].top), `one height at ${width} px`).toBeLessThanOrEqual(1);
      }
    }
  });
}

// The frame of a focused link beside a heading reaches over the content below:
// it looks the same with and without that content.
test('Home page in Daylight: nothing covers the frame of a focused link beside a heading', async ({ page }) => {
  await page.context().addCookies([{ name: 'theme', value: 'daylight', url: 'http://nginx', sameSite: 'Lax' }]);
  await page.setViewportSize({ width: 402, height: 900 });
  await page.goto('/');
  const link = page.locator('.news-strip .section-head__more');
  await page.locator('main .home-intro__actions a').last().focus();
  await page.keyboard.press('Tab');
  await expect(link).toBeFocused();
  const box = (await link.boundingBox())!;
  const { offset, width } = await link.evaluate((el) => ({ offset: parseFloat(getComputedStyle(el).outlineOffset), width: parseFloat(getComputedStyle(el).outlineWidth) }));
  // Whole pixels inside the frame: WebKit takes a part of a pixel as all of it,
  // and with it a line of the content below.
  const clip = { x: box.x + 12, y: Math.ceil(box.y + box.height + offset), width: box.width - 24, height: Math.floor(width) - 1 };
  expect(clip.height).toBeGreaterThan(0);
  const seen = await page.screenshot({ clip });
  await page.locator('.news-feed').evaluate((feed) => { feed.style.visibility = 'hidden'; });
  expect(seen.equals(await page.screenshot({ clip }))).toBe(true);
});

// In the narrowest column that shows them, the last matches must fit the box:
// no column cut off and no word split across two lines ("agains t"). Breaks at
// a hyphen are fine.
test.describe('Home page: Your team in a narrow column', () => {
  test.use({ viewport: { width: 1024, height: 800 } });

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
