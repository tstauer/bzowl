// The corners go with the size of a thing (docs/design/daylight.md "Corners").
// Build the reference first, then:
//
//   docker compose exec -T playwright node --test design/_tools/test_corners.mjs

import { after, before, test } from 'node:test';
import assert from 'node:assert/strict';
import { chromium } from '@playwright/test';

const pages = new URL('../daylight/pages/', import.meta.url).href;
let browser;

before(async () => { browser = await chromium.launch(); });
after(() => browser.close());

const corners = {
    'team-edit': { '.choice-card': 12, '.preview': 12, '.preview__body': 10, 'main .btn': 12 },
    'match-create': { '.color-choice': 10 },
    'teams': { '.folder-tabs': 12, '.folder-tab': 8 },
    'team-new': { '.team-avatar': 10 },
    'match': { '.lineup': 12 },
    'message': { '.message__meta': 12 },
    'players-crowd': { '.player-chip': 12 },
    'team-member-removed': { '.alert': 12 },
    'matches': { '.pagination__link': 12 },
};

for (const [name, parts] of Object.entries(corners)) {
    test(`corners on ${name}`, async () => {
        const page = await browser.newPage();
        try {
            await page.goto(`${pages}${name}.html`);
            for (const [part, corner] of Object.entries(parts)) {
                const found = await page.locator(part).evaluateAll((all) => [...new Set(all.map((el) => parseFloat(getComputedStyle(el).borderTopLeftRadius)))]);
                assert.deepEqual(found, [corner], part);
            }
        } finally {
            await page.close();
        }
    });
}
