import { test, expect, type Page } from '@playwright/test';
import { loginAs } from './helpers/auth';

// When the web font is blocked or still loading, Daylight shows Verdana scaled
// to the room the web font takes, so pages do not grow or run over; a form
// field fits its column, not its content (design/daylight/README.md "Web fonts
// blocked"; the values come from design/_tools/fallback_metrics.mjs). The test
// browser has no Verdana, so the values are checked, not their effect.

const openMatchForm = async (page: Page, width: number) => {
  await page.setViewportSize({ width, height: 800 });
  await loginAs(page, 'referee1');
  await page.goto('/matches/create');
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'daylight');
};

test('the four Verdana faces arrive with their size and line metrics', async ({ page }) => {
  await openMatchForm(page, 1280);
  const faces = await page.evaluate(() => [...document.fonts]
    .filter((f) => f.family.replace(/"/g, '') === 'Atkinson Hyperlegible Next Fallback')
    .map((f) => [f.style, f.weight, f.sizeAdjust, f.ascentOverride, f.descentOverride, f.lineGapOverride].join(' ')));
  expect(faces).toEqual([
    'normal 200 549 86.8% 112.9% 36.9% 0%',
    'normal 550 800 83.8% 116.9% 38.2% 0%',
    'italic 200 549 86.8% 112.9% 36.9% 0%',
    'italic 550 800 83.8% 116.9% 38.2% 0%',
  ]);
});

test('text asks for the web font, then the scaled Verdana, then Verdana', async ({ page }) => {
  await openMatchForm(page, 1280);
  // The base typography adds one more sans-serif for every theme.
  expect(await page.evaluate(() => getComputedStyle(document.body).fontFamily))
    .toMatch(/^"Atkinson Hyperlegible Next", "Atkinson Hyperlegible Next Fallback", Verdana, system-ui, sans-serif(, sans-serif)?$/);
});

// The stylesheet waits for the font, so the page only comes when the font is
// asked for without it (templates/base.html.twig).
test('the web font loads beside the stylesheet, and only once', async ({ page }) => {
  const fonts: string[] = [];
  page.on('request', (request) => {
    if (/atkinson-hyperlegible-next-latin-wght-normal/.test(request.url())) fonts.push(request.url());
  });
  await page.route('**/assets/styles/app-*.css', async (route) => {
    await expect.poll(() => fonts.length, { message: 'asked for before the stylesheet is there' }).toBeGreaterThan(0);
    await route.continue();
  });

  await page.goto('/teams');
  await page.evaluate(() => document.fonts.ready);

  expect(await page.evaluate(() => document.fonts.check('16px "Atkinson Hyperlegible Next"'))).toBe(true);
  expect(fonts).toHaveLength(1);
});

test('a form field fits its column, not its content', async ({ page }) => {
  await openMatchForm(page, 1280);
  // A field in a grid column of 120 px (1fr): without min-width: 0 a date
  // field or a long option keeps the width its content wants (a wider font,
  // as Verdana, wants more) and runs out of its column.
  const widths = await page.evaluate(() => {
    const column = document.createElement('div');
    column.style.cssText = 'display: grid; grid-template-columns: 1fr; width: 120px';
    document.body.append(column);
    const fields = [
      Object.assign(document.createElement('input'), { className: 'form-input', type: 'datetime-local' }),
      Object.assign(document.createElement('select'), { className: 'form-select', innerHTML: '<option>A team with a name far wider than its column</option>' }),
      Object.assign(document.createElement('textarea'), { className: 'form-textarea', cols: 60 }),
      Object.assign(document.createElement('select'), { className: 'form-multiselect', multiple: true, innerHTML: '<option>A team with a name far wider than its column</option>' }),
    ];
    return fields.map((field) => {
      column.replaceChildren(field);
      return `${field.className} ${Math.round(field.getBoundingClientRect().width)}`;
    });
  });
  expect(widths).toEqual(['form-input 120', 'form-select 120', 'form-textarea 120', 'form-multiselect 120']);
});

for (const width of [320, 375]) {
  test(`at ${width} px every form field stays inside its card`, async ({ page }) => {
    await openMatchForm(page, width);
    await page.evaluate(() => document.fonts.ready);
    const past = await page.evaluate(() => {
      const out: string[] = [];
      for (const field of document.querySelectorAll<HTMLElement>('input:not([type=hidden]), select, textarea')) {
        const r = field.getBoundingClientRect();
        if (!r.width) continue;
        // Its right edge against the content edge of the nearest box that
        // draws itself (a border or a background): its card.
        let card = field.parentElement;
        for (; card && card !== document.body; card = card.parentElement) {
          const cs = getComputedStyle(card);
          if (cs.borderRightWidth !== '0px' || cs.backgroundColor !== 'rgba(0, 0, 0, 0)') break;
        }
        if (!card || card === document.body) continue;
        const cs = getComputedStyle(card);
        const edge = card.getBoundingClientRect().right - parseFloat(cs.borderRightWidth) - parseFloat(cs.paddingRight);
        if (r.right > edge + 0.5) out.push(`${field.getAttribute('name') || field.id} +${Math.round(r.right - edge)} px`);
      }
      return out;
    });
    expect(past).toEqual([]);
  });
}
