import { test, expect } from '@playwright/test';
import type { Locator, Page } from '@playwright/test';

test('Secondary button has correct background color in skyblue theme', async ({ page }) => {
  await page.goto('/');

  // Inject a secondary button and apply the theme to test its computed style
  const backgroundColor = await page.evaluate(() => {
    document.documentElement.setAttribute('data-theme', 'skyblue');
    const btn = document.createElement('button');
    btn.className = 'btn btn--secondary';
    document.body.appendChild(btn);
    return window.getComputedStyle(btn).backgroundColor;
  });

  expect(backgroundColor).toBe('rgb(255, 255, 255)');
});

test('Fabulous uses muted dividers and outlined secondary buttons with visible keyboard focus', async ({ page }) => {
  await page.goto('/');
  await page.locator('#theme-switcher').selectOption('fabulous');
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'fabulous');
  await page.evaluate(() => {
    const fixture = document.createElement('section');
    fixture.id = 'fabulous-fixture';
    fixture.className = 'container p-6';
    fixture.innerHTML = `
      <article class="card"><header class="card__header">News</header></article>
      <table class="table table--striped">
        <thead><tr><th>Matches</th></tr></thead>
        <tbody><tr><td><a href="#fixture" class="btn btn--sm btn--secondary">View</a></td></tr></tbody>
      </table>`;
    document.body.appendChild(fixture);
  });
  const fixture = page.locator('#fabulous-fixture');
  await expect(fixture.locator('.card__header')).toHaveCSS('border-bottom-color', 'rgb(167, 139, 206)');
  await expect(fixture.locator('.card__header')).toHaveCSS('background-image', /linear-gradient/);
  await expect(fixture.locator('thead')).toHaveCSS('border-bottom-color', 'rgb(167, 139, 206)');

  const button = fixture.getByRole('link', { name: 'View' });
  await expect(button).toHaveCSS('color', 'rgb(76, 29, 149)');
  await expect(button).toHaveCSS('border-top-color', 'rgb(143, 112, 178)');
  await expect(button).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
  await button.hover();
  await expect(button).toHaveCSS('color', 'rgb(76, 29, 149)');
  await expect(button).toHaveCSS('border-top-color', 'rgb(124, 90, 158)');
  await expect(button).toHaveCSS('background-color', 'rgb(237, 228, 249)');

  await page.mouse.move(0, 0);
  await button.focus();
  // The Symfony web debug toolbar is injected as the last element of <body>, which puts
  // it right before the fixture. Since Symfony 8.1 its panels also open on keyboard focus,
  // so tabbing back would land inside the toolbar instead of the fixture. Drop the toolbar
  // so the keyboard round trip only walks through page content.
  await page.evaluate(() => {
    document.querySelectorAll('[id^="sfwdt"]').forEach((toolbar) => toolbar.remove());
  });
  await page.keyboard.press('Shift+Tab');
  await page.keyboard.press('Tab');
  await expect(button).toBeFocused();
  await expect(button).toHaveCSS('outline-style', 'solid');
  await expect(button).toHaveCSS('outline-width', '2px');
  await expect(button).toHaveCSS('outline-color', 'rgb(109, 40, 217)');
});

test('Simple orange links are vivid but meet AA contrast on every link surface', async ({ page }) => {
  await page.goto('/');
  await page.locator('#theme-switcher').selectOption('simple-orange');
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'simple-orange');
  await page.evaluate(() => {
    const fixture = document.createElement('section');
    fixture.id = 'simple-orange-fixture';
    fixture.className = 'container p-6';
    fixture.innerHTML = `
      <p class="body-copy">Body text with <a href="#fixture">an inline link</a>.</p>
      <article class="card"><div class="card__body"><p>Card body <a href="#fixture">card link</a></p></div></article>
      <table class="table table--striped"><tbody>
        <tr><td>Striped row <a href="#fixture">row link</a></td></tr>
        <tr><td>Plain row <a href="#fixture">row link</a></td></tr>
      </tbody></table>
      <p class="standalone"><a href="#fixture">link on the page background</a></p>`;
    document.body.appendChild(fixture);
  });
  const fixture = page.locator('#simple-orange-fixture');
  for (const selector of ['.body-copy a', '.card__body a', 'tbody tr:first-child a', 'tbody tr:last-child a', '.standalone a']) {
    await assertContrast(fixture.locator(selector));
  }
  // A hovered row tints the background while the link keeps its normal color.
  for (const row of await fixture.locator('tbody tr').all()) {
    await row.hover();
    await row.evaluate(node => Promise.all(node.getAnimations().map(animation => animation.finished)));
    await assertContrast(row.locator('a'));
  }
  // The hovered link switches to --link-hover-color and must stay AA too.
  const link = fixture.locator('.card__body a');
  await link.hover();
  await link.evaluate(node => Promise.all(node.getAnimations().map(animation => animation.finished)));
  await assertContrast(link);
});

