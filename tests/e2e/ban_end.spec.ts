import { test, expect, type Page } from '@playwright/test';

// The ban page says when the ban will end before it is sent
// (assets/controllers/ban_end_controller.js). No test account may ban, so its
// "How long" group stands in here; UserBanPageTest keeps the markup.
// The ends are those of tests/Enum/BanLengthEnumTest.php, written out by hand.

const NOW = new Date('2026-09-27T18:30:00Z');

const LENGTHS = { '1w': '1 week', '2w': '2 weeks', '1m': '1 month', '3m': '3 months', none: 'No end', date: 'Until a date' };

async function openGroup(page: Page, now = NOW, checked = ''): Promise<void> {
  await page.clock.install({ time: now });
  await page.goto('/bans', { waitUntil: 'networkidle' });
  // From here on time passes only when a test says so.
  await page.clock.pauseAt(new Date(now.getTime() + 30_000));
  await page.locator('main').evaluate((main, { lengths, checked, today }) => main.insertAdjacentHTML('afterbegin', `
    <fieldset data-controller="ban-end" data-action="input->ban-end#choose">
      ${Object.entries(lengths).map(([value, text]) => `<label><input type="radio" name="length" value="${value}"${value === checked ? ' checked' : ''}>${text}</label>`).join('')}
      <label>Last day <input type="date" min="${today}"></label>
      <div class="ban-end" aria-hidden="true">
        <p hidden data-ban-end-target="ends">The ban ends <strong data-ban-end-target="end"></strong>.</p>
        <p hidden data-ban-end-target="noEnd">The ban has no end.</p>
      </div>
      <p class="visually-hidden" role="status" data-ban-end-target="status"></p>
    </fieldset>`), { lengths: LENGTHS, checked, today: now.toISOString().slice(0, 10) });
}

const sentence = (page: Page) => page.locator('.ban-end > p:visible');
const status = (page: Page) => page.locator('fieldset [role="status"]');

test.describe('in Berlin', () => {
  test.use({ timezoneId: 'Europe/Berlin' });

  test('the sentence names the end of the chosen length', async ({ page }) => {
    await openGroup(page);
    await expect(sentence(page)).toHaveCount(0);

    for (const [length, end] of [
      ['1 week', 'Sun, 4 Oct 2026, 20:30 UTC+2'],
      ['2 weeks', 'Sun, 11 Oct 2026, 20:30 UTC+2'],
      // The clocks go back in between: the same moment in UTC, an hour earlier here.
      ['1 month', 'Tue, 27 Oct 2026, 19:30 UTC+1'],
      ['3 months', 'Sun, 27 Dec 2026, 19:30 UTC+1'],
    ]) {
      await page.getByLabel(length, { exact: true }).check();
      await expect(sentence(page), length).toHaveText(`The ban ends ${end}.`);
    }

    await page.getByLabel('No end').check();
    await expect(sentence(page)).toHaveText('The ban has no end.');
  });

  // A date with a clock is two parts wherever one is written
  // (docs/design/daylight.md, "Dates day first"), so this one breaks between
  // them too. Read aloud it is still one sentence.
  test('the end is a date in two parts, and reads as before', async ({ page }) => {
    await openGroup(page);
    await page.getByLabel('1 week', { exact: true }).check();

    const end = page.locator('[data-ban-end-target="end"]');
    expect(await end.evaluate((el) => [...el.childNodes].map((node) => node.nodeType === Node.TEXT_NODE ? node.textContent : (node as Element).className)))
      .toEqual(['when__part when__part--date', ' ', 'when__part when__part--clock']);
    await expect(sentence(page)).toHaveText('The ban ends Sun, 4 Oct 2026, 20:30 UTC+2.');

    await page.clock.runFor(600);
    await expect(status(page)).toHaveText('The ban ends Sun, 4 Oct 2026, 20:30 UTC+2.');

    await page.getByLabel('No end').check();
    await expect(end.locator('.when__part')).toHaveCount(0);
  });

  test('"Until a date" ends when that day is over in UTC', async ({ page }) => {
    await openGroup(page);
    await page.getByLabel('Until a date').check();
    await expect(sentence(page), 'no day yet').toHaveCount(0);

    await page.getByLabel('Last day').fill('2026-10-31');
    await expect(sentence(page)).toHaveText('The ban ends Sun, 1 Nov 2026, 01:00 UTC+1.');

    // Half a year ("0002") and a day before today are no end the website takes.
    for (const day of ['0002-10-31', '2026-09-26', '']) {
      await page.getByLabel('Last day').fill(day);
      await expect(sentence(page), day).toHaveCount(0);
    }
    await page.getByLabel('Last day').fill('2026-09-27');
    await expect(sentence(page), 'today').toHaveText('The ban ends Mon, 28 Sep 2026, 02:00 UTC+2.');
  });

  test('a day typed beside another length changes nothing', async ({ page }) => {
    await openGroup(page);
    await page.getByLabel('1 week').check();
    await page.getByLabel('Last day').fill('2026-10-31');
    await expect(sentence(page)).toHaveText('The ban ends Sun, 4 Oct 2026, 20:30 UTC+2.');
  });

  test('a length chosen before the page came back has its sentence', async ({ page }) => {
    await openGroup(page, NOW, '1w');
    await expect(sentence(page)).toHaveText('The ban ends Sun, 4 Oct 2026, 20:30 UTC+2.');
  });

  test('the end moves on while the page is open, without a word to screen readers', async ({ page }) => {
    await openGroup(page);
    await page.getByLabel('1 week').check();
    await page.clock.runFor(1_000);
    await expect(status(page)).toHaveText('The ban ends Sun, 4 Oct 2026, 20:30 UTC+2.');
    await page.clock.runFor(120_000);
    await expect(sentence(page)).toHaveText('The ban ends Sun, 4 Oct 2026, 20:32 UTC+2.');
    await expect(status(page)).toHaveText('The ban ends Sun, 4 Oct 2026, 20:30 UTC+2.');
  });

  test('screen readers hear the last choice only, after a pause', async ({ page }) => {
    await openGroup(page);
    await page.getByLabel('1 week').check();
    await page.clock.runFor(200);
    await page.keyboard.press('ArrowDown');
    await page.clock.runFor(400);
    await expect(sentence(page)).toHaveText('The ban ends Sun, 11 Oct 2026, 20:30 UTC+2.');
    await expect(status(page)).toBeEmpty();
    await page.clock.runFor(200);
    await expect(status(page)).toHaveText('The ban ends Sun, 11 Oct 2026, 20:30 UTC+2.');

    await page.getByLabel('Until a date').check();
    await page.clock.runFor(1_000);
    await expect(status(page), 'no old end stays behind').toBeEmpty();
  });
});

test.describe('in New York', () => {
  test.use({ timezoneId: 'America/New_York' });

  test('the end is in the viewer\'s zone', async ({ page }) => {
    await openGroup(page);
    await page.getByLabel('Until a date').check();
    await page.getByLabel('Last day').fill('2026-10-31');
    await expect(sentence(page)).toHaveText('The ban ends Sat, 31 Oct 2026, 20:00 UTC−4.');
  });
});

test.describe('in UTC', () => {
  test.use({ timezoneId: 'UTC' });

  test('a month from the 31st runs into the next month, as the website counts', async ({ page }) => {
    await openGroup(page, new Date('2027-01-31T18:30:00Z'));
    await page.getByLabel('1 month').check();
    await expect(sentence(page)).toHaveText('The ban ends Wed, 3 Mar 2027, 18:30 UTC.');
  });
});
