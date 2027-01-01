import { test, expect, devices, type Locator, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// Dates are written by the server in UTC (twig: time_tag) and shown by the browser
// in the viewer's zone (assets/controllers/when_controller.js), with the UTC time
// one hover or tap away. Players arrange matches across time zones, so a wrong
// time means a missed match: every expected text below is written out by hand.
// tests/Service/DateTimeFormatterTest.php checks the same moments on the server.

const MINUS = '−';

// "Now" for every test here, so "this year" is 2026 and summer time is on.
const NOW = new Date('2026-09-29T12:00:00Z');

// A late Saturday evening in UTC: already Sunday east of UTC.
const LATE_SATURDAY = '2026-09-26T23:30:00+00:00';
const LATE_SATURDAY_UTC = 'Sat, 26 Sep 2026, 23:30 UTC';

let probeCount = 0;

// Adds a <time> exactly as time_tag() writes it; Stimulus connects the real
// controller to it. Resolves once the controller has rendered it.
async function probe(page: Page, iso: string, style: string, wrapInLink = false): Promise<Locator> {
  const id = `time-probe-${++probeCount}`;
  await page.evaluate(({ id, iso, style, wrapInLink }) => {
    const time = document.createElement('time');
    time.className = 'when';
    time.setAttribute('datetime', iso);
    time.dataset.controller = 'when';
    time.dataset.whenStyleValue = style;
    time.textContent = '(server text)';

    const holder = document.createElement('p');
    holder.id = id;
    if (wrapInLink) {
      const link = document.createElement('a');
      link.href = '#';
      link.append(time);
      holder.append(link);
    } else {
      holder.append(time);
    }
    document.querySelector('main')!.append(holder);
  }, { id, iso, style, wrapInLink });

  const time = page.locator(`#${id} time`);
  await expect(time).toHaveAttribute('data-when-zone', /.+/);

  return time;
}

// What a sighted reader sees: without the screen-reader copy and the tooltip.
async function shownText(time: Locator): Promise<string> {
  return time.evaluate((element) => {
    const copy = element.cloneNode(true) as HTMLElement;
    copy.querySelectorAll('.when__utc, .when__tip').forEach((node) => node.remove());
    return (copy.textContent ?? '').replaceAll('\u00a0', ' ').trim();
  });
}

async function openNews(page: Page): Promise<void> {
  await page.clock.setFixedTime(NOW);
  await page.goto('/news');
}

type Case = { iso: string; style: string; shown: string };

const CASES: Record<string, Case[]> = {
  'Europe/Berlin': [
    { iso: LATE_SATURDAY, style: 'full', shown: 'Sun, 27 Sep 2026, 01:30 UTC+2' },
    { iso: LATE_SATURDAY, style: 'datetime', shown: 'Sun 27 Sep, 01:30 UTC+2' },
    { iso: LATE_SATURDAY, style: 'short', shown: '27 Sep' },
    { iso: LATE_SATURDAY, style: 'month', shown: 'Sep 2026' },
    // Summer time ends: 02:30 happens twice, only the offset tells them apart.
    { iso: '2026-10-25T00:30:00+00:00', style: 'full', shown: 'Sun, 25 Oct 2026, 02:30 UTC+2' },
    { iso: '2026-10-25T01:30:00+00:00', style: 'full', shown: 'Sun, 25 Oct 2026, 02:30 UTC+1' },
    // Summer time starts: 02:00 to 02:59 does not exist.
    { iso: '2026-03-29T01:00:00+00:00', style: 'full', shown: 'Sun, 29 Mar 2026, 03:00 UTC+2' },
    // New Year's Eve in UTC is already next year here; the year shows only when it
    // is not the viewer's current year.
    { iso: '2026-12-31T23:30:00+00:00', style: 'short', shown: '1 Jan 2027' },
    { iso: '2025-12-31T23:30:00+00:00', style: 'short', shown: '1 Jan' },
    // The day with its weekday, as when an invitation expires.
    { iso: LATE_SATURDAY, style: 'day', shown: 'Sun 27 Sep' },
    { iso: '2026-12-31T23:30:00+00:00', style: 'day', shown: 'Fri 1 Jan 2027' },
    // "Last seen", counted from NOW (14:00 here) by the viewer's calendar; the
    // same rules as DateTimeFormatter::ago() (tests/Service/DateTimeFormatterTest.php).
    { iso: '2026-09-29T11:59:40+00:00', style: 'ago', shown: 'just now' },
    { iso: '2026-09-29T11:48:00+00:00', style: 'ago', shown: '12 min ago' },
    { iso: '2026-09-29T09:00:00+00:00', style: 'ago', shown: '3 h ago' },
    // Monday in UTC, but already Tuesday 00:30 here: today, not yesterday.
    { iso: '2026-09-28T22:30:00+00:00', style: 'ago', shown: '13 h ago' },
    { iso: '2026-09-28T21:30:00+00:00', style: 'ago', shown: 'yesterday' },
    { iso: '2026-09-26T20:00:00+00:00', style: 'ago', shown: '3 days ago' },
    { iso: '2026-09-22T10:00:00+00:00', style: 'ago', shown: '7 days ago' },
    { iso: '2026-09-21T10:00:00+00:00', style: 'ago', shown: '21 Sep' },
    // The age beside a date, the same rules as DateTimeFormatter::age().
    { iso: '2026-09-28T22:30:00+00:00', style: 'age', shown: '13 h ago' },
    { iso: '2026-09-28T21:30:00+00:00', style: 'age', shown: 'yesterday' },
    { iso: '2026-09-21T10:00:00+00:00', style: 'age', shown: '8 days ago' },
    { iso: '2026-08-01T10:00:00+00:00', style: 'age', shown: '59 days ago' },
    { iso: '2026-07-31T10:00:00+00:00', style: 'age', shown: '2 months ago' },
    { iso: '2025-09-30T10:00:00+00:00', style: 'age', shown: '12 months ago' },
    { iso: '2025-09-29T10:00:00+00:00', style: 'age', shown: '1 year ago' },
    { iso: '2022-08-01T10:00:00+00:00', style: 'age', shown: '4 years ago' },
    // Ahead, as when an invitation expires: the same steps with "in".
    { iso: '2026-09-29T12:12:00+00:00', style: 'age', shown: 'in 12 min' },
    { iso: '2026-09-29T15:00:00+00:00', style: 'age', shown: 'in 3 h' },
    // Tuesday 23:30 in UTC is already Wednesday 01:30 here: not today.
    { iso: '2026-09-29T23:30:00+00:00', style: 'age', shown: 'tomorrow' },
    { iso: '2026-10-04T10:00:00+00:00', style: 'age', shown: 'in 5 days' },
    { iso: '2026-12-01T10:00:00+00:00', style: 'age', shown: 'in 2 months' },
  ],
  'America/New_York': [
    { iso: LATE_SATURDAY, style: 'full', shown: `Sat, 26 Sep 2026, 19:30 UTC${MINUS}4` },
    { iso: LATE_SATURDAY, style: 'datetime', shown: `Sat 26 Sep, 19:30 UTC${MINUS}4` },
    { iso: '2026-11-01T05:30:00+00:00', style: 'full', shown: `Sun, 1 Nov 2026, 01:30 UTC${MINUS}4` },
    { iso: '2026-11-01T06:30:00+00:00', style: 'full', shown: `Sun, 1 Nov 2026, 01:30 UTC${MINUS}5` },
    // Already 2027 in UTC, still this year's New Year's Eve here.
    { iso: '2027-01-01T03:00:00+00:00', style: 'short', shown: '31 Dec' },
  ],
  'Asia/Tokyo': [
    { iso: LATE_SATURDAY, style: 'full', shown: 'Sun, 27 Sep 2026, 08:30 UTC+9' },
  ],
  'Asia/Kolkata': [
    { iso: LATE_SATURDAY, style: 'full', shown: 'Sun, 27 Sep 2026, 05:00 UTC+5:30' },
  ],
  'America/St_Johns': [
    { iso: LATE_SATURDAY, style: 'full', shown: `Sat, 26 Sep 2026, 21:00 UTC${MINUS}2:30` },
  ],
  'Pacific/Kiritimati': [
    { iso: LATE_SATURDAY, style: 'datetime', shown: 'Sun 27 Sep, 13:30 UTC+14' },
  ],
};

for (const [zone, cases] of Object.entries(CASES)) {
  test.describe(`Viewer in ${zone}`, () => {
    test.use({ timezoneId: zone });

    test('sees every date in their zone, with the UTC time at hand', async ({ page }) => {
      await openNews(page);

      for (const { iso, style, shown } of cases) {
        const time = await probe(page, iso, style);
        const label = `${iso} as ${style}`;

        // The text is what counts. The zone name is not compared: browsers may
        // report an older alias ("Asia/Calcutta" for "Asia/Kolkata").
        expect(await shownText(time), label).toBe(shown);
        await expect(time, label).toHaveAttribute('datetime', iso);
        // An age stands beside its date, which holds the UTC time already.
        if (style === 'age') {
          await expect(time.locator('button, .when__tip'), label).toHaveCount(0);
          continue;
        }
        // The tooltip always holds the full UTC moment – even for a bare day,
        // because it explains why the day may differ from UTC.
        await expect(time.locator('.when__tip'), label).toHaveText(formatUtcFull(iso));
      }
    });
  });
}

// The UTC text the tooltip must show, written independently of the app's code.
function formatUtcFull(iso: string): string {
  const d = new Date(iso);
  const weekday = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][d.getUTCDay()];
  const month = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'][d.getUTCMonth()];
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${weekday}, ${d.getUTCDate()} ${month} ${d.getUTCFullYear()}, ${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())} UTC`;
}

test.describe('Viewer on UTC time', () => {
  test.use({ timezoneId: 'UTC' });

  test('sees UTC without a tooltip, which would only repeat it', async ({ page }) => {
    await openNews(page);

    const full = await probe(page, LATE_SATURDAY, 'full');
    expect(await shownText(full)).toBe(LATE_SATURDAY_UTC);
    await expect(full.locator('button, .when__tip')).toHaveCount(0);

    // The server always writes the year; this year's is dropped here, too.
    const short = await probe(page, LATE_SATURDAY, 'short');
    expect(await shownText(short)).toBe('26 Sep');
  });
});

test.describe('Viewer in London', () => {
  test.use({ timezoneId: 'Europe/London' });

  test('reads UTC in winter (zero offset) and UTC+1 in summer', async ({ page }) => {
    await openNews(page);

    const winter = await probe(page, '2026-12-01T12:00:00+00:00', 'full');
    expect(await shownText(winter)).toBe('Tue, 1 Dec 2026, 12:00 UTC');
    await expect(winter.locator('.when__tip')).toHaveCount(0);

    const summer = await probe(page, '2026-07-01T12:00:00+00:00', 'full');
    expect(await shownText(summer)).toBe('Wed, 1 Jul 2026, 13:00 UTC+1');
    await expect(summer.locator('.when__tip')).toHaveText('Wed, 1 Jul 2026, 12:00 UTC');
  });
});

test.describe('Profile zone', () => {
  test.use({ timezoneId: 'Europe/Berlin' });

  test("a player's profile zone wins over the browser's; an unknown one is ignored", async ({ page }) => {
    await openNews(page);

    // The layout writes this for logged-in players (tests/Application/LayoutTimezoneTest.php).
    await page.evaluate(() => { document.documentElement.dataset.userTimezone = 'Asia/Tokyo'; });
    const tokyo = await probe(page, LATE_SATURDAY, 'full');
    expect(await shownText(tokyo)).toBe('Sun, 27 Sep 2026, 08:30 UTC+9');

    await page.evaluate(() => { document.documentElement.dataset.userTimezone = 'Mars/Olympus_Mons'; });
    const berlin = await probe(page, LATE_SATURDAY, 'full');
    expect(await shownText(berlin)).toBe('Sun, 27 Sep 2026, 01:30 UTC+2');
  });
});

test.describe('UTC tooltip on a desktop', () => {
  test.use({ timezoneId: 'Europe/Berlin' });

  test('opens on hover, stays while the pointer moves onto it, and closes after', async ({ page }) => {
    await openNews(page);
    const time = await probe(page, LATE_SATURDAY, 'datetime');
    const trigger = time.getByRole('button');
    const tip = time.locator('.when__tip');

    await expect(tip).toBeHidden();
    await trigger.hover();
    await expect(tip).toBeVisible();
    await expect(tip).toHaveText(LATE_SATURDAY_UTC);

    // Fully inside the window, right next to the date.
    const [tipBox, triggerBox] = [await tip.boundingBox(), await trigger.boundingBox()];
    const viewport = page.viewportSize()!;
    expect(tipBox!.x).toBeGreaterThanOrEqual(0);
    expect(tipBox!.x + tipBox!.width).toBeLessThanOrEqual(viewport.width);
    expect(Math.abs(tipBox!.y - (triggerBox!.y + triggerBox!.height))).toBeLessThan(20);

    await tip.hover();
    await page.waitForTimeout(400);
    await expect(tip).toBeVisible();

    await page.mouse.move(0, 0);
    await expect(tip).toBeHidden();
  });

  test('a click after hovering keeps it open; Escape closes it', async ({ page }) => {
    await openNews(page);
    const time = await probe(page, LATE_SATURDAY, 'datetime');
    const trigger = time.getByRole('button');
    const tip = time.locator('.when__tip');

    await trigger.hover();
    await expect(tip).toBeVisible();
    await trigger.click();
    await page.mouse.move(0, 0);
    await page.waitForTimeout(400);
    await expect(tip).toBeVisible();

    await page.keyboard.press('Escape');
    await expect(tip).toBeHidden();
  });

  test('works with the keyboard, and screen readers hear the UTC time without it', async ({ page }) => {
    await openNews(page);
    const time = await probe(page, LATE_SATURDAY, 'datetime');

    const trigger = time.getByRole('button', { name: `Sun 27 Sep, 01:30 UTC+2 (${LATE_SATURDAY_UTC})` });
    await expect(trigger).toHaveCount(1);

    await trigger.focus();
    await page.keyboard.press('Enter');
    await expect(time.locator('.when__tip')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(time.locator('.when__tip')).toBeHidden();
  });

  test('inside a link it is a title instead: a button cannot sit in a link', async ({ page }) => {
    await openNews(page);
    const time = await probe(page, LATE_SATURDAY, 'datetime', true);

    await expect(time.locator('button, .when__tip')).toHaveCount(0);
    await expect(time).toHaveAttribute('title', LATE_SATURDAY_UTC.replace(' UTC', '\u00a0UTC'));
    expect(await shownText(time)).toBe('Sun 27 Sep, 01:30 UTC+2');
    await expect(time.locator('.when__utc')).toHaveText(` (${LATE_SATURDAY_UTC})`);
  });
});

// devices[...] sets the browser type, which a describe block may not change.
const { defaultBrowserType: _ignored, ...phone } = devices['Pixel 7'];

test.describe('A date inside a sentence', () => {
  test.use({ timezoneId: 'America/New_York', viewport: { width: 375, height: 900 } });

  // The date is a button for its tooltip; Chrome may break the line after a
  // button, so a comma after it would start a line of its own.
  test('keeps the comma after it on its own line, also back from another page', async ({ page }) => {
    // Active Team1 plays fixed matches only, one of them a fun match six days
    // before the fixtures were loaded. Whoever plays in the random league has
    // any number of them.
    await page.goto('/teams');
    await page.getByRole('link', { name: 'Active Team1', exact: true }).first().click();
    const note = page.locator('.stats__note').first();
    await expect(note.locator('.when__trigger')).toHaveCount(1);
    // The year shows only when it is not this one.
    const sentence = /Not counted: \d{1,2} [A-Z][a-z]{2}(?: \d{4})?\s*\([A-Z][a-z]{2}, \d{1,2} [A-Z][a-z]{2} \d{4}, \d+:\d+\sUTC\)\s*, fun match\.\s*$/;
    await expect(note).toHaveText(sentence, { useInnerText: true });

    const sameLine = () => note.evaluate((element) => {
      const date = element.querySelector('.when__trigger')!.getBoundingClientRect();
      const walk = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
      const range = document.createRange();
      for (let text = walk.nextNode(); text; text = walk.nextNode()) {
        const at = text.textContent!.indexOf(',');
        if (at >= 0 && text.parentElement!.closest('.when__utc, .when__tip') === null && !text.textContent!.includes('Not counted')) {
          range.setStart(text, at);
          range.setEnd(text, at + 1);
          return Math.abs(range.getBoundingClientRect().top - date.top) < 4;
        }
      }
      return false;
    });
    expect(await sameLine()).toBe(true);
    // Whether a line ends right after the date depends on the words around
    // it and on the width. What holds at any width: the comma is in one box
    // with the date, and that box does not wrap.
    const glued = () => note.locator('.when__glue').evaluateAll((boxes) => boxes.map((box) => [
      box.firstElementChild!.className,
      box.lastChild!.textContent,
      getComputedStyle(box).whiteSpace,
    ]));
    expect(await glued()).toEqual([['when__trigger', ',', 'nowrap']]);

    await page.goto('/teams');
    await page.goBack();
    await expect(note).toHaveText(sentence, { useInnerText: true });
    expect(await sameLine()).toBe(true);
    expect(await glued()).toEqual([['when__trigger', ',', 'nowrap']]);
  });
});

test.describe('UTC tooltip on a phone', () => {
  test.use({ ...phone, timezoneId: 'Europe/Berlin' });

  test('opens on tap and closes on a tap elsewhere', async ({ page }) => {
    await openNews(page);
    const time = await probe(page, LATE_SATURDAY, 'datetime');
    const tip = time.locator('.when__tip');

    await time.getByRole('button').tap();
    await expect(tip).toBeVisible();
    await expect(tip).toHaveText(LATE_SATURDAY_UTC);
    const tipBox = (await tip.boundingBox())!;
    expect(tipBox.x).toBeGreaterThanOrEqual(0);
    expect(tipBox.x + tipBox.width).toBeLessThanOrEqual(page.viewportSize()!.width);

    await page.locator('h1').tap();
    await expect(tip).toBeHidden();
  });
});

// A date with a clock is two parts, the date and the clock with its zone
// (docs/design/daylight.md, "Dates day first"). The order comes from
// localParts() in assets/lib/local_time.js; here only the expected texts of
// the English order name it.
type Part = { kind: string; text: string };

async function partsOf(time: Locator): Promise<{ parts: Part[]; between: string[] }> {
  return time.evaluate((element) => {
    const spans = [...element.querySelectorAll('.when__part')];
    return {
      parts: spans.map((span) => ({ kind: span.className, text: span.textContent ?? '' })),
      // What stands between two parts in the page.
      between: spans.slice(1).map((span) => span.previousSibling?.nodeType === Node.TEXT_NODE ? span.previousSibling.textContent ?? '' : '(no text)'),
    };
  });
}

test.describe('A date with a clock', () => {
  test.use({ timezoneId: 'Europe/Berlin' });

  test('is written as two parts with one space between, however it is shown', async ({ page }) => {
    await openNews(page);

    const expected = (date: string): Part[] => [
      { kind: 'when__part when__part--date', text: date },
      { kind: 'when__part when__part--clock', text: '01:30\u00a0UTC+2' },
    ];
    // As a button for its tooltip, and inside a link, where it has a title.
    for (const [style, inLink, date] of [['datetime', false, 'Sun 27 Sep,'], ['full', false, 'Sun, 27 Sep 2026,'], ['datetime', true, 'Sun 27 Sep,']] as const) {
      const written = await partsOf(await probe(page, LATE_SATURDAY, style, inLink));
      expect(written.parts, `${style}${inLink ? ' in a link' : ''}`).toEqual(expected(date));
      expect(written.between, style).toEqual([' ']);
    }

    // A date without a clock is one piece of text, as before.
    for (const style of ['short', 'month', 'day', 'ago', 'age']) {
      await expect((await probe(page, LATE_SATURDAY, style)).locator('.when__part'), style).toHaveCount(0);
    }
  });

  test('breaks only between its two parts where there is little room', async ({ page }) => {
    await openNews(page);

    for (const [style, inLink] of [['full', false], ['datetime', false], ['datetime', true]] as const) {
      const time = await probe(page, LATE_SATURDAY, style, inLink);
      const lines = await time.evaluate((element) => {
        // Room for the longer part and a little more, but not for both.
        const parts = [...element.querySelectorAll<HTMLElement>('.when__part')];
        const widest = Math.max(...parts.map((part) => part.getBoundingClientRect().width));
        (element.closest('p') as HTMLElement).style.width = `${widest + 12}px`;
        return parts.map((part) => ({ boxes: part.getClientRects().length, top: Math.round(part.getBoundingClientRect().top) }));
      });
      const label = `${style}${inLink ? ' in a link' : ''}`;
      expect(lines.map((line) => line.boxes), `${label}: no part breaks inside`).toEqual([1, 1]);
      expect(lines[1].top, `${label}: the line breaks between the parts, or this proves nothing`).toBeGreaterThan(lines[0].top);
    }
  });
});

test.describe('A date with a clock, for a viewer on UTC time', () => {
  test.use({ timezoneId: 'UTC' });

  test('has the same two parts, without a button', async ({ page }) => {
    await openNews(page);

    const written = await partsOf(await probe(page, LATE_SATURDAY, 'datetime'));
    expect(written.parts).toEqual([
      { kind: 'when__part when__part--date', text: 'Sat 26 Sep,' },
      { kind: 'when__part when__part--clock', text: '23:30\u00a0UTC' },
    ]);
    expect(written.between).toEqual([' ']);
  });
});

// "28 Dec 2026" has no second part, so it has no place to break: in the list of
// teams it stood on two lines on tablets, and for UTC viewers on phones.
for (const timezoneId of ['UTC', 'Europe/Berlin']) {
  test.describe(`A date without a clock, viewer in ${timezoneId}`, () => {
    test.use({ timezoneId });

    test('stays on one line in the list of teams', async ({ page }) => {
      await page.goto('/teams');
      const dates = page.locator('main table time[data-when-style-value="short"]');
      await expect(dates.first()).toHaveAttribute('data-when-zone', timezoneId);
      await dates.evaluateAll((times) => times.forEach((time) => {
        document.createTreeWalker(time, NodeFilter.SHOW_TEXT).nextNode()!.nodeValue = '28 Dec 2026';
      }));

      for (const theme of ['daylight', 'skyblue', 'blossom', '6x7']) {
        await page.evaluate((chosen) => { document.documentElement.dataset.theme = chosen; }, theme);
        for (const width of [320, 390, 640, 700, 768, 820]) {
          await page.setViewportSize({ width, height: 800 });
          const seen = await dates.evaluateAll((times) => times.filter((time) => time.checkVisibility()).map((time) => {
            const range = document.createRange();
            range.selectNodeContents(document.createTreeWalker(time, NodeFilter.SHOW_TEXT).nextNode()!);
            return new Set([...range.getClientRects()].map((line) => Math.round(line.top))).size;
          }));
          expect(seen.length).toBeGreaterThan(0);
          expect.soft(seen.filter((lines) => lines > 1).length, `broken dates, ${theme} at ${width} px`).toBe(0);
          expect.soft(await page.locator('main .table-wrapper').evaluate((box) => box.scrollWidth - box.clientWidth), `the table in its frame, ${theme} at ${width} px`).toBeLessThanOrEqual(1);
        }
      }
    });
  });
}

test('the server writes the two parts in the order the script does, so nothing moves when it connects', async ({ page, request }) => {
  const html = await (await request.get('/matches')).text();
  const server = [...html.matchAll(/<time class="when"[^>]*data-when-style-value="(?:full|datetime)"[^>]*>(.*?)<\/time>/gs)]
    .map(([, inner]) => [...inner.matchAll(/class="(when__part when__part--[a-z]+)"/g)].map(([, kind]) => kind));
  expect(server.length, 'the match list shows dates with a clock').toBeGreaterThan(0);

  await page.goto('/matches');
  await expect(page.locator('time.when:not([data-when-zone])')).toHaveCount(0);
  const script = await page.locator('time.when[data-when-style-value="full"], time.when[data-when-style-value="datetime"]').evaluateAll((times) =>
    times.map((time) => [...time.querySelectorAll('.when__part')].map((part) => part.className)));

  expect(server.every((kinds) => kinds.length === 2), 'two parts from the server').toBe(true);
  expect(script).toEqual(server);
});

// ---------------------------------------------------------------------------
// The rule (docs/design/daylight.md): every clock time carries its zone as UTC±n.
// Checked on the real pages, as the three kinds of viewer see them.

// A clock time, but not the "2:30" of an offset like "UTC−2:30".
const CLOCK = /(?<![\d:+\u2212-])(\d{1,2}):(\d{2})(?!\d)/g;
const HAS_CLOCK = /\d{1,2}:\d{2}/;
// "UTC" or "UTC±n[:mm]", and nothing offset-like left over after it.
const ZONE_AFTER_CLOCK = /^ UTC(?:[+−]\d{1,2}(?::\d{2})?)?(?![\d:+−-])/;

function clockTimesWithoutZone(text: string): string[] {
  const missing: string[] = [];
  for (const match of text.matchAll(CLOCK)) {
    const rest = text.slice(match.index! + match[0].length);
    if (!ZONE_AFTER_CLOCK.test(rest)) {
      missing.push(`"${match[0]}" in "${text}"`);
    }
  }
  return missing;
}

// Checks every <time> on the page once all dates are converted: each clock time
// says its zone, and each machine-readable instant is UTC.
async function checkPage(page: Page, path: string, expectClockTimes: boolean): Promise<void> {
  await page.goto(path);
  await expect(page.locator('time.when:not([data-when-zone])')).toHaveCount(0);

  const times = await page.locator('time').evaluateAll((elements) =>
    elements.map((element) => ({
      text: (element.textContent ?? '').replace(/\s+/g, ' ').trim(),
      datetime: element.getAttribute('datetime') ?? '',
    })),
  );

  const missing = times.flatMap(({ text }) => clockTimesWithoutZone(text));
  expect(missing, `${path}: every clock time must carry its zone`).toEqual([]);

  // The machine-readable instant is always UTC, whatever the viewer's zone.
  for (const { datetime } of times) {
    expect(datetime, path).toMatch(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/);
  }

  if (expectClockTimes) {
    const clocks = times.filter(({ text }) => HAS_CLOCK.test(text));
    expect(clocks.length, `${path} should show clock times, or this check proves nothing`).toBeGreaterThan(0);
  }
}

async function firstLink(page: Page, listPath: string, selector: string): Promise<string> {
  await page.goto(listPath);
  const href = await page.locator(selector).first().getAttribute('href');
  expect(href, `${listPath} has a ${selector}`).toBeTruthy();
  return href!;
}

test('the zone check itself catches clock times without a UTC±n zone', () => {
  for (const good of ['Sat, 26 Sep 2026, 23:30 UTC', 'Sun 27 Sep, 01:30 UTC+2', `21:00 UTC${MINUS}2:30`, 'active 1 min ago', '27 Sep']) {
    expect(clockTimesWithoutZone(good), good).toEqual([]);
  }
  for (const bad of ['Sat 26 Sep, 19:30', '2026-09-26 23:30', '01:30 CEST', '01:30 GMT+2', '01:30 UTC+2:3x', '19:30 UTC-4']) {
    expect(clockTimesWithoutZone(bad), bad).toHaveLength(1);
  }
});

// The zone as the time zone field lists it (the user, 2026-12-16).
const FOOTER_ZONE: Record<string, string> = {
  'Europe/Berlin': 'Times in Europe / Berlin (UTC+2)',
  'America/New_York': `Times in America / New York (UTC${MINUS}4)`,
  UTC: 'Times in UTC',
};

for (const zone of ['Europe/Berlin', 'America/New_York', 'UTC']) {
  test.describe(`Zones on every page, viewer in ${zone}`, () => {
    test.use({ timezoneId: zone });

    test('public pages', async ({ page }) => {
      await page.clock.setFixedTime(NOW);

      await checkPage(page, '/matches', true);
      await checkPage(page, await firstLink(page, '/matches', 'table.match-table th[scope="rowgroup"] a'), true);
      await checkPage(page, '/news', false);
      await checkPage(page, await firstLink(page, '/news', '.news-entry__title a'), true);
      await checkPage(page, '/users', false);

      await expect(page.locator('.site-footer__timezone')).toHaveText(FOOTER_ZONE[zone]);
    });

    test('pages of a logged-in player', async ({ page }) => {
      await page.clock.setFixedTime(NOW);
      await loginAs(page, 'player1');

      await checkPage(page, '/messages', false);
      await checkPage(page, await firstLink(page, '/messages', 'a.message-list-item__link'), true);
      await checkPage(page, '/teams/invitations', false);
    });

    test('pages of an admin', async ({ page }) => {
      await page.clock.setFixedTime(NOW);
      await loginAs(page, 'admin1');

      await checkPage(page, '/servers', false);
    });
  });
}