type Color = number[];

function luminance(color: Color): number {
  return color.slice(0, 3).map(value => {
    const channel = value / 255;
    return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
  }).reduce((sum, value, index) => sum + value * [0.2126, 0.7152, 0.0722][index], 0);
}

function composite(foreground: Color, background: Color): Color {
  return background.slice(0, 3).map((value, index) =>
    foreground[index] * foreground[3] + value * (1 - foreground[3]));
}

function contrast(foreground: Color, backgrounds: Color[]): number {
  const rendered = backgrounds.map(background => luminance(composite(foreground, background)));
  const bounds = backgrounds.map(luminance);
  // Overlapping luminance intervals cannot establish a safe contrast bound.
  const light = Math.max(Math.min(...rendered), Math.min(...bounds));
  const dark = Math.min(Math.max(...rendered), Math.max(...bounds));
  return light <= dark ? 1 : (light + 0.05) / (dark + 0.05);
}

async function paint(locator: Locator, property = 'color', outside = false, pseudo: string | null = null) {
  return locator.evaluate((element, options) => {
    const parse = (value: string): number[] => {
      const match = value.match(/^rgba?\(([^)]+)\)$/);
      if (!match) throw new Error(`Unsupported contrast color: ${value}`);
      const channels = match[1].split(/[, /]+/).map(Number);
      return [...channels.slice(0, 3), channels[3] ?? 1];
    };
    const blend = (foreground: number[], background: number[]): number[] =>
      background.map((value, index) => foreground[index] * foreground[3] + value * (1 - foreground[3]));
    const envelope = (colors: number[][]): number[][] => [
      [0, 1, 2].map(index => Math.min(...colors.map(color => color[index]))),
      [0, 1, 2].map(index => Math.max(...colors.map(color => color[index]))),
    ];
    const layers = (image: string): string[] => {
      let depth = 0;
      let start = 0;
      const result: string[] = [];
      for (let index = 0; index < image.length; index++) {
        if (image[index] === '(') depth++;
        if (image[index] === ')') depth--;
        if (image[index] === ',' && depth === 0) {
          result.push(image.slice(start, index).trim());
          start = index + 1;
        }
      }
      result.push(image.slice(start).trim());
      return result;
    };
    const background = (node: Element | null): number[][] => {
      if (!node) return [[255, 255, 255], [255, 255, 255]];
      const style = getComputedStyle(node);
      if (style.opacity !== '1') throw new Error('Opacity requires separate disabled-state inspection');
      let bounds = background(node.parentElement).map(color => blend(parse(style.backgroundColor), color));
      if (style.backgroundImage !== 'none') {
        for (const layer of layers(style.backgroundImage).reverse()) {
          // The shared select arrow does not cover the text/background region.
          if (node.matches('.form-select') && layer.startsWith('url(')) continue;
          // Chromium omits the default sRGB interpolation clause when serializing.
          if (!/^(radial|linear)-gradient\(/.test(layer) || /\bin (?!srgb\b)/.test(layer)) {
            throw new Error(`Unbounded background image: ${layer}`);
          }
          const stops = [...layer.matchAll(/rgba?\([^)]+\)/g)].map(match => parse(match[0]));
          if (stops.length < 2) throw new Error(`Missing gradient stops: ${layer}`);
          // sRGB interpolation and source-over compositing stay within this
          // per-channel envelope, even where translucent gradient layers overlap.
          bounds = envelope(stops.flatMap(stop => bounds.map(color => blend(stop, color))));
        }
      }
      return bounds;
    };
    const style = getComputedStyle(element, options.pseudo);
    const value = style.getPropertyValue(options.property);
    const color = options.property === 'box-shadow' ? value.match(/rgba?\([^)]+\)/)?.[0] : value;
    if (!color) throw new Error(`Missing ${options.property}`);
    return {
      foreground: parse(color),
      backgrounds: background(options.outside ? element.parentElement : element),
      outlineStyle: style.outlineStyle,
      outlineWidth: parseFloat(style.outlineWidth),
      outlineOffset: parseFloat(style.outlineOffset),
      borderWidth: parseFloat(style.borderTopWidth),
      shadow: style.boxShadow,
    };
  }, { property, outside, pseudo });
}

