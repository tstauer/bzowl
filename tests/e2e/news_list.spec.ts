import { describePaginatedList } from './helpers/pagination';

// The news list shows one page at a time (10 entries in full, newest first)
// with a page navigation below the entries. The demo fixtures hold
// DemoDataStory::NEWS_COUNT random entries plus a few curated ones, so the
// list spans several pages.

describePaginatedList({
  name: 'news list',
  path: '/news',
  pagerLabel: 'News pages',
  perPage: 10,
  itemLinks: 'article.news-entry .news-entry__title a[href^="/news/"]',
});
