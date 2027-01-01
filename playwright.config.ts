import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
  testDir: './tests/e2e',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  workers: process.env.CI ? 1 : undefined,
  reporter: [['html', { open: 'never' }]],
  use: {
    baseURL: 'http://nginx',
    trace: 'on-first-retry',
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
    // Firefox lays out tables and container queries differently in places: the
    // match list showed a scrollbar and an overflowing rating cell only there.
    // The specs for the tables with fixed columns (match list, match page) and
    // for readability in every theme run in Firefox too, and the rating line,
    // whose size is chosen by container queries alone. So does the smallest
    // width every page must fit.
    {
      name: 'firefox',
      use: {
        ...devices['Desktop Firefox'],
        // Headless Firefox in the container finds no pointing device and reports
        // `(hover: none)`, so no hover style would apply. A desktop has a mouse:
        // fine pointer (2) plus hover (4).
        launchOptions: { firefoxUserPrefs: { 'ui.primaryPointerCapabilities': 6, 'ui.allPointerCapabilities': 6 } },
      },
      testMatch: ['page_title_said.spec.ts', 'match_list.spec.ts', 'match_show.spec.ts', 'theme_contrast.spec.ts', 'rating_line.spec.ts', 'table_wrapper.spec.ts', 'table_scroll_region.spec.ts', 'min_width.spec.ts', 'busy_button.spec.ts', 'lazy_parts.spec.ts', 'login_return.spec.ts', 'player_search.spec.ts', 'match_search.spec.ts', 'pagination.spec.ts', 'unread_count.spec.ts'],
    },
    // Safari does not make scroll boxes keyboard-focusable on its own (WebKit
    // bug 277290), which is why wide tables get a tab stop of their own; the
    // spec for it runs in WebKit too. So does sorting the team page's match
    // list and the player list: Safari does not focus a link on click, and it put in an earlier
    // list while the last one loaded, which the other browsers rarely do.
    // The busy button runs in all three: whether a pressed button keeps the
    // focus while Turbo briefly disables it differs between engines. So do
    // the parts that load after the page: Firefox and Safari reject a fetch
    // differently, and the button's name and the focus are each engine's own.
    // So does the way back after the login, which relies on the Referer header,
    // and the search, which puts the focus on the heading of its result.
    // The unread count must not flash in any of them: when a frame is painted
    // is each engine's own. Safari alone restores typed text on Back, which must
    // not get past the check for two admins editing one page. On the home page
    // it alone kept the fixed width of an old table, wider than the phone, and
    // in the match list it gave room to the columns that are not shown.
    {
      name: 'webkit',
      use: { ...devices['Desktop Safari'] },
      testMatch: ['page_title_said.spec.ts', 'table_scroll_region.spec.ts', 'team_sort.spec.ts', 'player_sort.spec.ts', 'busy_button.spec.ts', 'lazy_parts.spec.ts', 'login_return.spec.ts', 'player_search.spec.ts', 'match_search.spec.ts', 'pagination.spec.ts', 'unread_count.spec.ts', 'static_page_edit.spec.ts', 'home.spec.ts', 'match_list.spec.ts'],
    },
  ],
});