async function assertContrast(locator: Locator, property = 'color', minimum = 4.5, outside = false, pseudo: string | null = null) {
  const colors = await paint(locator, property, outside, pseudo);
  expect(contrast(colors.foreground, colors.backgrounds), `${locator}: ${property}`).toBeGreaterThanOrEqual(minimum);
  return colors;
}

async function selectBlossom(page: Page) {
  await page.goto('/');
  await page.locator('#theme-switcher').selectOption('blossom');
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'blossom');
  await expect(page.locator('body')).toHaveCSS('background-color', 'rgb(255, 246, 248)');
}

async function addPaletteFixture(page: Page) {
  await page.evaluate(() => {
    const fixture = document.createElement('section');
    fixture.id = 'blossom-fixture';
    fixture.className = 'container p-6';
    fixture.innerHTML = `
      <h1 id="palette">Blossom palette</h1><p class="body-copy">Body text <a href="#palette">Link</a> <small>Small text</small></p>
      <nav class="nav"><a class="nav--item" href="#palette">Navigation</a>
        <a class="nav--item is-active" href="#palette" aria-current="page">Active navigation</a></nav>
      <article class="card card--hoverable"><header class="card__header"><h2>Card heading</h2></header>
        <div class="card__body"><p>Card body <a href="#palette">Card link</a></p><code>Inline code</code><pre>Code block</pre></div>
        <footer class="card__footer">Peach footer <a href="#palette">Footer link</a></footer></article>
      <table class="table table--striped"><caption>Table caption</caption><thead><tr><th>Heading</th></tr></thead>
        <tbody><tr><td>Striped row <a href="#palette">Row link</a></td></tr>
        <tr><td>Plain row <a href="#palette">Row link</a></td></tr></tbody></table>
      <div class="form-group"><label class="form-label" for="palette-input">Input label</label>
        <input id="palette-input" class="form-input" placeholder="Placeholder">
        <span class="form-help">Helper text</span><span class="form-error">Error text</span>
        <input class="form-input is-invalid" aria-invalid="true" value="Invalid input">
        <textarea class="form-textarea" placeholder="Textarea placeholder">Textarea</textarea>
        <select class="form-select"><option>Selection</option></select>
        <input class="form-input" disabled value="Disabled input"></div>
      <div class="btn-group"><button class="btn btn--primary">Primary</button>
        <button class="btn btn--secondary">Secondary</button><button class="btn btn--danger">Danger</button>
        <button class="btn btn--success">Success</button><button class="btn btn--primary" disabled>Disabled</button></div>`;
    document.body.appendChild(fixture);
  });
}

test('Blossom persists through navigation/reload and does not leak into existing themes', async ({ page, context }) => {
  await page.goto('/');
  const snapshot = () => page.evaluate(() => {
    const root = getComputedStyle(document.documentElement);
    return Object.fromEntries(Array.from(root).filter(name => name.startsWith('--')).map(name => [name, root.getPropertyValue(name)]));
  });
  const previous: Record<string, Awaited<ReturnType<typeof snapshot>>> = {};
  for (const theme of ['skyblue', 'fabulous']) {
    await page.locator('#theme-switcher').selectOption(theme);
    await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
    previous[theme] = await snapshot();
  }
  await page.locator('#theme-switcher').selectOption('blossom');
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'blossom');
  expect((await context.cookies()).find(cookie => cookie.name === 'theme')?.value).toBe('blossom');
  await page.goto('/teams');
  await page.reload();
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'blossom');
  await expect(page.locator('#theme-switcher')).toHaveValue('blossom');
  await expect(page.locator('body')).toHaveCSS('background-color', 'rgb(255, 246, 248)');
  for (const theme of ['fabulous', 'skyblue']) {
    await page.locator('#theme-switcher').selectOption(theme);
    await expect(page.locator('html')).toHaveAttribute('data-theme', theme);
    expect(await snapshot()).toEqual(previous[theme]);
  }
});

test('Blossom text and control pairing matrix meets AA contrast', async ({ page }) => {
  await selectBlossom(page);
  await addPaletteFixture(page);
  const fixture = page.locator('#blossom-fixture');
  // All text uses the stricter normal-text threshold, including large headings.
  const textPairs = ['h1', '.body-copy', 'small', 'a', '.card__header', 'h2', '.card__body',
    '.card__footer', 'code', 'pre', 'caption', 'th', 'td', '.form-label', '.form-help', '.form-error',
    '.form-input:not(:disabled)', '.form-textarea', '.form-select', '.btn:not(:disabled)'];
  for (const selector of textPairs) {
    for (const element of await fixture.locator(selector).all()) await assertContrast(element);
  }
  for (const selector of ['#palette-input', '.form-textarea']) {
    await assertContrast(fixture.locator(selector), 'color', 4.5, false, '::placeholder');
  }
  const boundaries = fixture.locator('.form-input:not(:disabled), .form-textarea, .form-select, .btn:not(:disabled)');
  for (const element of [...await boundaries.all(), page.locator('#theme-switcher')]) {
    const colors = await assertContrast(element, 'border-top-color', 3, true);
    expect(colors.borderWidth).toBeGreaterThan(0);
    if (!(await element.evaluate(node => node.matches('.btn--primary, .btn--danger, .btn--success')))) {
      await assertContrast(element, 'border-top-color', 3);
    }
  }
  await assertContrast(page.locator('#theme-switcher'));
  for (const selector of ['.body-copy a', '.card__body a', '.card__footer a', 'tbody tr:nth-child(2) a',
    '.nav--item:not(.is-active)', '.nav--item.is-active', '.btn--primary:not(:disabled)', '.btn--secondary', '.btn--danger', '.btn--success']) {
    const element = fixture.locator(selector);
    await element.hover();
    await element.evaluate(node => Promise.all(node.getAnimations().map(animation => animation.finished)));
    await assertContrast(element);
    if (selector.startsWith('.btn')) await assertContrast(element, 'border-top-color', 3, true);
    await page.mouse.down();
    await assertContrast(element);
    await page.mouse.up();
  }
  for (const row of await fixture.locator('tbody tr').all()) {
    await row.hover();
    await row.evaluate(node => Promise.all(node.getAnimations().map(animation => animation.finished)));
    await assertContrast(row.locator('td'));
    await assertContrast(row.locator('a'));
  }
});

test('Blossom keyboard focus is visible and disabled controls remain identifiable', async ({ page }, testInfo) => {
  await selectBlossom(page);
  await addPaletteFixture(page);
  for (const selector of ['#theme-switcher', '#blossom-fixture .body-copy a', '#blossom-fixture .nav--item.is-active',
    '#palette-input', '.is-invalid', '.form-textarea', '.form-select',
    '#blossom-fixture .btn--primary:not(:disabled)', '#blossom-fixture .btn--secondary']) {
    const element = page.locator(selector);
    await element.focus();
    await page.keyboard.press('Tab');
    await page.keyboard.press('Shift+Tab');
    await expect(element).toBeFocused();
    await element.evaluate(node => Promise.all(node.getAnimations().map(animation => animation.finished)));
    const input = await element.evaluate(node => node.matches('.form-input, .form-textarea, .form-select'));
    if (input) {
      await assertContrast(element, 'border-top-color', 3);
      const ring = await assertContrast(element, 'box-shadow', 3, true);
      expect(ring.shadow).toContain('0px 0px 0px 3px');
    } else {
      const outline = await assertContrast(element, 'outline-color', 3, true);
      expect(outline.outlineStyle).toBe('solid');
      expect(outline.outlineWidth).toBeGreaterThanOrEqual(2);
      expect(outline.outlineOffset).toBeGreaterThanOrEqual(2);
    }
  }
  await expect(page.locator('#blossom-fixture input:disabled')).toHaveCSS('opacity', '0.6');
  await expect(page.locator('#blossom-fixture button:disabled')).toHaveCSS('opacity', '0.5');
  await expect(page.locator('#blossom-fixture input:disabled')).toBeDisabled();
  await expect(page.locator('#blossom-fixture button:disabled')).toBeDisabled();
  await page.locator('#blossom-fixture').screenshot({ path: testInfo.outputPath('blossom-controls.png') });
});

for (const width of [1280, 390]) {
  test(`Blossom representative pages render at ${width}px`, async ({ page }, testInfo) => {
    await page.setViewportSize({ width, height: 900 });
    await selectBlossom(page);
    for (const path of ['/', '/teams', '/matches']) {
      const response = await page.goto(path);
      expect(response?.ok()).toBe(true);
      await expect(page.locator('html')).toHaveAttribute('data-theme', 'blossom');
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
      await assertContrast(page.locator('body'));
      for (const heading of await page.locator('h1, h2').all()) await assertContrast(heading);
      await page.screenshot({ path: testInfo.outputPath(`blossom-${path.replaceAll('/', '') || 'home'}-${width}.png`), fullPage: true });
    }
  });
}
