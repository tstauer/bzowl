#!/usr/bin/env python3
"""Checks pages of the Daylight reference that were taken over from a
proposal, so a later change cannot quietly undo them.

Usage:  python3 design/_tools/test_pages.py
The checks build the reference first.
"""

from __future__ import annotations

import re
import sys
import unittest
from html.parser import HTMLParser
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))

import build  # noqa: E402

PAGES_DIR = build.ROOT / 'daylight' / 'pages'


class Node:
    def __init__(self, tag: str, attrs: dict, parent: Node | None):
        self.tag, self.attrs, self.parent = tag, attrs, parent
        self.children: list = []

    @property
    def classes(self) -> list[str]:
        return (self.attrs.get('class') or '').split()

    def text(self) -> str:
        return ' '.join(''.join(c if isinstance(c, str) else c.text() for c in self.children).split())

    def label(self) -> str:
        """The text without a button's busy word, which waits hidden beside it."""
        return ' '.join(''.join(c if isinstance(c, str) else '' if 'btn__busy' in c.classes else c.label()
                                for c in self.children).split())

    def find_all(self, tag: str | None = None, cls: str | None = None) -> list[Node]:
        found = []
        for c in self.children:
            if isinstance(c, Node):
                if (tag is None or c.tag == tag) and (cls is None or cls in c.classes):
                    found.append(c)
                found.extend(c.find_all(tag, cls))
        return found

    def find(self, tag: str | None = None, cls: str | None = None) -> Node | None:
        hits = self.find_all(tag, cls)
        return hits[0] if hits else None


class TreeBuilder(HTMLParser):
    VOID = {'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'}

    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.root = Node('#document', {}, None)
        self.current = self.root

    def handle_starttag(self, tag, attrs):
        node = Node(tag, dict(attrs), self.current)
        self.current.children.append(node)
        if tag not in self.VOID:
            self.current = node

    def handle_startendtag(self, tag, attrs):
        self.current.children.append(Node(tag, dict(attrs), self.current))

    def handle_endtag(self, tag):
        node = self.current
        while node is not self.root and node.tag != tag:
            node = node.parent
        if node is not self.root:
            self.current = node.parent

    def handle_data(self, data):
        self.current.children.append(data)


def links(node: Node) -> list[tuple[str, str]]:
    """Text and target of every link in a node, in order."""
    return [(a.text(), a.attrs.get('href')) for a in node.find_all('a')]


def load(name: str) -> Node:
    parser = TreeBuilder()
    parser.feed((PAGES_DIR / f'{name}.html').read_text())
    return parser.root


def setUpModule():
    build.build('daylight')


class TeamRosterTest(unittest.TestCase):
    """The roster on the team page, taken over from daylight-data-2
    (2026-10-25): seen by the member "player"."""

    def rows(self) -> dict[str, Node]:
        table = load('team').find('table', 'roster')
        return {r.attrs['data-player']: r for r in table.find('tbody').find_all('tr')}

    def test_roster_lists_the_eight_members_captain_first(self):
        self.assertEqual(list(self.rows()), ['candido.herzog', 'vhackett', 'player', 'tankgirl',
                                             'Saxifrage', 'mo.otto', 'Quillon', 'ripcord'])

    def test_only_the_captain_carries_the_captain_tag(self):
        tagged = [n for n, r in self.rows().items() if r.find(cls='tag--captain')]
        self.assertEqual(tagged, ['candido.herzog'])

    def test_only_the_viewers_own_row_says_you(self):
        marked = [n for n, r in self.rows().items() if r.find(cls='you-tag')]
        self.assertEqual(marked, ['player'])
        self.assertIn('is-you', self.rows()['player'].classes)

    def test_a_row_shows_country_rating_and_last_seen(self):
        # Last seen, the player list's value, not the last sign-in (the user, 2026-10-29).
        cells = [c.text() for c in self.rows()['vhackett'].find_all('td')]
        self.assertEqual(cells, ['United States', '1209', '5 min ago'])

    def test_the_column_says_last_seen(self):
        head = [h.text() for h in load('team').find('table', 'roster').find('thead').find_all('th')]
        self.assertEqual(head, ['Callsign', 'Country', 'Rating', 'Last seen'])

    def test_last_seen_is_the_player_lists(self):
        for name, row in self.rows().items():
            if name in build.d.PLAYER_SEEN:
                with self.subTest(name=name):
                    self.assertEqual(row.find_all('td')[-1].text(), parse(build.ago(build.d.PLAYER_SEEN[name])).text())

    def test_a_member_never_seen_says_never(self):
        self.assertEqual(self.rows()['Quillon'].find_all('td')[-1].text(), 'never')

    def test_phones_get_country_and_last_seen_under_the_name(self):
        meta = self.rows()['vhackett'].find(cls='row-meta')
        self.assertEqual(meta.text(), 'United States · 5 min ago')

    def test_heading_counts_the_members(self):
        titles = [h.text() for h in load('team').find('main').find_all('h2')]
        self.assertIn('Roster (8)', titles)

    def test_team_head_counts_the_same_members(self):
        self.assertIn('8 members', load('team').find(cls='team-head__meta').text())


class RelativeTimeTest(unittest.TestCase):
    """Relative times as the proposal writes them (js/live.js relative()),
    counted from the reference time Sun 27 Sep 2026, 22:00 UTC+2."""

    def text(self, iso: str) -> str:
        return build.ago(iso).split('>', 1)[1].removesuffix('</time>')

    def test_minutes_and_hours_round_to_the_nearest(self):
        self.assertEqual(self.text('2026-09-27T19:12Z'), '48 min ago')
        self.assertEqual(self.text('2026-09-27T17:20Z'), '3 h ago')

    def test_days_round_to_the_nearest(self):
        self.assertEqual(self.text('2026-09-25T21:10Z'), '2 days ago')

    def test_one_day_back_is_yesterday(self):
        self.assertEqual(self.text('2026-09-26T19:00Z'), 'yesterday')

    def test_a_time_ahead_says_in(self):
        self.assertEqual(self.text('2026-10-02T21:10Z'), 'in 5 days')


class TeamInvitationsTest(unittest.TestCase):
    """The pending invitations on the team page, taken over from
    daylight-data-2 (2026-10-25): seen by the member "player"."""

    def box(self) -> Node:
        return load('team').find('ul', 'invitations')

    def test_invitations_come_after_statistics_and_before_the_roster(self):
        titles = [h.text() for h in load('team').find('main').find_all('h2')]
        i = titles.index('Pending invitations')
        self.assertEqual(titles[i - 1:i + 2], ['Statistics', 'Pending invitations', 'Roster (8)'])

    def test_invitations_share_the_column_with_statistics(self):
        side = load('team').find(cls='team-side')
        self.assertEqual([h.text() for h in side.find_all('h2')], ['Statistics', 'Pending invitations'])

    def test_an_invitation_names_the_player(self):
        self.assertEqual([n.text() for n in self.box().find_all(cls='person__name')], ['blinkfast', 'Løkke'])

    def test_an_invitation_says_who_invited_and_when_it_expires(self):
        self.assertEqual(self.box().find(cls='person__also').text(), 'invited by candido.herzog 2 days ago; expires in 12 days')

    def test_an_invited_player_on_another_team_shows_that_team_on_its_own_line(self):
        # Anyone may be invited; the team sees why the answer may take a while (the user, 2026-10-31),
        # on a line of its own, as in the sent table (the user, 2026-11-05).
        # Løkke, not a roster member: team-roster-17 lists Mirabelle on Treutel-Olson.
        invited = self.box().find_all('li')[1]
        lines = [n.text() for n in invited.find_all(cls='person__also')]
        self.assertEqual(lines, ['on Leffler-Stark', 'invited by candido.herzog 3 days ago; expires in 11 days'])

    def test_a_callsign_never_breaks_in_the_line(self):
        self.assertEqual(self.box().find(cls='person__also').find('span', 'nobr').text(), 'candido.herzog')

    def test_the_list_is_named_for_screen_readers(self):
        self.assertEqual(self.box().attrs.get('aria-label'), 'Pending invitations to Treutel-Olson')

    def test_a_member_sees_no_revoke(self):
        self.assertEqual(self.box().find_all(cls='btn'), [])


class TeamAboutTest(unittest.TestCase):
    """"About the team" on the team page, taken over from daylight-data-2
    (2026-10-25), with this mockup's founding date and activity."""

    def facts(self) -> dict[str, Node]:
        dl = load('team').find('dl', 'datalist')
        return {i.find('dt').text(): i.find('dd') for i in dl.find_all(cls='datalist__item')}

    def test_heading_says_about_the_team(self):
        self.assertEqual(load('team').find('main').find('h2').text(), 'About the team')

    def test_facts_follow_the_proposals_order(self):
        self.assertEqual(list(self.facts()), ['Captain', 'Founded', 'Members', 'Joining', 'Rating', 'Activity', 'Last match'])

    def test_captain_shows_the_uploaded_picture(self):
        captain = self.facts()['Captain']
        self.assertEqual(captain.find('a').text(), 'candido.herzog')
        self.assertEqual(captain.find('img').attrs['src'], '../img/demo/candido-herzog.png')

    def test_founded_keeps_this_mockups_date(self):
        self.assertEqual(self.facts()['Founded'].text(), '12 Mar 2019')

    def test_members_counts_the_roster(self):
        self.assertEqual(self.facts()['Members'].text(), '8')

    def test_joining_says_how_players_join(self):
        self.assertEqual(self.facts()['Joining'].text(), 'Invite only: players join when the captain invites them')

    def test_rating_shows_the_rank_image_and_the_place(self):
        rating = self.facts()['Rating']
        self.assertEqual(rating.text(), '1260 rank 1 of 16')
        self.assertIsNotNone(rating.find(cls='rank'))

    def test_activity_explains_how_it_is_counted(self):
        self.assertEqual(self.facts()['Activity'].text(), '4.20 match minutes in the last 45 days, divided by 15')

    def test_last_match_adds_its_age(self):
        self.assertEqual(self.facts()['Last match'].text(), '27 Sep 2 h ago')

    def test_description_shows_the_teams_formatted_text(self):
        text = load('team').find(cls='description')
        self.assertEqual([h.text() for h in text.find_all('h3')], ['Practice', 'Joining'])
        self.assertEqual([li.text() for li in text.find_all('li')], ['your time zone', 'the evenings you can play'])
        self.assertEqual(text.find('strong').text(), 'Summer cup winners 2026.')


def played_day(iso: str) -> str:
    """'2026-08-02T19:00Z' → '2 Aug 2026', the rating line's date style."""
    return build.parse_iso(iso).strftime('%-d %b %Y').lstrip('0')


class TeamMatchDataTest(unittest.TestCase):
    """Treutel-Olson's matches tell the same story as Statistics and the
    rating line on the home page (the app builds all three from one history)."""

    def history(self) -> list[dict]:
        return build.d.TEAM_HISTORY

    def rated_two_team(self) -> list[dict]:
        return [m for m in self.history() if len(m['sides']) == 2 and m['change'] is not None]

    def test_record_counts_rated_two_team_matches(self):
        outcomes = [build.team_outcome(m) for m in self.rated_two_team()]
        y = build.d.YOUR_TEAM
        self.assertEqual((outcomes.count('won'), outcomes.count('drawn'), outcomes.count('lost')), (y['won'], y['drawn'], y['lost']))

    def test_each_rated_match_adds_its_change_to_the_rating_before(self):
        rating = build.d.YOUR_TEAM['start']
        for m in self.rated_two_team():
            rating += m['change']
            self.assertEqual(m['after'], rating, f'#{m["id"]}')

    def test_ratings_after_each_match_are_the_home_rating_line(self):
        self.assertEqual([(played_day(m['played']), m['after']) for m in self.rated_two_team()], build.d.YOUR_TEAM['history'])

    def test_numbers_follow_the_entry_order(self):
        by_entry = sorted(self.history(), key=lambda m: m['entered'])
        self.assertEqual([m['id'] for m in by_entry], sorted(m['id'] for m in self.history()))

    def test_only_match_6_is_entered_more_than_a_week_late(self):
        self.assertEqual({m['id']: build.late_days(m) for m in self.history() if build.late_days(m)}, {6: 12})

    def test_matches_in_the_league_list_have_the_same_scores(self):
        listed = {m[0]: m for m in build.d.MATCH_LIST}
        for m in (m for m in self.history() if m['id'] in listed):
            self.assertEqual(dict(m['sides']), {x[0]: x[1] for x in listed[m['id']][3]}, f'#{m["id"]}')


class TeamMatchListTest(unittest.TestCase):
    """The match list on the team page, taken over from daylight-data-2
    (2026-10-25), with matches that fit this mockup's numbers."""

    def table(self) -> Node:
        return load('team').find('table', 'matches-table')

    def rows(self) -> dict[int, Node]:
        return {int(r.attrs['data-match']): r for r in self.table().find('tbody').find_all('tr')}

    def test_heading_counts_every_match(self):
        self.assertIn('Recent matches (15)', [h.text() for h in load('team').find('main').find_all('h2')])

    def test_caption_explains_the_order(self):
        self.assertTrue(self.table().find('caption').text().startswith('Newest entry first. Numbers count up as matches are entered'))

    def test_first_page_shows_the_ten_newest_entries(self):
        self.assertEqual(list(self.rows()), [21, 20, 15, 12, 11, 10, 9, 8, 7, 6])

    def test_a_late_entry_is_tinted_and_says_how_late(self):
        late = [n for n, r in self.rows().items() if 'is-late' in r.classes]
        self.assertEqual(late, [6])
        self.assertEqual(self.rows()[6].find(cls='late-tag').text(), 'Entered 12 days after the match')

    def test_a_row_shows_number_played_result_change_and_entry(self):
        row = self.rows()[20]
        self.assertEqual(row.find('td', 'col-no').text(), '#20')
        self.assertEqual(row.find('td', 'col-played').text(), 'Sat 26 Sep, 21:30 UTC+2')
        self.assertTrue(row.find('th').text().startswith('Won 5:3 against Leffler-Stark'))
        self.assertTrue(row.find('td', 'col-change').text().endswith('+14'))
        self.assertEqual(row.find('td', 'col-entered').text(), 'Sat 26 Sep, 22:12 UTC+2 by referee')

    def test_a_match_of_three_teams_is_not_rated(self):
        row = self.rows()[21]
        self.assertTrue(row.find('th').text().startswith('1st of 3 with Corwin Ltd and Leffler-Stark'))
        self.assertEqual(row.find('td', 'col-change').text(), 'not rated')

    def test_phones_get_date_change_and_entry_under_the_result(self):
        for name in ('team', 'player'):
            rows = load(name).find('table', 'matches-table').find('tbody').find_all('tr')
            self.assertTrue(rows, name)
            for row in rows:
                self.assertEqual(row.find('th').find(cls='mt__when').text(), row.find('td', 'col-played').text())
        meta = self.rows()[20].find(cls='mt__meta').text()
        self.assertTrue(meta.endswith('+14 · entered 26 Sep by referee'), meta)

    def test_number_is_the_active_sort_and_played_a_sort_link(self):
        heads = {th.attrs.get('class'): th for th in self.table().find('thead').find_all('th')}
        self.assertEqual(heads['col-no'].attrs.get('aria-sort'), 'descending')
        self.assertEqual(heads['col-played'].find('a').attrs.get('href'), '?sort=played-desc')

    def test_pagination_says_ten_of_fifteen(self):
        self.assertEqual(load('team').find(cls='pagination__status').text(), 'Matches 1 to 10 of 15')


class TeamRatingTest(unittest.TestCase):
    """The Rating section on the team page as the website shows it
    (templates/pages/team/show.html.twig): the rating line of the home page,
    then every match folded under it (components/team_ledger.html.twig)."""

    def section(self) -> Node:
        return next(s for s in load('team').find('main').find_all('section')
                    if s.find('h2') is not None and s.find('h2').text() == 'Rating')

    def ledger_rows(self) -> list[Node]:
        return self.section().find('table', 'ledger').find('tbody').find_all('tr')

    def test_rating_follows_recent_matches(self):
        titles = [h.text() for h in load('team').find('main').find_all('h2')]
        self.assertEqual(titles[titles.index('Recent matches (15)') + 1], 'Rating')

    def test_line_says_the_same_as_on_the_home_page(self):
        home = load('home').find(cls='rline__summary').text()
        self.assertEqual(self.section().find(cls='rline__summary').text(), home)

    def test_line_comes_in_the_four_sizes(self):
        self.assertEqual(len(self.section().find_all(cls='rline__plot')), 4)

    def test_every_match_folds_out_under_the_line(self):
        summary = self.section().find('details', 'team-rating__details').find('summary')
        self.assertEqual(summary.text(), 'Every match with its rating change (15)')

    def test_ledger_lists_every_match_most_recently_played_first(self):
        rows = self.ledger_rows()
        self.assertEqual(len(rows), 15)
        self.assertTrue(rows[0].find('th').text().startswith('1st of 3 with Corwin Ltd and Leffler-Stark'))
        self.assertTrue(rows[-1].find('th').text().startswith('Lost 2:4 against Halvorson-Gulgowski'))

    def test_ledger_caption_names_the_team(self):
        caption = self.section().find('table', 'ledger').find('caption').text()
        self.assertEqual(caption, 'Every match of Treutel-Olson, most recently played first')

    def test_ledger_shows_the_change_and_the_rating_after(self):
        row = next(r for r in self.ledger_rows() if r.find('th').text().startswith('Won 5:3 against Leffler-Stark'))
        self.assertTrue(row.find('td', 'ledger__change').text().endswith('+14'))
        self.assertEqual(row.find('td', 'ledger__after').text(), '1260')

    def test_ledger_says_not_rated_without_a_rating(self):
        first = self.ledger_rows()[0]
        self.assertEqual((first.find('td', 'ledger__change').text(), first.find('td', 'ledger__after').text()), ('Not rated', ''))

    def test_ledger_marks_the_late_entry(self):
        late = [r.find('th').text() for r in self.ledger_rows() if r.find(cls='ledger__late')]
        self.assertEqual(len(late), 1)
        self.assertTrue(late[0].startswith('Won 5:2 against Kub-Rempel'))
        self.assertTrue(late[0].endswith('Entered 12 days after the match'))


class TeamOpponentsTest(unittest.TestCase):
    """The record against each opponent as the website shows it
    (templates/pages/team/show.html.twig, TeamFormService::opponents()),
    over the official two-team matches of TEAM_HISTORY."""

    def section(self) -> Node:
        return next(s for s in load('team').find('main').find_all('section')
                    if s.find('h2') is not None and s.find('h2').text() == 'Record against each opponent')

    def table(self) -> Node:
        return self.section().find('table', 'team-opponents')

    def rows(self) -> dict[str, list[str]]:
        return {r.find('th').text(): [c.text() for c in r.find_all('td')] for r in self.table().find('tbody').find_all('tr')}

    def test_section_follows_rating(self):
        titles = [h.text() for h in load('team').find('main').find_all('h2')]
        self.assertEqual(titles[titles.index('Rating') + 1], 'Record against each opponent')

    def test_lede_says_which_matches_count(self):
        self.assertEqual(self.section().find('p', 'team-opponents__lede').text(), 'Official two-team matches, the same as in the statistics.')

    def test_caption_names_the_table(self):
        self.assertEqual(self.table().find('caption').text(), 'Record of Treutel-Olson against each opponent, official two-team matches')

    def test_columns_are_the_websites(self):
        self.assertEqual([th.text() for th in self.table().find('thead').find_all('th')], ['Opponent', 'W', 'D', 'L', 'Matches', 'Change', 'Last'])

    def test_short_headings_spell_themselves_out(self):
        abbrs = [a.attrs.get('title') for a in self.table().find('thead').find_all('abbr')]
        self.assertEqual(abbrs, ['Won', 'Drawn', 'Lost'])

    def test_opponents_with_most_matches_come_first_then_by_name(self):
        self.assertEqual(list(self.rows()), ['Abbott, Dach and Marquardt', 'Johnston-Hand', 'Koelpin-Batz', 'Kub-Rempel',
                                             'Leffler-Stark', 'Runte-Fadel', 'Corwin Ltd', 'Halvorson-Gulgowski'])

    def test_a_row_counts_the_record_change_and_last_meeting(self):
        row = self.rows()['Kub-Rempel']
        self.assertEqual(row[:4], ['2', '0', '0', '2'])
        self.assertTrue(row[4].endswith('+28'), row[4])
        self.assertEqual(row[5], '19 Sep won 4:2')

    def test_a_draw_reads_drawn(self):
        self.assertEqual(self.rows()['Runte-Fadel'][5], '6 Sep drawn 2:2')

    def test_totals_are_the_record_and_the_rating_gain(self):
        foot = self.table().find('tfoot').find('tr')
        self.assertEqual(foot.find('th').text(), '8 opponents')
        cells = [c.text() for c in foot.find_all('td')]
        self.assertEqual(cells[:4], ['9', '2', '3', '14'])
        self.assertTrue(cells[4].endswith('+60'), cells[4])

    def test_phones_drop_matches_and_last(self):
        wide = [th.text() for th in self.table().find('thead').find_all('th') if 'team-opponents__wide' in th.classes]
        self.assertEqual(wide, ['Matches', 'Last'])


class TeamHeadTest(unittest.TestCase):
    """The head of the team page as the website shows it to a member
    (show.html.twig team-head, _actions.html.twig)."""

    def head(self) -> Node:
        return load('team').find('header', 'team-head')

    def test_head_shows_the_teams_picture_beside_the_name(self):
        picture = self.head().find('img', 'team-head__avatar')
        self.assertEqual((picture.attrs['src'], picture.attrs['alt']), ('../img/demo/treutel-olson.png', ''))
        self.assertEqual(self.head().find('h1').text(), 'Treutel-Olson')

    def test_a_member_may_leave_or_message_the_team(self):
        actions = self.head().find(cls='page-head__actions')
        kinds = [(next(c for c in b.classes if c.startswith('btn--')), b.text()) for b in actions.find_all(cls='btn')]
        self.assertEqual(kinds, [('btn--secondary', 'Leave team'), ('btn--primary', 'Message the team')])

    def test_head_has_no_kicker_and_no_your_team_tag(self):
        self.assertIsNone(self.head().find(cls='page-head__kicker'))
        self.assertIsNone(self.head().find(cls='your-team-label'))


class TeamHeadMetaTest(unittest.TestCase):
    """The line under the team's name takes the proposal's sizes (the user,
    2026-10-25): a large rating, then rank and members."""

    def test_line_reads_rating_rank_and_members(self):
        for name in ('team', 'team-visitor', 'team-captain', 'team-admin'):
            with self.subTest(page=name):
                self.assertEqual(load(name).find(cls='team-head__meta').text(), '1260 · rank 1 of 16 · 8 members')

    def test_rating_is_the_large_one(self):
        for name in ('team', 'team-visitor', 'team-captain', 'team-admin'):
            with self.subTest(page=name):
                rating = load(name).find(cls='team-head__meta').find(cls='rating')
                self.assertIn('rating--large', rating.classes)
                self.assertIn('rank--l', rating.find(cls='rank').classes)


class TeamVisitorTest(unittest.TestCase):
    """The team page for a visitor who is not logged in, as the website
    and the proposal show it (team-visitor)."""

    def page(self) -> Node:
        return load('team-visitor')

    def test_header_offers_log_in(self):
        self.assertIsNotNone(self.page().find(cls='account__login'))
        self.assertIsNone(self.page().find(cls='account__user'))

    def test_head_has_no_actions(self):
        self.assertIsNone(self.page().find('header', 'team-head').find(cls='page-head__actions'))

    def test_sections_are_the_members_without_invitations(self):
        member = [h.text() for h in load('team').find('main').find_all('h2')]
        visitor = [h.text() for h in self.page().find('main').find_all('h2')]
        self.assertEqual(visitor, [t for t in member if t != 'Pending invitations'])

    def test_roster_marks_nobody_as_you(self):
        self.assertEqual(self.page().find('table', 'roster').find_all(cls='you-tag'), [])


class HeaderTest(unittest.TestCase):
    """The page header as the website shows it (templates/base.html.twig,
    themes/_daylight.scss): the app's owl and BZOWL, the main entries, a
    tab bar with "Menu" on phones, and "Login"."""

    PAGES = ['home', 'teams', 'team', 'team-visitor', 'matches']

    def header(self, name: str) -> Node:
        return load(name).find('header', 'site-header')

    def entries(self, name: str) -> list[Node]:
        return self.header(name).find('ul', 'site-nav__list').find_all('li')

    def test_brand_is_the_apps_owl_and_bzowl(self):
        for name in self.PAGES:
            with self.subTest(page=name):
                brand = self.header(name).find('a', 'brand')
                self.assertEqual(brand.find('img').attrs['src'], '../img/owl-favicon.svg')
                self.assertEqual(brand.text(), 'BZOWL')

    def test_main_entries_are_the_websites(self):
        # Signed in, the Server Tracker too: without a server on it, nothing
        # else leads there, and admins add the first one on it (the user, 2026-12-15).
        for name in self.PAGES:
            with self.subTest(page=name):
                signed_in = self.header(name).find(cls='account__login') is None
                expected = ['News', 'Teams', 'Matches', 'Seasons', 'Players'] + (['Server Tracker'] if signed_in else [])
                self.assertEqual([li.text() for li in self.entries(name)], expected)

    def test_both_kinds_of_header_are_checked(self):
        logins = [self.header(name).find(cls='account__login') is None for name in self.PAGES]
        self.assertIn(True, logins)
        self.assertIn(False, logins)

    def test_the_tab_bar_keeps_four_entries(self):
        primary = [li.text() for li in self.entries('team') if 'site-nav__item--primary' in li.classes]
        self.assertEqual(primary, ['News', 'Teams', 'Matches', 'Players'])

    def test_menu_opens_every_entry(self):
        toggle = self.header('team').find('button', 'site-nav__toggle')
        self.assertEqual(toggle.text(), 'Menu')
        self.assertEqual((toggle.attrs['aria-controls'], toggle.attrs['aria-expanded']), ('site-nav-list', 'false'))

    def test_a_visitor_gets_login(self):
        self.assertEqual(self.header('team-visitor').find(cls='account__login').text(), 'Login')

    def test_the_current_section_is_marked(self):
        current = [li.text() for li in self.entries('team') if li.find('a').attrs.get('aria-current') == 'page']
        self.assertEqual(current, ['Teams'])


class TeamCaptainTest(unittest.TestCase):
    """The team page as the website shows it to its captain (team-captain):
    _actions.html.twig and _invitations.html.twig. Members are removed under
    Edit only, so nobody is removed by a stray tap (the user, 2026-10-28)."""

    def page(self) -> Node:
        return load('team-captain')

    def rows(self) -> dict[str, Node]:
        table = self.page().find('table', 'roster')
        return {r.attrs['data-player']: r for r in table.find('tbody').find_all('tr')}

    def test_header_shows_the_captain(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'candido.herzog')

    def test_captain_may_edit_message_and_deactivate(self):
        actions = self.page().find('header', 'team-head').find(cls='page-head__actions')
        kinds = [(next(c for c in b.classes if c.startswith('btn--')), b.text()) for b in actions.find_all(cls='btn')]
        self.assertEqual(kinds, [('btn--primary', 'Edit'), ('btn--secondary', 'Message the team'), ('btn--danger', 'Deactivate')])

    def test_the_captains_own_row_says_you(self):
        self.assertEqual([n for n, r in self.rows().items() if r.find(cls='you-tag')], ['candido.herzog'])

    def test_the_roster_removes_nobody(self):
        self.assertEqual([n for n, r in self.rows().items() if r.find(cls='btn') is not None], [])
        self.assertIsNone(self.page().find('table', 'roster').find('th', 'col-action'))
        self.assertNotIn('Remove from team', self.page().find('main').text())

    def test_invitations_can_be_revoked(self):
        button = self.page().find('ul', 'invitations').find(cls='btn')
        self.assertEqual((button.label(), button.attrs.get('aria-label')), ('Revoke', 'Revoke the invitation to blinkfast'))

    def test_sections_are_the_members(self):
        member = [h.text() for h in load('team').find('main').find_all('h2')]
        self.assertEqual([h.text() for h in self.page().find('main').find_all('h2')], member)


class TeamAdminTest(unittest.TestCase):
    """The team page as the website shows it to an admin who is not in the
    team (team-admin): the captain's actions, nobody marked "You"."""

    def page(self) -> Node:
        return load('team-admin')

    def rows(self) -> dict[str, Node]:
        table = self.page().find('table', 'roster')
        return {r.attrs['data-player']: r for r in table.find('tbody').find_all('tr')}

    def test_header_shows_the_admin(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'admin')

    def test_admin_may_edit_message_and_deactivate(self):
        actions = self.page().find('header', 'team-head').find(cls='page-head__actions')
        kinds = [(next(c for c in b.classes if c.startswith('btn--')), b.text()) for b in actions.find_all(cls='btn')]
        self.assertEqual(kinds, [('btn--primary', 'Edit'), ('btn--secondary', 'Message the team'), ('btn--danger', 'Deactivate')])

    def test_nobody_is_marked_you(self):
        self.assertEqual([n for n, r in self.rows().items() if r.find(cls='you-tag')], [])

    def test_the_roster_removes_nobody(self):
        """Admins remove members under Edit too (the user, 2026-10-28)."""
        self.assertEqual([n for n, r in self.rows().items() if r.find(cls='btn') is not None], [])

    def test_invitations_can_be_revoked(self):
        self.assertEqual(self.page().find('ul', 'invitations').find(cls='btn').label(), 'Revoke')

    def test_sections_are_the_members(self):
        member = [h.text() for h in load('team').find('main').find_all('h2')]
        self.assertEqual([h.text() for h in self.page().find('main').find_all('h2')], member)


class TeamSortedTest(unittest.TestCase):
    """The member's team page after a click on "Played" (team-sorted), with
    the proposal's line above the list (the user, 2026-10-25)."""

    def table(self) -> Node:
        return load('team-sorted').find('table', 'matches-table')

    def heads(self) -> dict[str, Node]:
        return {th.attrs.get('class'): th for th in self.table().find('thead').find_all('th')}

    def test_most_recently_played_comes_first(self):
        rows = self.table().find('tbody').find_all('tr')
        self.assertEqual([int(r.attrs['data-match']) for r in rows], [21, 20, 15, 12, 11, 10, 9, 8, 7, 5])

    def test_the_line_says_the_order_it_shows(self):
        self.assertEqual(self.table().find('caption').text(),
                         'Most recently played first. Numbers count up as matches are entered; sort by number to see what was entered last.')

    def test_played_is_the_active_sort(self):
        played = self.heads()['col-played']
        self.assertEqual(played.attrs.get('aria-sort'), 'descending')
        self.assertEqual(played.find('a').attrs.get('href'), '?sort=played-asc')

    def test_number_sorts_by_entry_again(self):
        number = self.heads()['col-no']
        self.assertIsNone(number.attrs.get('aria-sort'))
        self.assertEqual(number.find('a').attrs.get('href'), '?sort=no-desc')

    def test_paging_keeps_the_order(self):
        links = [a.attrs.get('href') for a in load('team-sorted').find(cls='pagination').find_all('a')]
        self.assertTrue(all('sort=played-desc' in h for h in links), links)

    def test_the_rest_is_the_members_page(self):
        member = [h.text() for h in load('team').find('main').find_all('h2')]
        self.assertEqual([h.text() for h in load('team-sorted').find('main').find_all('h2')], member)


class SortLineTest(unittest.TestCase):
    """The line above a match list is right in every order, on team and
    player pages, as in the app's translations ("at the end": the user,
    2026-10-31 and 2026-11-07)."""

    LINES = {
        'no-desc': 'Newest entry first. Numbers count up as matches are entered, so a match entered late shows up on top, with the date it was played.',
        'no-asc': 'Oldest entry first. Numbers count up as matches are entered, so a match entered late shows up at the end, with the date it was played.',
        'played-desc': 'Most recently played first. Numbers count up as matches are entered; sort by number to see what was entered last.',
        'played-asc': 'Earliest played first. Numbers count up as matches are entered; sort by number to see what was entered last.',
    }

    def test_each_order_has_its_line(self):
        for sort, line in self.LINES.items():
            for block in (build.team_matches_block, build.player_matches_block):
                with self.subTest(sort=sort, block=block.__name__):
                    self.assertEqual(parse(block(sort)).find('caption').text(), line)


class TeamSortingTest(unittest.TestCase):
    """Right after a tap on "Played", before the sorted list arrives
    (team-sorting): the heading and the line above the table change at once,
    a small spinner beside the arrow, the rows stay (the user, 2026-10-29)."""

    def table(self, name: str = 'team-sorting') -> Node:
        return load(name).find('table', 'matches-table')

    def played(self) -> Node:
        return self.table().find('thead').find('th', 'col-played')

    def test_the_rows_stay_in_entry_order(self):
        def ids(name):
            return [r.attrs['data-match'] for r in self.table(name).find('tbody').find_all('tr')]
        self.assertEqual(ids('team-sorting'), ids('team'))

    def test_the_line_already_says_the_new_order(self):
        self.assertEqual(self.table().find('caption').text(), self.table('team-sorted').find('caption').text())

    def test_played_already_has_the_arrow_and_aria_sort(self):
        self.assertEqual(self.played().attrs.get('aria-sort'), 'descending')
        self.assertIsNotNone(self.played().find('svg', 'sort__icon'))
        self.assertIsNone(self.table().find('thead').find('th', 'col-no').attrs.get('aria-sort'))

    def test_a_slower_second_tap_turns_the_order_round(self):
        self.assertEqual(self.played().find('a').attrs.get('href'), '?sort=played-asc')

    def test_the_spinner_sits_beside_the_arrow_hidden_from_screen_readers(self):
        link = [c for c in self.played().find('a').children if isinstance(c, Node)]
        self.assertEqual([c.tag for c in link], ['svg', 'span'])
        self.assertIn('spinner', link[1].classes)
        self.assertEqual(link[1].attrs.get('aria-hidden'), 'true')

    def test_it_is_the_only_spinner(self):
        self.assertEqual(len(load('team-sorting').find_all(cls='spinner')), 1)

    def test_the_rest_is_the_members_page(self):
        member = [h.text() for h in load('team').find('main').find_all('h2')]
        self.assertEqual([h.text() for h in load('team-sorting').find('main').find_all('h2')], member)


class SortStatusTest(unittest.TestCase):
    """Every list with sort headings has an empty polite status line; after
    sorting the script writes the order into it ("Sorted: most recently
    played first."), so it is said once (the screen reader user, 2026-10-29)."""

    @staticmethod
    def section(node: Node) -> Node:
        while node.tag != 'section':
            node = node.parent
        return node

    def test_every_sortable_list_has_one_empty_status_line(self):
        pages = sorted(p.stem for p in PAGES_DIR.glob('*.html') if 'class="sort"' in p.read_text())
        self.assertIn('team-sorting', pages)
        for name in pages:
            for table in load(name).find_all('table'):
                if not table.find('a', 'sort'):
                    continue
                status = [n for n in self.section(table).find_all() if n.attrs.get('role') == 'status']
                self.assertEqual(len(status), 1, name)
                self.assertEqual(status[0].text(), '', name)
                self.assertIn('visually-hidden', status[0].classes, name)


def by_id(root: Node, value: str) -> Node | None:
    return next((n for n in root.find_all() if n.attrs.get('id') == value), None)


class TeamEditTest(unittest.TestCase):
    """Editing the team as its captain, as the daylight-data-2 proposal draws
    it (the user, 2026-10-25): sections, the joining choice, the picture kept
    on this site, no logo link, and the description with its preview."""

    def page(self) -> Node:
        return load('team-edit')

    def form(self) -> Node:
        return self.page().find('form', 'team-form')

    def hint(self, control: Node) -> str:
        return by_id(self.page(), control.attrs['aria-describedby']).text()

    def test_breadcrumb_leads_back_through_the_team(self):
        crumbs = self.page().find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Teams', 'Treutel-Olson', 'Edit'])
        self.assertEqual([a.attrs['href'] for a in crumbs.find_all('a')], ['teams.html', 'team-captain.html'])

    def test_title_names_the_team(self):
        self.assertEqual(self.page().find('h1').text(), 'Edit Treutel-Olson')

    def test_header_shows_the_captain(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'candido.herzog')

    def test_the_form_has_four_sections(self):
        self.assertEqual([l.text() for l in self.form().find_all('legend')], ['Team', 'Joining', 'Picture', 'Description'])

    def test_name_is_required_and_says_its_limit(self):
        name = by_id(self.page(), 'name')
        # 50, after five players found 100 too long (the user, 2026-10-26).
        self.assertEqual((name.attrs.get('maxlength'), 'required' in name.attrs), ('50', True))
        self.assertEqual(self.hint(name), 'Up to 50 characters. It appears in the table and in every result.')

    def test_captain_is_chosen_from_the_members(self):
        captain = by_id(self.page(), 'captain')
        options = [o.text() for o in captain.find_all('option')]
        self.assertEqual(options, sorted((r[0] for r in build.d.TEAM_ROSTER), key=str.lower))
        self.assertEqual([o.text() for o in captain.find_all('option') if 'selected' in o.attrs], ['candido.herzog'])
        self.assertTrue(self.hint(captain).startswith('Only members can be captain.'))

    def test_joining_is_a_choice_of_two_cards(self):
        cards = self.form().find_all('label', 'choice-card')
        self.assertEqual([c.find(cls='choice-card__title').text() for c in cards], ['Public', 'Invite only'])
        self.assertEqual(['checked' in c.find('input').attrs for c in cards], [False, True])

    def test_picture_shows_the_current_one_and_may_be_replaced_or_removed(self):
        self.assertEqual(self.form().find(cls='picture-field').find('img').attrs['src'], '../img/demo/treutel-olson.png')
        upload = by_id(self.page(), 'avatar')
        self.assertEqual(upload.attrs.get('type'), 'file')
        self.assertIn('optional', by_id(self.page(), 'avatar').parent.find('label').text())
        self.assertIn('Remove the current picture', self.form().find('label', 'check').text())

    def test_there_is_no_logo_link(self):
        self.assertNotIn('logo', self.form().text().lower())

    def test_description_is_optional_markdown(self):
        text = by_id(self.page(), 'description')
        self.assertIn('**Summer cup winners 2026.**', text.text())
        self.assertIn('optional', text.parent.find('label').text())
        self.assertTrue(self.hint(text).startswith('Up to 5,000 characters. Markdown works'))

    def test_preview_shows_the_text_as_the_team_page_will(self):
        preview = self.form().find('section', 'preview')
        self.assertEqual(preview.find('h2').text(), 'Preview')
        self.assertEqual([h.text() for h in preview.find_all('h3')], ['Practice', 'Joining'])

    def test_preview_follows_the_typing_without_a_button(self):
        # Updated by a script after a pause in typing (the user, 2026-10-28).
        preview = self.form().find('section', 'preview')
        self.assertIsNone(preview.find('button'))
        self.assertEqual(preview.find(cls='preview__note').text(),
                         'As the team page will show it, updated as you write. Nothing is saved until you press Save.')

    def test_preview_shows_only_with_scripts(self):
        # Without JavaScript there is no preview; Save shows the text on the team page.
        self.assertIn('hidden', self.form().find('section', 'preview').attrs)
        scripts = [x.attrs.get('src') for x in self.page().find_all('script')]
        self.assertIn('../js/description-preview.js', scripts)

    def test_preview_is_no_live_region(self):
        # Read aloud at every pause in typing it would cut into the typing.
        self.assertNotIn('aria-live', self.form().find(cls='preview__body').attrs)

    def test_preview_names_a_picture_from_another_site(self):
        blocked = self.form().find(cls='preview-blocked').text()
        self.assertTrue(blocked.startswith('Picture not shown: “Our crest” from i.imgur.example.'), blocked)
        # A description shows no pictures, from this website or another (the user, 2026-11-26).
        self.assertIn('Pictures are removed when you save; upload the team picture above instead.', blocked)

    def test_save_is_the_main_action_and_cancel_a_link(self):
        actions = self.form().find(cls='form-actions')
        self.assertEqual([(b.tag, b.label()) for b in actions.find_all(cls='btn')], [('button', 'Save'), ('a', 'Cancel')])
        self.assertIn('btn--primary', actions.find('button').classes)
        self.assertEqual(actions.find('a').attrs['href'], 'team-captain.html')


class PlayerNewTest(unittest.TestCase):
    """A player with nothing filled in yet (player-new: blinkfast, no team,
    time zone, description, or match), seen by another player, as the nine
    players and admins mostly chose and the user agreed on 2026-10-28."""

    def page(self) -> Node:
        return load('player-new')

    def fact(self, label: str) -> Node | None:
        for item in self.page().find('dl', 'datalist').find_all(cls='datalist__item'):
            if item.find('dt').text() == label:
                return item.find('dd')
        return None

    def section(self, title: str) -> Node:
        return by_id(self.page(), title).parent.parent

    def test_title_is_the_players_name(self):
        # As heard: the initial before it is hidden from screen readers.
        self.assertEqual(spoken(self.page().find('h1')), 'blinkfast')

    def test_team_says_no_team_as_the_player_list(self):
        team = self.fact('Team')
        self.assertEqual((team.text(), team.find('span').classes), ('no team', ['no-value']))
        self.assertIsNone(team.find('a'))

    def test_time_zone_says_not_set(self):
        self.assertEqual(self.fact('Time zone').text(), 'not set')

    def test_last_seen_then_joined(self):
        self.assertEqual((self.fact('Last seen').text(), self.fact('Joined').text()), ('yesterday', 'Apr 2024'))

    def test_who_may_invite_sees_invite_to_team_after_send_message(self):
        # Løkke is in a team, blinkfast in none (the user, 2026-10-29).
        actions = self.page().find(cls='page-head__actions').find_all(cls='btn')
        self.assertEqual([(a.text(), a.attrs['href']) for a in actions],
                         [('Send message', 'message-compose.html'), ('Invite to team', 'player-invite.html')])
        self.assertEqual([('btn--primary' in a.classes, 'btn--secondary' in a.classes) for a in actions], [(True, False), (False, True)])

    def test_no_description_no_row(self):
        self.assertIsNone(self.fact('Description'))

    def test_statistics_say_there_is_nothing_to_count(self):
        self.assertEqual(self.section('player-stats-title').find('p', 'empty').text(), 'No official two-team match yet.')

    def test_recent_matches_say_there_are_none_yet(self):
        recent = self.section('player-matches-title')
        self.assertEqual(recent.find('h2').text(), 'Recent matches')
        self.assertEqual(recent.find('p', 'empty').text(), 'No matches yet. A match shows up here as soon as its result is recorded.')
        self.assertIsNone(recent.find('table'))

    def test_rating_says_where_the_player_stands(self):
        rating = self.section('player-rating-title')
        self.assertEqual(rating.find('p', 'empty').text(), 'No rated match yet: blinkfast stands at the start rating of 1200.')
        self.assertIsNone(rating.find('figure'))

    def test_a_player_with_matches_is_unchanged(self):
        player = load('player')
        self.assertIsNotNone(by_id(player, 'player-matches-title').parent.parent.find('table'))
        self.assertIsNotNone(by_id(player, 'player-rating-title').parent.parent.find('figure'))
        self.assertEqual(by_id(player, 'player-matches-title').text(), 'Recent matches (3)')

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/player-new.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class PlayerInviteTest(unittest.TestCase):
    """The page that asks before an invitation goes out (player-invite): Løkke
    invites blinkfast to Leffler-Stark, as removing a member asks first; the
    lines as the nine players and admins changed them (the user, 2026-10-29)."""

    def page(self) -> Node:
        return load('player-invite')

    def test_breadcrumb_leads_back_to_the_player(self):
        crumbs = self.page().find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Players', 'blinkfast', 'Invite'])
        self.assertEqual([a.attrs['href'] for a in crumbs.find_all('a')], ['players.html', 'player-new.html'])

    def test_title_asks(self):
        self.assertEqual(self.page().find('h1').text(), 'Invite blinkfast to Leffler-Stark?')

    def test_what_happens(self):
        lines = [li.text() for li in self.page().find('ul', 'confirm__list').find_all('li')]
        self.assertEqual(lines, [
            'blinkfast gets a private message from you and can accept or decline.',
            'If blinkfast accepts, they join Leffler-Stark right away.',
            'The invitation expires after 14 days, on Sun 11 Oct.',
            # Joining another team no longer ends it: anyone may be invited (the user, 2026-10-31).
            'Until blinkfast answers or it expires, your team sees it under Pending invitations, '
            'with your name. Only the captain or an admin can revoke it.',
        ])

    def test_the_expiry_is_a_date(self):
        self.assertEqual(self.page().find('ul', 'confirm__list').find('time').attrs['datetime'], '2026-10-11')

    def test_names_are_links_on_first_mention(self):
        # Shows that a callsign is a name, whatever it reads like (player panel; the user, 2026-11-06).
        self.assertEqual(links(self.page().find('ul', 'confirm__list')),
                         [('blinkfast', 'player-new.html'), ('Leffler-Stark', '#team')])

    def test_send_invitation_posts_and_cancel_goes_back(self):
        form = self.page().find('main').find('form')
        self.assertEqual(form.attrs.get('method'), 'post')
        actions = form.find(cls='form-actions')
        button, cancel = actions.find('button'), actions.find('a')
        self.assertEqual((button.label(), 'btn--primary' in button.classes), ('Send invitation', True))
        self.assertEqual((cancel.text(), cancel.attrs['href']), ('Cancel', 'player-new.html'))

    def test_the_header_shows_who_invites(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'Løkke')

    def test_an_optional_note_goes_with_the_invitation(self):
        # Plain text, so no preview; the field starts empty (all nine, 2026-10-29).
        note = by_id(self.page(), 'note')
        self.assertEqual((note.tag, note.text(), note.attrs.get('maxlength')), ('textarea', '', '500'))
        self.assertEqual([x.attrs.get('id') for x in self.page().find('main').find('form').find_all('textarea')], ['note'])
        self.assertEqual(note.parent.find('label').text(), 'Note to blinkfast optional')
        self.assertEqual(by_id(self.page(), note.attrs['aria-describedby']).text(),
                         'Sent with the invitation, for example when your team plays. Up to 500 characters.')
        self.assertIsNone(self.page().find('main').find(cls='preview'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/player-invite.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class PlayerInvitedTest(unittest.TestCase):
    """Back on blinkfast's page after Løkke sent the invitation (player-
    invited): a notice as after removing a member, and no "Invite to team"
    while the invitation is open (the user, 2026-10-29)."""

    def page(self) -> Node:
        return load('player-invited')

    def test_a_notice_says_it_went_out(self):
        notice = self.page().find(cls='alert--success')
        self.assertEqual(notice.attrs.get('role'), 'status')
        self.assertEqual(notice.find(cls='alert__title').text(), 'blinkfast was invited to Leffler-Stark')
        self.assertEqual(notice.find_all('p')[1].text(),
                         'We sent blinkfast a private message from you. The invitation expires on Sun 11 Oct, 22:00 UTC+2; '
                         'until then your team sees it under Pending invitations.')

    def test_the_notice_links_no_name_of_this_page(self):
        # blinkfast's own page links not to itself (the user, 2026-11-06); the title waits for its own decision.
        self.assertEqual(links(self.page().find(cls='alert--success')), [('private message', 'message.html')])

    def test_the_notice_comes_before_the_card(self):
        main = [c for c in self.page().find('main').children if isinstance(c, Node)]
        self.assertEqual([c.tag for c in main[:3]], ['nav', 'div', 'div'])
        self.assertIn('alert--success', main[1].classes)
        self.assertIn('player-card', main[2].classes)

    def test_no_second_invitation(self):
        actions = self.page().find(cls='page-head__actions').find_all(cls='btn')
        self.assertEqual([a.text() for a in actions], ['Send message'])

    def test_before_sending_there_is_no_notice(self):
        self.assertIsNone(load('player-new').find(cls='alert--success'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/player-invited.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class PlayerInvitedByTeammateTest(unittest.TestCase):
    """Back on blinkfast's page when Mirabelle, a teammate, had invited them
    a moment earlier: the same green notice, but nothing was sent "from
    you", so it names her and links no message (the user, 2026-11-26)."""

    def notice(self) -> Node:
        alerts = load('player-invited-by-teammate').find('main').find_all(cls='alert')
        self.assertEqual(len(alerts), 1)
        return alerts[0]

    def test_it_names_the_teammate_who_invited(self):
        notice = self.notice()
        self.assertIn('alert--success', notice.classes)
        self.assertEqual(notice.attrs.get('role'), 'status')
        self.assertEqual(notice.find(cls='alert__title').text(), 'blinkfast was invited to Leffler-Stark')
        self.assertEqual(notice.find_all('p')[1].text(),
                         'Mirabelle invited blinkfast earlier. The invitation expires on Sun 11 Oct, 22:00 UTC+2; '
                         'until then your team sees it under Pending invitations.')

    def test_no_message_is_linked(self):
        self.assertEqual(links(self.notice()), [])

    def test_no_second_invitation(self):
        actions = load('player-invited-by-teammate').find(cls='page-head__actions').find_all(cls='btn')
        self.assertEqual([a.text() for a in actions], ['Send message'])

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/player-invited-by-teammate.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class PlayerInviteOnItsWayTest(unittest.TestCase):
    """Back on blinkfast's page before the invitation exists: it is made in
    the background, so the notice says it is on its way and checks by
    itself; after 2 minutes it says it takes longer, and a refusal says why
    (the user, 2026-11-14). "Invite to team" is gone meanwhile."""

    @staticmethod
    def text_of(notice: Node) -> str:
        """The paragraph right after the title."""
        paras = notice.find(cls='alert__body').find_all('p')
        return paras[[p.classes for p in paras].index(['alert__title']) + 1].text()

    def notice(self, name: str) -> Node:
        alerts = self.main(name).find_all(cls='alert')
        self.assertEqual(len(alerts), 1)
        return alerts[0]

    def main(self, name: str) -> Node:
        return load(name).find('main')

    def test_sending_says_so_in_a_status(self):
        notice = self.notice('player-inviting')
        self.assertIn('alert--info', notice.classes)
        self.assertEqual(notice.attrs.get('role'), 'status')
        self.assertEqual(notice.find(cls='alert__title').text(), 'Sending the invitation to blinkfast for Leffler-Stark…')
        self.assertEqual(self.text_of(notice), 'This usually takes under a minute. This notice changes once it is sent.')
        self.assertIsNone(notice.find('button'))

    def test_sending_turns_a_spinner_in_place_of_the_icon(self):
        # The spinner only when motion is allowed; else the send icon (the user, 2026-11-14).
        notice = self.notice('player-inviting')
        spin = notice.find(cls='alert__spin')
        self.assertIn('spinner', spin.classes)
        self.assertEqual(spin.attrs.get('aria-hidden'), 'true')
        still = notice.find(cls='alert__icon--still')
        self.assertEqual((still.tag, still.attrs.get('aria-hidden')), ('svg', 'true'))
        css = (build.TOOLS / 'base.css').read_text()
        self.assertRegex(css, r'\.alert__icon--still \{ display: none; \}', 'the still icon waits')
        self.assertRegex(css, r'prefers-reduced-motion: reduce\)\s*\{[^}]*\.alert__spin \{ display: none; \}\s*'
                              r'\.alert__icon--still \{ display: block; \}', 'with reduced motion the icon, not the spinner')

    def test_the_spinner_takes_the_icons_size_and_place(self):
        # As heavy as the shared .spinner rule would lose to it, which comes later.
        css = (build.TOOLS / 'base.css').read_text()
        rule = re.search(r'\.alert \.alert__spin \{([^}]*)\}', css)
        self.assertIsNotNone(rule)
        self.assertIn('width: 1.25em; height: 1.25em;', rule.group(1))
        self.assertIn('margin: 0.1em 0 0;', rule.group(1))
        self.assertIn('vertical-align: 0;', rule.group(1))

    def test_every_spinner_keeps_turning_in_forced_colours(self):
        css = (build.TOOLS / 'base.css').read_text()
        self.assertRegex(css, r'forced-colors: active\)\s*\{\s*\.spinner \{ forced-color-adjust: none; '
                              r'border-color: GrayText; border-top-color: CanvasText; \}', 'a grey track, a dark arc')

    def test_later_it_says_it_takes_longer(self):
        notice = self.notice('player-invite-late')
        self.assertIn('alert--warning', notice.classes)
        self.assertEqual(notice.attrs.get('role'), 'status', 'nothing failed yet: polite, not an alert')
        self.assertEqual(notice.find(cls='alert__title').text(), 'The invitation has not gone out yet')
        self.assertEqual(self.text_of(notice),
                         'It is taking longer than usual and may still go out. We keep checking; you can also check again yourself.')
        button = notice.find('button')
        self.assertEqual((button.find(cls='btn__label').text(), button.attrs.get('type')), ('Check again', 'button'))
        busy = button.find(cls='btn__busy')
        self.assertEqual((busy.text(), busy.attrs.get('aria-hidden')), ('Checking…', 'true'), 'shown while it checks')
        self.assertNotIn('data-busy', button.attrs)

    def test_a_refusal_says_why(self):
        notice = self.notice('player-invite-refused')
        self.assertIn('alert--error', notice.classes)
        self.assertEqual(notice.attrs.get('role'), 'alert', 'the final answer interrupts, as when a press gives up')
        self.assertEqual(notice.find(cls='alert__title').text(), 'The invitation could not be sent')
        self.assertEqual(self.text_of(notice), 'blinkfast’s account is no longer active.')
        self.assertIsNone(notice.find('button'))

    def test_the_notice_comes_before_the_card_and_invite_is_gone(self):
        for name in ('player-inviting', 'player-invite-late', 'player-invite-refused'):
            with self.subTest(name):
                main = [c for c in self.main(name).children if isinstance(c, Node)]
                self.assertEqual([c.tag for c in main[:3]], ['nav', 'div', 'div'])
                self.assertIn('alert', main[1].classes)
                self.assertIn('player-card', main[2].classes)
                actions = self.main(name).find(cls='page-head__actions').find_all(cls='btn')
                self.assertEqual([a.text() for a in actions], ['Send message'])

    def test_the_specimen_lists_them(self):
        index = (build.ROOT / 'daylight' / 'index.html').read_text()
        for name in ('player-inviting', 'player-invite-late', 'player-invite-refused'):
            self.assertIn(f'href="pages/{name}.html"', index)


class MessageBreadcrumbTest(unittest.TestCase):
    """A message's trail ends in a short "Message", not the subject: the H1
    right below says it, a long subject wrapped on phones and was read
    twice (player panel; the user, 2026-11-06, for messages only)."""

    def test_the_trail_ends_in_message(self):
        for name in ('message', 'message-invitation-ended'):
            with self.subTest(page=name):
                trail = load(name).find('nav', 'breadcrumb')
                self.assertEqual([li.text() for li in trail.find_all('li')], ['Messages', 'Inbox', 'Message'])
                self.assertEqual(trail.find_all('li')[-1].find('span').attrs.get('aria-current'), 'page')

    def test_a_reply_names_the_message_the_same_way(self):
        trail = load('message-reply').find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in trail.find_all('li')], ['Messages', 'Inbox', 'Message', 'Reply'])


class MessageLinksTest(unittest.TestCase):
    """Web addresses in a message people wrote are links (the user,
    2026-11-07). One to this website opens here; one to another site says
    so with a symbol and opens in a new tab. The text stays as written."""

    def body(self, name: str) -> Node:
        return load(name).find('article', 'message').find(cls='message__body')

    def test_an_address_of_this_site_opens_here(self):
        [link] = self.body('message-invitation').find_all('a')
        self.assertEqual(link.text(), 'https://owl-league.example/teams/12/show#invitation')
        self.assertEqual(link.attrs['href'], 'https://owl-league.example/teams/12/show#invitation')
        self.assertIsNone(link.attrs.get('target'))
        self.assertIsNone(link.find('svg'))

    def test_an_address_of_another_site_says_so_and_opens_a_new_tab(self):
        [link] = self.body('message').find_all('a')
        self.assertEqual(link.attrs['href'], 'https://forums.bzflag.org/viewtopic.php?t=4521')
        self.assertEqual(link.attrs.get('target'), '_blank')
        self.assertEqual(link.attrs.get('rel'), 'noopener noreferrer')
        self.assertIn('link__ext', link.find('svg').classes)
        self.assertEqual(link.find(cls='visually-hidden').text(), '(external, opens in a new tab)')

    def test_written_markup_stays_text(self):
        html = build.user_text('see <b>https://forums.bzflag.org/a?x=1&y=2</b>.')
        self.assertIn('&lt;b&gt;', html)
        node = parse(html)
        # The address ends before the markup and the full stop.
        self.assertEqual(node.find('a').attrs['href'], 'https://forums.bzflag.org/a?x=1&y=2')

    def test_where_an_address_ends(self):
        # A closing bracket belongs to the address only when the address opened it (the reviews, 2026-11-07).
        for text, href in (
                ('see https://en.wikipedia.org/wiki/Capture_(game).', 'https://en.wikipedia.org/wiki/Capture_(game)'),
                ('(see https://forums.bzflag.org/x)', 'https://forums.bzflag.org/x'),
                ('[https://forums.bzflag.org/x]', 'https://forums.bzflag.org/x'),
                ('“https://forums.bzflag.org/x”', 'https://forums.bzflag.org/x'),
                ('https://forums.bzflag.org/x…', 'https://forums.bzflag.org/x'),
                ("'https://forums.bzflag.org/x'!", 'https://forums.bzflag.org/x')):
            with self.subTest(text=text):
                self.assertEqual(parse(build.user_text(text)).find('a').attrs['href'], href)

    def test_this_site_by_its_exact_host(self):
        # http too: behind a proxy the app may write its own addresses so (the Symfony review, 2026-11-07).
        for url in ('http://owl-league.example/teams/12/show', 'https://OWL-LEAGUE.example/'):
            with self.subTest(url=url):
                link = parse(build.user_text(url)).find('a')
                self.assertEqual(link.attrs['href'], url)
                self.assertIsNone(link.attrs.get('target'))
        # Exactly the host: "www." is another host (the user, 2026-11-07), as is one that only starts alike.
        self.assertEqual(parse(build.user_text('https://www.owl-league.example/')).find('a').attrs.get('target'), '_blank')
        self.assertEqual(parse(build.user_text('https://owl-league.example.evil.test/')).find('a').attrs.get('target'), '_blank')

    def test_the_symbol_never_starts_a_line(self):
        # It sticks to the last character of the address (the frontend review, 2026-11-07).
        link = parse(build.user_text('https://forums.bzflag.org/viewtopic.php?t=4521')).find('a')
        tail = link.find(cls='nobr')
        self.assertEqual(tail.text(), '1')
        self.assertIsNotNone(tail.find('svg'))

    def test_direction_marks_end_an_address(self):
        # They could make the shown address read differently from the real one (the Symfony review, 2026-11-07).
        self.assertEqual(parse(build.user_text('https://forums.bzflag.org/x\u202egnp.exe')).find('a').attrs['href'],
                         'https://forums.bzflag.org/x')

    def test_only_web_addresses(self):
        for text in ('javascript:alert(1)', 'mailto:a@b.example', 'www.example.org'):
            with self.subTest(text=text):
                self.assertIsNone(parse(build.user_text(text)).find('a'))

    def test_a_long_address_wraps(self):
        css = (build.ROOT / 'daylight' / 'css' / 'system.css').read_text()
        self.assertIn('.message__body a { overflow-wrap: anywhere; }', css)
        # The symbol stays in the line, after the address (block by default in base.css).
        self.assertIn('.link__ext { display: inline-block;', css)

    def test_the_specimen_lists_the_invitation(self):
        self.assertIn('href="pages/message-invitation.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class ForumLinkTest(unittest.TestCase):
    """The forum is another site: its menu entry says so and opens a new tab,
    as an address in a message does (the user, 2026-11-07). Daylight has no
    such menu yet; the More panel of the priority navigation holds it."""

    def test_the_forum_entry_is_external(self):
        [link] = [a for a in parse(build.more_panel('player')).find_all('a') if a.text().startswith('BZFlag forum')]
        self.assertEqual(link.attrs['href'], 'https://forums.bzflag.org/')
        self.assertEqual(link.attrs.get('target'), '_blank')
        self.assertEqual(link.attrs.get('rel'), 'noopener noreferrer')
        self.assertIsNotNone(link.find('svg'))
        self.assertEqual(link.find(cls='visually-hidden').text(), '(external, opens in a new tab)')


class MessageInvitationEndedTest(unittest.TestCase):
    """The league's message when an invitation expired without an answer
    (message-invitation-ended), as Løkke gets it: no person as sender, no
    reply (all nine, the user, 2026-10-29). A declined one comes from the
    player who declined (the user, 2026-12-12)."""

    def page(self) -> Node:
        return load('message-invitation-ended')

    def article(self) -> Node:
        return self.page().find('article', 'message')

    def test_the_subject(self):
        # The subject says what happened, so the inbox row alone tells Løkke (the user, 2026-11-05).
        self.assertEqual(self.article().find('h1').text(), 'Your invitation to blinkfast expired')

    def test_the_league_sends_it_with_the_owl_and_no_link(self):
        sender = self.article().find('dl', 'message__meta').find('dd')
        self.assertEqual(sender.text(), 'Owl League')
        self.assertIsNone(sender.find('a'))
        self.assertEqual(sender.find('img').attrs['src'], '../img/owl-favicon.svg')

    def test_the_text_links_the_player(self):
        body = self.article().find(cls='message__body')
        self.assertEqual(body.text(), 'Your invitation to blinkfast for Leffler-Stark expired after 14 days without an answer. You can invite them again from their page.')
        self.assertEqual(links(body), [('blinkfast', 'player-new.html'), ('Leffler-Stark', '#team')])

    def test_no_reply_and_it_says_so(self):
        self.assertEqual(self.article().find('p', 'message__automatic').text(),
                         'An automatic message from the league; replies are not possible.')
        buttons = [b.text() for b in self.article().find(cls='message__actions').find_all(cls='btn')]
        self.assertEqual(buttons, ['Delete'])

    def test_no_earlier_conversation(self):
        self.assertIsNone(self.page().find('section', 'thread'))

    def test_it_is_loekkes_inbox(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'Løkke')

    def test_a_message_from_a_person_keeps_its_reply(self):
        buttons = [b.text() for b in load('message').find(cls='message__actions').find_all(cls='btn')]
        self.assertEqual(buttons, ['Reply', 'Reply to all', 'Delete'])

    def test_a_message_to_one_player_has_no_reply_to_all(self):
        # "Reply to all" shows only when someone else took part (the user, 2026-12-12).
        buttons = [b.text() for b in load('message-invitation').find(cls='message__actions').find_all(cls='btn')]
        self.assertEqual(buttons, ['Reply', 'Delete'])

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/message-invitation-ended.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class TeamEditEmptyTest(unittest.TestCase):
    """Team edit while the description is empty (team-edit-empty), as all
    nine players and admins chose B on 2026-10-28: the preview stays and
    says in one sentence what the team page shows."""

    def page(self) -> Node:
        return load('team-edit-empty')

    def test_the_description_is_empty(self):
        self.assertEqual(by_id(self.page(), 'description').text(), '')

    def test_preview_says_the_team_page_shows_none(self):
        body = self.page().find(cls='preview__body')
        self.assertEqual([(p.text(), p.classes) for p in body.find_all('p')],
                         [('Empty, so the team page shows no description.', ['empty'])])

    def test_the_rest_is_the_edit_form(self):
        legends = [l.text() for l in self.page().find('form').find_all('legend')]
        self.assertEqual(legends, ['Team', 'Joining', 'Picture', 'Description'])


class TeamEditPreviewFailedTest(unittest.TestCase):
    """Team edit when the preview could not load (team-edit-preview-failed):
    the quiet line of the other failed parts instead of the preview, with no
    promise the page cannot keep; the text stays in its field (the user,
    2026-10-29)."""

    def page(self) -> Node:
        return load('team-edit-preview-failed')

    def body(self) -> Node:
        return self.page().find(cls='preview__body')

    def test_the_preview_keeps_its_heading_and_note(self):
        preview = self.page().find('section', 'preview')
        self.assertEqual(preview.find('h2').text(), 'Preview')
        self.assertEqual(preview.find('p', 'preview__note').text(),
                         'As the team page will show it, updated as you write. Nothing is saved until you press Save.')

    def test_one_quiet_line_instead_of_the_preview(self):
        self.assertEqual([p.text() for p in self.body().find_all('p')], ['Could not load the preview. Try again'])
        line = self.body().find('p', 'failed-line')
        self.assertEqual(line.find('button').attrs.get('type'), 'button')

    def test_no_promise_and_no_old_preview(self):
        self.assertNotIn('Save', self.body().text())
        self.assertEqual(self.body().find_all('h3'), [])
        self.assertIsNone(self.body().find(cls='preview-blocked'))

    def test_no_box_no_colour_no_icon(self):
        self.assertEqual(self.body().find_all(cls='alert'), [])
        self.assertEqual(self.body().find_all('svg'), [])

    def test_nothing_is_announced(self):
        preview = self.page().find('section', 'preview')
        for node in [preview, *preview.find_all()]:
            self.assertNotIn('aria-live', node.attrs)
            self.assertNotIn(node.attrs.get('role'), ('status', 'alert'))

    def test_the_text_stays_in_its_field(self):
        self.assertEqual(by_id(self.page(), 'description').text(), by_id(load('team-edit'), 'description').text())

    def test_the_rest_is_the_edit_form(self):
        legends = [l.text() for l in self.page().find('form').find_all('legend')]
        self.assertEqual(legends, ['Team', 'Joining', 'Picture', 'Description'])

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/team-edit-preview-failed.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class TeamEditErrorTest(unittest.TestCase):
    """Team edit after saving a name another team has (team-edit-error), as
    the proposal shows it: a summary on top, the message at the field."""

    def page(self) -> Node:
        return load('team-edit-error')

    def test_summary_counts_the_problems(self):
        summary = self.page().find(cls='alert--error')
        self.assertEqual(summary.find(cls='alert__title').text(), '1 problem needs your attention')

    def test_summary_links_to_the_field_with_its_own_message(self):
        # The field's label, then its message unchanged: one text for one problem (the user, 2026-12-10).
        link = self.page().find(cls='alert--error').find('a')
        self.assertEqual((link.text(), link.attrs['href']),
                         ('Name: “Leffler-Stark” is already a team. Choose another name.', '#name'))

    def test_the_field_keeps_the_name_typed(self):
        self.assertEqual(by_id(self.page(), 'name').attrs.get('value'), 'Leffler-Stark')

    def test_the_field_is_invalid_and_says_why(self):
        name = by_id(self.page(), 'name')
        self.assertEqual(name.attrs.get('aria-invalid'), 'true')
        error_id = name.attrs['aria-describedby'].split()[0]
        self.assertEqual(by_id(self.page(), error_id).text(), '“Leffler-Stark” is already a team. Choose another name.')
        # The quotes show what was typed; no link out of the form (the user, 2026-11-06).
        self.assertEqual(links(by_id(self.page(), error_id)), [])
        self.assertIn('has-error', name.parent.classes)

    def test_the_hint_stays_described(self):
        self.assertIn('name-hint', by_id(self.page(), 'name').attrs['aria-describedby'].split())

    def test_the_rest_is_the_edit_form(self):
        legends = [l.text() for l in self.page().find('form').find_all('legend')]
        self.assertEqual(legends, ['Team', 'Joining', 'Picture', 'Description'])

    def test_the_edit_form_without_errors_has_no_summary(self):
        self.assertIsNone(load('team-edit').find(cls='alert--error'))


class TeamDeactivateTest(unittest.TestCase):
    """Deactivating the team as its captain (team-deactivate), as the user
    chose on 2026-10-25: the website's table of the team (Name, Rating,
    Members) above the proposal's consequences, only sentences that hold."""

    def page(self) -> Node:
        return load('team-deactivate')

    def table(self) -> Node:
        return self.page().find('main').find('table')

    def consequences(self) -> list[str]:
        return [li.text() for li in self.page().find('ul', 'confirm__list').find_all('li')]

    def test_breadcrumb_leads_back_through_the_team(self):
        crumbs = self.page().find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Teams', 'Treutel-Olson', 'Deactivate'])
        self.assertEqual([a.attrs['href'] for a in crumbs.find_all('a')], ['teams.html', 'team-captain.html'])

    def test_title_asks_about_the_team(self):
        self.assertEqual(self.page().find('h1').text(), 'Deactivate Treutel-Olson?')

    def test_header_shows_the_captain(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'candido.herzog')

    def test_table_has_the_websites_columns(self):
        self.assertEqual([th.text() for th in self.table().find('thead').find_all('th')], ['Name', 'Rating', 'Members'])

    def test_table_shows_the_team_with_its_rating_and_members(self):
        row = self.table().find('tbody').find('tr')
        self.assertEqual([c.text() for c in row.children if isinstance(c, Node)], ['Treutel-Olson', '1260', '8'])

    def test_rating_carries_its_rank_image(self):
        self.assertEqual(self.table().find(cls='rank').attrs.get('data-rank'), '1200')

    def test_table_is_named_for_screen_readers(self):
        self.assertEqual(self.table().find('caption').text(), 'The team you are about to deactivate')

    def test_consequences_are_a_section_named_what_happens(self):
        section = self.page().find('section', 'confirm')
        self.assertEqual(by_id(self.page(), section.attrs['aria-labelledby']).text(), 'What happens')

    def test_every_member_is_named_captain_first(self):
        self.assertEqual(self.consequences()[0], 'All 8 members leave the team: candido.herzog, vhackett, player, tankgirl, '
                                                 'Saxifrage, mo.otto, Quillon, ripcord. Each can join or found another team.')

    def test_the_captain_loses_the_role(self):
        self.assertEqual(self.consequences()[1], 'candido.herzog is no longer captain.')

    def test_the_team_leaves_the_list(self):
        self.assertEqual(self.consequences()[2], 'The team disappears from the team list.')

    def test_matches_and_ratings_stay_as_many_as_the_team_page_lists(self):
        count = len(build.d.TEAM_HISTORY)
        self.assertEqual(self.consequences()[3], f'Its {count} matches stay in the history, and every rating stays as it is.')

    def test_the_pending_invitation_ends(self):
        self.assertEqual(self.consequences()[4], 'The pending invitation to blinkfast can no longer be accepted.')

    def test_names_are_links_on_first_mention(self):
        # Every member in the list too, captain first; "an admin" is a role (the user, 2026-11-06).
        self.assertEqual(links(self.page().find('ul', 'confirm__list')), [
            ('candido.herzog', 'player-many-matches.html'), ('vhackett', '#u'), ('player', 'player.html'),
            ('tankgirl', '#u'), ('Saxifrage', '#u'), ('mo.otto', '#u'), ('Quillon', '#u'), ('ripcord', '#u'),
            ('blinkfast', 'player-new.html')])

    def test_only_an_admin_can_reactivate(self):
        self.assertEqual(self.consequences()[5:], ['Only an admin can reactivate it, with a new captain.'])

    def test_no_sentence_promises_a_list_of_inactive_teams(self):
        self.assertNotIn('inactive teams', self.page().find('main').text())

    def test_note_says_why_it_is_not_deleted_and_that_its_page_stays(self):
        self.assertEqual(self.page().find(cls='confirm__why').text(),
                         'A team with matches is deactivated, not deleted, so that results and ratings stay correct. '
                         'Its page stays readable for everyone.')

    def test_deactivate_is_red_and_names_the_team(self):
        button = self.page().find('section', 'confirm').find('button')
        self.assertEqual((button.label(), 'btn--danger' in button.classes), ('Deactivate Treutel-Olson', True))
        self.assertIn('btn--wrap', button.classes, 'a long team name takes as many lines as it needs')

    def test_cancel_is_a_link_back_to_the_team(self):
        actions = self.page().find('section', 'confirm').find(cls='form-actions')
        self.assertEqual([(b.tag, b.label()) for b in actions.find_all(cls='btn')], [('button', 'Deactivate Treutel-Olson'), ('a', 'Cancel')])
        cancel = actions.find('a')
        self.assertEqual((cancel.attrs['href'], 'btn--quiet' in cancel.classes), ('team-captain.html', True))

    def test_captain_and_admin_reach_it_from_the_team_page(self):
        for name in ('team-captain', 'team-admin'):
            with self.subTest(page=name):
                button = load(name).find('header', 'team-head').find(cls='btn--danger')
                self.assertEqual(button.attrs.get('href'), 'team-deactivate.html')



class AsTheAppDecidedTest(unittest.TestCase):
    """What was decided in the app and had not come here (the user,
    2027-01-01: an alignment goes both ways)."""

    def test_latest_results_lead_with_the_number_of_the_match(self):
        rows = load('home').find_all('tr', 'match-table__date-row')
        self.assertEqual([links(r)[0][0] for r in rows], ['Match #21', 'Match #20', 'Match #19', 'Match #18'])
        for row in rows:
            self.assertEqual(len(links(row)), 1, 'the date is no link of its own')
            self.assertIsNone(row.find('a').find('time'))
            self.assertIsNotNone(row.find('time'))
        # The list of all matches links the date.
        self.assertIsNotNone(load('matches').find('tr', 'match-table__date-row').find('a').find('time'))

    def test_the_place_of_your_team_has_the_words_of_the_team_page(self):
        self.assertEqual(load('home').find(cls='your-team__rank').text(), 'rank 1 of 16')

    def test_the_outcome_is_bold_under_the_rating_line_too(self):
        for name in ('home', 'team'):
            rows = load(name).find('table', 'ledger').find('tbody').find_all('th', 'ledger__match')
            self.assertTrue(rows, name)
            for row in rows:
                outcome = row.find(cls='ledger__outcome')
                self.assertIsNotNone(outcome, f'{name}: {row.text()}')
                self.assertRegex(outcome.text(), r'^(Won|Lost|Drawn|\d+(st|nd|rd|th) of \d+)$')
                self.assertTrue(row.text().startswith(outcome.text()))

    def test_news_say_nothing_about_who_writes_them(self):
        head = load('news').find(cls='page-head')
        self.assertEqual(head.text(), 'News')

    def test_the_server_tracker_has_one_spelling(self):
        found = 0
        for path in sorted((build.ROOT / 'daylight' / 'pages').glob('*.html')):
            text = path.read_text()
            self.assertFalse('Server tracker' in text, path.name)
            found += text.count('Server Tracker')
        self.assertTrue(found)

    def test_the_month_a_player_joined_can_show_its_time(self):
        cells = load('players').find_all('td', 'col-joined')
        self.assertTrue(cells)
        for cell in cells:
            self.assertEqual(cell.find('time').text(), cell.text())
        joined = next(i for i in load('player').find_all(cls='datalist__item') if i.find('dt').text() == 'Joined')
        self.assertEqual(joined.find('time').text(), joined.find('dd').text())


class HomeTeamDeactivatedTest(unittest.TestCase):
    """"Your team" for a player still on a deactivated team
    (home-team-deactivated), as the user chose on 2026-10-25 (draft a′, the
    pick of three reviewers): one sentence naming the team and the one way out,
    leaving. A team that no longer plays shows no numbers. Its page stays
    readable, so the name is a link, as every name in running text (the user,
    2026-11-06)."""

    def page(self) -> Node:
        return load('home-team-deactivated')

    def box(self) -> Node:
        return self.page().find(cls='your-team')

    def team(self) -> str:
        return build.d.YOUR_TEAM['team']

    def test_the_sentence_links_the_team_not_in_bold(self):
        sentence = self.box().find('p', 'your-team__none')
        self.assertIsNone(sentence.find('strong'))
        self.assertEqual(links(sentence), [(self.team(), 'team.html')])
        self.assertEqual(sentence.text(), f'{self.team()} has been deactivated. It no longer plays in the league. '
                                          'Leave it, then you can join another team or start your own.')

    def test_leaving_is_the_only_way_out(self):
        buttons = self.box().find_all(cls='btn')
        self.assertEqual([(a.text(), a.attrs.get('href')) for a in buttons], [(f'Leave {self.team()}', '#leave')])
        self.assertEqual(buttons[0].classes, ['btn', 'btn--secondary', 'btn--wrap'])

    def test_no_numbers_of_a_team_that_no_longer_plays(self):
        for cls in ('your-team__rank', 'stats', 'rline', 'ledger'):
            with self.subTest(part=cls):
                self.assertIsNone(self.box().find(cls=cls))

    def test_no_row_in_latest_results_is_marked_as_yours(self):
        self.assertEqual(self.page().find_all(cls='is-your-team'), [])
        self.assertEqual(self.page().find_all(cls='your-team-label'), [])



class TeamDeactivatedTest(unittest.TestCase):
    """The page of a deactivated team, readable for everyone, seen by an
    admin (team-deactivated), as the daylight-data-2 proposal draws it; the
    user chose on 2026-10-25 to keep it readable and to leave "Inactive" out
    of the breadcrumb. Its sections are the team page's."""

    def page(self) -> Node:
        return load('team-deactivated')

    def section(self, title_id: str) -> Node:
        return by_id(self.page(), title_id).parent.parent

    def about(self) -> dict[str, str]:
        items = self.section('team-about-title').find('dl', 'datalist').find_all('div', 'datalist__item')
        return {i.find('dt').text(): i.find('dd').text() for i in items}

    def test_breadcrumb_has_no_inactive_level(self):
        crumbs = self.page().find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Teams', 'Night Shift'])
        self.assertEqual([a.attrs['href'] for a in crumbs.find_all('a')], ['teams.html'])

    def test_title_is_the_team(self):
        self.assertEqual(self.page().find('h1').text(), 'Night Shift')

    def test_header_shows_the_admin(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'admin')

    def test_without_a_picture_the_initials_stand_in(self):
        self.assertEqual(self.page().find('header', 'team-head').find(cls='team-avatar').text(), 'NS')

    def test_head_says_deactivated_and_not_ranked(self):
        meta = self.page().find(cls='team-head__meta')
        self.assertEqual(meta.text(), 'Deactivated 1187 · not ranked')
        self.assertIsNotNone(meta.find(cls='rating--large'))

    def test_an_admin_may_reactivate(self):
        actions = self.page().find('header', 'team-head').find(cls='page-head__actions')
        kinds = [(next(c for c in b.classes if c.startswith('btn--')), b.text()) for b in actions.find_all(cls='btn')]
        self.assertEqual(kinds, [('btn--primary', 'Reactivate')])

    def test_reactivate_leads_to_its_page(self):
        button = self.page().find('header', 'team-head').find(cls='btn--primary')
        self.assertEqual(button.attrs.get('href'), 'team-reactivate.html')

    def test_a_notice_says_what_stays(self):
        notice = self.page().find(cls='alert--info')
        self.assertEqual(notice.find(cls='alert__title').text(), 'This team is deactivated')
        self.assertEqual(notice.find(cls='alert__body').find_all('p')[1].text(),
                         'Its 6 matches stay in the history and in other teams’ ratings. It is not ranked and has no members. '
                         'An admin can reactivate it with a new captain.')

    def test_the_notice_links_an_admin_to_contact(self):
        link = self.page().find(cls='alert--info').find('a')
        self.assertEqual((link.text(), link.attrs['href']), ('An admin', '#contact'))

    def test_about_holds_the_facts_of_a_deactivated_team(self):
        self.assertEqual(list(self.about()), ['Status', 'Founded', 'Members', 'Last rating', 'Last match'])

    def test_status_says_when_and_by_whom(self):
        self.assertEqual(self.about()['Status'], 'Deactivated on 3 Aug, by Łukasz.W, its captain then')

    def test_founded(self):
        self.assertEqual(self.about()['Founded'], '2 Apr 2024')

    def test_members_says_deactivating_removed_them(self):
        self.assertEqual(self.about()['Members'], 'none: deactivating removed all 5')

    def test_last_rating_is_not_ranked(self):
        self.assertEqual(self.about()['Last rating'], '1187 not ranked while deactivated')

    def test_last_match_with_its_age(self):
        self.assertEqual(self.about()['Last match'], '12 Jul 3 months ago')

    def test_statistics_count_the_record(self):
        stats = self.section('team-stats-title').find('dl', 'stats')
        self.assertEqual([i.find('dd').find(cls='stats__count').text() if i.find(cls='stats__count') else i.find('dd').text()
                          for i in stats.find_all('div', 'stats__item')], ['2', '1', '3', '6'])

    def test_roster_says_why_it_is_empty(self):
        roster = self.section('team-roster-title')
        self.assertEqual(by_id(self.page(), 'team-roster-title').text(), 'Roster')
        self.assertIsNone(roster.find('table'))
        self.assertEqual(roster.find('p', 'empty').text(),
                         'No members. Deactivating a team removes everyone from it, the captain too; they can join or found other teams.')

    def test_matches_list_all_six_newest_entry_first(self):
        rows = self.section('team-matches-title').find('tbody').find_all('tr')
        self.assertEqual(by_id(self.page(), 'team-matches-title').text(), 'Recent matches (6)')
        self.assertEqual([r.attrs['data-match'] for r in rows], ['404', '399', '395', '392', '389', '385'])

    def test_six_matches_need_no_pages(self):
        self.assertIsNone(self.section('team-matches-title').find('nav', 'pagination'))

    def test_the_rating_line_ends_at_the_last_rating(self):
        summary = self.section('team-rating-title').find(cls='rline__summary').text()
        self.assertEqual(summary, 'From 1200 at the start to 1187 now (−13) over 6 rated matches; the lowest was 1185.')

    def test_every_match_with_its_rating_change(self):
        details = self.section('team-rating-title').find('details')
        self.assertEqual(details.find('summary').text(), 'Every match with its rating change (6)')
        self.assertEqual(len(details.find('tbody').find_all('tr')), 6)

    def test_record_against_six_opponents(self):
        foot = self.section('team-opponents-title').find('tfoot')
        self.assertEqual([c.text() for c in foot.find('tr').children if isinstance(c, Node)][:5], ['6 opponents', '2', '1', '3', '6'])

    def test_nothing_of_a_team_with_members(self):
        main = self.page().find('main')
        self.assertIsNone(by_id(self.page(), 'team-invitations-title'))
        self.assertNotIn('Captain', [dt.text() for dt in main.find_all('dt')])
        self.assertNotIn('Joining', [dt.text() for dt in main.find_all('dt')])



class TeamReactivateTest(unittest.TestCase):
    """Reactivating a deactivated team as an admin (team-reactivate), as the
    daylight-data-2 proposal draws it (the user, 2026-10-25): one team, named
    in the title; a new captain picked from the players without a team."""

    def page(self) -> Node:
        return load('team-reactivate')

    def form(self) -> Node:
        return self.page().find('main').find('form')

    def test_breadcrumb_leads_back_through_the_team(self):
        crumbs = self.page().find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Teams', 'Night Shift', 'Reactivate'])
        self.assertEqual([a.attrs['href'] for a in crumbs.find_all('a')], ['teams.html', 'team-deactivated.html'])

    def test_title_names_the_team(self):
        self.assertEqual(self.page().find('h1').text(), 'Reactivate Night Shift')

    def test_lede_says_what_the_captain_is_for(self):
        self.assertEqual(self.page().find(cls='page-head__lede').text(),
                         'A team needs a captain. Choose a player without a team; they become its first member, '
                         'the others join or are invited as usual.')

    def test_header_shows_the_admin(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'admin')

    def test_the_form_asks_only_for_a_new_captain(self):
        self.assertEqual([l.text() for l in self.form().find_all('legend')], ['New captain'])

    def test_captain_is_a_required_search_named_captain(self):
        field = by_id(self.page(), 'captain')
        self.assertEqual((field.attrs.get('role'), field.attrs.get('aria-required')), ('combobox', 'true'))
        self.assertEqual(by_id(self.page(), field.attrs['aria-labelledby']).text(), 'Captain')

    def test_suggestions_are_players_without_a_team(self):
        group = self.form().find(cls='optgroup')
        self.assertEqual(group.find(cls='optgroup-header').text(), 'Players without a team')
        self.assertEqual([o.find(cls='picker__name').text() for o in group.find_all(cls='option')], ['blinkfast'])

    def test_hint_counts_the_players_without_a_team(self):
        field = by_id(self.page(), 'captain')
        hint = by_id(self.page(), field.attrs['aria-describedby'])
        # How many, not who: a league has dozens (the user, 2026-12-10).
        self.assertEqual(hint.text(), 'Only players without a team: 3 right now.')
        # A hint has no links: it is read as plain text, and a link leads out of the form (the user, 2026-11-06).
        self.assertEqual(links(hint), [])

    def test_reactivate_is_the_main_action_and_cancel_a_link(self):
        actions = self.form().find(cls='form-actions')
        self.assertEqual([(b.tag, b.label()) for b in actions.find_all(cls='btn')], [('button', 'Reactivate'), ('a', 'Cancel')])
        self.assertIn('btn--primary', actions.find('button').classes)
        self.assertEqual(actions.find('a').attrs['href'], 'team-deactivated.html')



def team_rows(page: Node) -> dict[str, Node]:
    table = page.find('main').find('table', 'standings')
    return {r.find(cls='team-cell__name').text(): r for r in table.find('tbody').find_all('tr')}


def cells(row: Node) -> list[Node]:
    return [c for c in row.children if isinstance(c, Node)]


class TeamsTabsTest(unittest.TestCase):
    """The team list in two tabs, as the daylight-data-2 proposal draws it
    (the user, 2026-10-25): Active holds the teams with a match in the last
    45 days, ranked; Inactive the others and the deactivated ones."""

    def tabs(self, name: str) -> list[Node]:
        return load(name).find('nav', 'team-tabs').find_all('a', 'folder-tab')

    def test_both_tabs_name_their_teams_with_a_count(self):
        for name in ('teams', 'teams-inactive'):
            with self.subTest(page=name):
                self.assertEqual([a.text() for a in self.tabs(name)], ['Active 16', 'Inactive 6'])
                self.assertEqual([a.attrs['href'] for a in self.tabs(name)], ['teams.html', 'teams-inactive.html'])

    def test_the_rank_legend_is_folded_on_both_tabs(self):
        for name in ('teams', 'teams-inactive'):
            with self.subTest(page=name):
                legend = load(name).find('details', 'legend')
                self.assertEqual(legend.find('summary').text(), 'What do the rank images mean?')
                self.assertNotIn('open', legend.attrs)

    def test_the_open_tab_is_marked_current(self):
        for name, current in (('teams', 'Active 16'), ('teams-inactive', 'Inactive 6')):
            with self.subTest(page=name):
                self.assertEqual([a.text() for a in self.tabs(name) if a.attrs.get('aria-current') == 'page'], [current])


class TeamsActiveTest(unittest.TestCase):
    """The Active tab (teams): only teams with a match in the last 45 days."""

    def page(self) -> Node:
        return load('teams')

    def test_teams_without_a_recent_match_are_not_listed(self):
        names = list(team_rows(self.page()))
        self.assertEqual(len(names), 16)
        self.assertNotIn('Test User Team', names)
        self.assertNotIn('TS User Team', names)

    def test_ranks_close_up_without_them(self):
        self.assertEqual(team_rows(self.page())['Abbott, Dach and Marquardt'].find('td', 'col-rank').text(), '10')

    def test_a_shared_rank_repeats_its_number(self):
        # As the match page's places ("2nd" twice): "=6" is a sports habit many
        # do not know, and in small type it reads as a minus (the user, 2026-12-15).
        rows = team_rows(self.page())
        for name in ('Draw Team A', 'Draw Team B', 'Fun Team A', 'Fun Team B'):
            with self.subTest(team=name):
                self.assertEqual(rows[name].find('td', 'col-rank').text(), '6')
        self.assertNotIn('tied', self.page().find('main').find('table', 'standings').text())

    def test_lede_says_who_is_active_and_where_the_others_are(self):
        lede = self.page().find('p', 'tab-lede')
        self.assertTrue(lede.text().startswith('Teams that played in the last 45 days, or were founded in them: 16 ranked by rating. '
                                               'Teams that stopped playing are under Inactive, with their matches and last rating.'))
        self.assertEqual(lede.find('a').attrs['href'], 'teams-inactive.html')

    def test_lede_explains_activity_where_its_column_shows(self):
        sentence = self.page().find('p', 'tab-lede').find('span', 'wide-only')
        self.assertEqual(sentence.text(), 'Activity counts the match minutes of the last 45 days, divided by 15: '
                                          'one 30-minute match makes 2.00.')

    def test_columns_include_the_last_match(self):
        heads = [th.text() for th in self.page().find('main').find('table', 'standings').find('thead').find_all('th')]
        self.assertEqual(heads, ['#', 'Team', 'Rating', 'Activity', 'Last match', 'Members'])

    def test_last_match_with_its_age(self):
        rows = team_rows(self.page())
        self.assertEqual(rows['Treutel-Olson'].find('td', 'col-date').text(), '27 Sep 2 h ago')
        self.assertEqual(rows['Win Team A'].find('td', 'col-date').text(), '12 Sep 15 days ago')

    def test_on_phones_the_last_match_moves_under_the_name(self):
        self.assertEqual(team_rows(self.page())['Treutel-Olson'].find(cls='row-meta').text(), '8 members · last match 27 Sep')

    def test_every_active_team_played_in_the_last_45_days(self):
        now = build.parse_iso(build.d.NOW_ISO)
        for name in team_rows(self.page()):
            with self.subTest(team=name):
                self.assertLessEqual((now - build.parse_iso(build.d.LAST_MATCH[name])).days, 45)

    def test_the_team_page_names_the_same_last_match(self):
        self.assertEqual(build.d.TEAM_PAGE['last_match'][1], build.d.LAST_MATCH['Treutel-Olson'])

    def test_no_separate_link_to_deactivated_teams(self):
        self.assertNotIn('Show deactivated teams', self.page().find('main').text())


class TeamsInactiveTest(unittest.TestCase):
    """The Inactive tab (teams-inactive): teams without a match in the last
    45 days, most recent match first, never played last. None of them is
    ranked. Deactivated teams are not here (the user, 2026-10-25): a link
    leads to their own list."""

    def page(self) -> Node:
        return load('teams-inactive')

    def rows(self) -> dict[str, Node]:
        return team_rows(self.page())

    def test_title_is_teams(self):
        self.assertEqual(self.page().find('h1').text(), 'Teams')

    def test_lede_says_what_inactive_means(self):
        self.assertEqual(self.page().find('p', 'tab-lede').text(),
                         'No match in the last 45 days, most recent first. They keep their pages, their matches and their last rating, '
                         'but are not ranked; a match makes them active again.')

    def test_columns_have_no_rank_and_no_status(self):
        heads = [th.text() for th in self.page().find('main').find('table', 'standings').find('thead').find_all('th')]
        self.assertEqual(heads, ['Team', 'Last rating', 'Last match', 'Members'])

    def test_most_recent_match_first_never_played_last(self):
        self.assertEqual(list(self.rows()), ['Haag and Sons', 'Bogan Group', 'Mraz-Kuhic', 'Nikolaus-Wehner',
                                             'Test User Team', 'TS User Team'])

    def test_no_deactivated_team_is_listed(self):
        self.assertNotIn('Night Shift', self.rows())
        self.assertNotIn('Deactivated', self.page().find('main').find('table').text())

    def test_a_link_leads_to_the_deactivated_teams(self):
        link = self.page().find(cls='page-foot').find('a')
        self.assertEqual((link.text(), link.attrs['href']), ('Deactivated teams (1)', 'teams-deactivated.html'))

    def test_last_match_with_its_age(self):
        self.assertEqual(self.rows()['Haag and Sons'].find('td', 'col-date').text(), '21 Jun 2025 1 year ago')

    def test_a_team_that_never_played_says_when_it_was_founded(self):
        self.assertEqual(self.rows()['Test User Team'].find('td', 'col-date').text(), 'none · founded 16 Oct 2024')

    def test_one_member_is_singular(self):
        self.assertEqual(self.rows()['Nikolaus-Wehner'].find(cls='row-meta').text(), 'last match 9 Mar 2021 · 1 member')

    def test_on_phones_the_facts_move_under_the_name_without_repeating_the_tab(self):
        self.assertEqual(self.rows()['Haag and Sons'].find(cls='row-meta').text(), 'last match 21 Jun 2025 · 6 members')
        self.assertEqual(self.rows()['Test User Team'].find(cls='row-meta').text(), 'no match yet · 6 members')


class TeamsDeactivatedTest(unittest.TestCase):
    """Deactivated teams in a list of their own (teams-deactivated), reached
    from a link under the Inactive tab (the user, 2026-10-25)."""

    def page(self) -> Node:
        return load('teams-deactivated')

    def rows(self) -> dict[str, Node]:
        return team_rows(self.page())

    def test_breadcrumb_leads_back_to_the_teams(self):
        crumbs = self.page().find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Teams', 'Deactivated teams'])
        self.assertEqual([a.attrs['href'] for a in crumbs.find_all('a')], ['teams.html'])

    def test_title(self):
        self.assertEqual(self.page().find('h1').text(), 'Deactivated teams')

    def test_lede_says_what_deactivated_means(self):
        self.assertEqual(self.page().find(cls='page-head__lede').text(),
                         'They have no members and are not ranked. Their pages, matches and ratings stay. '
                         'Only an admin can reactivate a team, from its page, with a new captain.')

    def test_an_admin_links_to_contact(self):
        link = self.page().find(cls='page-head__lede').find('a')
        self.assertEqual((link.text(), link.attrs['href']), ('an admin', '#contact'))

    def test_columns(self):
        heads = [th.text() for th in self.page().find('main').find('table', 'standings').find('thead').find_all('th')]
        self.assertEqual(heads, ['Team', 'Last rating', 'Last match', 'Deactivated'])

    def test_only_deactivated_teams_are_listed(self):
        self.assertEqual(list(self.rows()), ['Night Shift'])

    def test_a_team_leads_to_its_page(self):
        self.assertEqual(self.rows()['Night Shift'].find(cls='team-cell__name').attrs['href'], 'team-deactivated.html')

    def test_says_when_it_was_deactivated(self):
        self.assertEqual(cells(self.rows()['Night Shift'])[-1].text(), '3 Aug')

    def test_shows_the_rating_of_its_page(self):
        own = load('team-deactivated').find(cls='team-head__meta').find(cls='rating__num').text()
        self.assertEqual(self.rows()['Night Shift'].find(cls='rating__num').text(), own)

    def test_on_phones_the_facts_move_under_the_name(self):
        self.assertEqual(self.rows()['Night Shift'].find(cls='row-meta').text(), 'deactivated 3 Aug · last match 12 Jul')


class PlayerTest(unittest.TestCase):
    """Another player's page (player), seen by Løkke: the head in a card
    with the facts, as on the website, plus the local time and the last
    login from the daylight-data-2 proposal (the user, 2026-10-25)."""

    def page(self) -> Node:
        return load('player')

    def card(self) -> Node:
        return self.page().find('main').find(cls='card')

    def facts(self) -> dict[str, str]:
        items = self.card().find('dl', 'datalist').find_all('div', 'datalist__item')
        return {i.find('dt').text(): i.find('dd').text() for i in items}

    def test_breadcrumb_leads_back_to_the_players(self):
        crumbs = self.page().find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Players', 'player'])
        self.assertEqual([a.attrs['href'] for a in crumbs.find_all('a')], ['players.html'])

    def test_header_shows_another_player(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'Løkke')

    def test_the_head_is_in_the_card_with_the_facts(self):
        self.assertIsNotNone(self.card().find('h1'))
        self.assertIsNotNone(self.card().find('dl', 'datalist'))

    def test_the_title_is_the_callsign_with_the_flag(self):
        title = self.card().find('h1')
        self.assertEqual(title.text(), 'player')
        flag = title.find('img', 'flag')
        # The country, not "Germany flag" (FlagTest, 2026-11-05).
        self.assertEqual((flag.attrs.get('src'), flag.attrs.get('alt')), ('../img/flags/de.svg', 'Germany'))

    def test_send_message_stays_the_main_action(self):
        actions = self.card().find(cls='page-head__actions')
        self.assertIn('btn--primary', actions.find(cls='btn').classes)
        self.assertEqual(actions.find(cls='btn').text(), 'Send message')

    def test_who_may_invite_sees_invite_to_team_also_for_a_player_on_a_team(self):
        # Løkke (Leffler-Stark) on the page of player (Treutel-Olson): anyone may be invited (the user, 2026-10-31).
        actions = self.card().find(cls='page-head__actions').find_all(cls='btn')
        self.assertEqual([(a.text(), a.attrs['href']) for a in actions],
                         [('Send message', 'message-compose.html'), ('Invite to team', 'player-invite-on-team.html')])
        self.assertIn('btn--secondary', actions[1].classes)

    def test_a_teammate_sees_no_invite(self):
        # candido.herzog captains Treutel-Olson, where player already is.
        _, doc = build.page_player(build.load_system('daylight'), filename='player-teammate.html', viewer='teammate')
        actions = parse(doc).find(cls='page-head__actions').find_all(cls='btn')
        self.assertEqual([a.text() for a in actions], ['Send message'])

    def test_the_facts_are_the_websites_with_rating_last_seen_and_joined(self):
        # "Time zone", "Last seen" and "Joined" after it (the user, 2026-10-29).
        self.assertEqual(list(self.facts()), ['Team', 'Rating', 'Activity (last 45 days)', 'Matches played', 'Country',
                                              'Time zone', 'Last seen', 'Joined', 'Description'])

    def test_rating_is_the_one_on_the_roster_with_its_rank_image(self):
        own = next(r[2] for r in build.d.TEAM_ROSTER if r[0] == 'player')
        item = next(i for i in self.card().find('dl', 'datalist').find_all('div', 'datalist__item') if i.find('dt').text() == 'Rating')
        self.assertEqual(item.find('dd').text(), str(own))
        self.assertEqual(item.find(cls='rank').attrs.get('data-rank'), '1100')

    def test_team_leads_to_its_page(self):
        link = self.card().find('dl').find('a')
        self.assertEqual((link.text(), link.attrs['href']), ('Treutel-Olson', 'team.html'))

    def test_activity_and_matches(self):
        self.assertEqual((self.facts()['Activity (last 45 days)'], self.facts()['Matches played']), ('5.33', '3'))

    def test_country(self):
        self.assertEqual(self.facts()['Country'], 'Germany')

    def test_time_zone_says_the_time_there_now(self):
        # Zones as the time zone field lists them (the user, 2026-12-16).
        self.assertEqual(self.facts()['Time zone'], 'Europe / Berlin · 22:00 UTC+2 for them now')

    def test_last_seen_as_in_the_player_list(self):
        self.assertEqual(self.facts()['Last seen'], 'just now')

    def test_joined_as_in_the_player_list(self):
        self.assertEqual(self.facts()['Joined'], 'Sep 2026')

    def stats(self) -> Node:
        return by_id(self.page(), 'player-stats-title').parent.parent

    def test_statistics_follow_the_card(self):
        self.assertEqual(by_id(self.page(), 'player-stats-title').text(), 'Statistics')
        self.assertIsNone(self.card().find(cls='record'))

    def test_statistics_count_the_official_matches(self):
        items = self.stats().find('dl', 'stats').find_all('div', 'stats__item')
        numbers = [i.find(cls='stats__count').text() if i.find(cls='stats__count') else i.find('dd').text() for i in items]
        self.assertEqual(numbers, ['1', '0', '1', '2'])

    def test_statistics_name_the_match_that_does_not_count(self):
        self.assertEqual(self.stats().find(cls='stats__note').text(),
                         'Official matches with two sides, the ones that move the rating. Not counted: 27 Sep, 3 teams.')

    def test_the_team_page_counts_league_teams_only(self):
        self.assertIn('Official matches between two league teams, the ones that move the rating.', parse(build.record_block(2, 0, 1)).find(cls='stats__note').text())

    def test_official_and_not_counted_make_the_matches_played(self):
        pl = build.d.PLAYER_PAGE
        self.assertEqual(pl['won'] + pl['drawn'] + pl['lost'] + 1, pl['matches'])

    def matches(self) -> Node:
        return by_id(self.page(), 'player-matches-title').parent.parent

    def match_rows(self) -> dict[str, Node]:
        return {r.attrs['data-match']: r for r in self.matches().find('tbody').find_all('tr')}

    def test_recent_matches_count_the_matches_played(self):
        self.assertEqual(by_id(self.page(), 'player-matches-title').text(), f'Recent matches ({build.d.PLAYER_PAGE["matches"]})')
        self.assertEqual(len(self.match_rows()), build.d.PLAYER_PAGE['matches'])

    def test_recent_matches_say_whose_they_are(self):
        self.assertEqual(self.matches().find('p', 'section-lede').text(), 'Matches with player in the line-up.')

    def test_recent_matches_newest_entry_first(self):
        self.assertEqual(list(self.match_rows()), ['21', '20', '7'])

    def test_the_rating_column_is_the_players_own(self):
        heads = [th.text() for th in self.matches().find('thead').find_all('th')]
        self.assertEqual(heads, ['No.', 'Played', 'Match', 'Their rating', 'Entered'])
        self.assertIn('+12', self.match_rows()['20'].find('td', 'col-change').text())
        self.assertIn('−20', self.match_rows()['7'].find('td', 'col-change').text())
        self.assertEqual(self.match_rows()['21'].find('td', 'col-change').text(), 'not rated')

    def test_their_rating_says_the_rating_after_the_match(self):
        rows = self.match_rows()
        self.assertTrue(rows['20'].find('td', 'col-change').text().endswith('+12 to 1192'), rows['20'].find('td', 'col-change').text())
        self.assertTrue(rows['7'].find('td', 'col-change').text().endswith('−20 to 1180'), rows['7'].find('td', 'col-change').text())

    def test_on_phones_the_rating_after_moves_under_the_result_too(self):
        self.assertIn('+12 to 1192 · entered', self.match_rows()['20'].find(cls='mt__meta').text())

    def test_each_match_says_which_team_they_played_for(self):
        texts = {k: r.find('th', 'mt__match').find_all('span')[0].parent.text() for k, r in self.match_rows().items()}
        self.assertTrue(texts['20'].startswith('Won 5:3 for Treutel-Olson against Leffler-Stark'), texts['20'])
        self.assertTrue(texts['7'].startswith('Lost 2:3 for Treutel-Olson against Corwin Ltd'), texts['7'])
        self.assertTrue(texts['21'].startswith('1st of 3 for Treutel-Olson, with Corwin Ltd and Leffler-Stark'), texts['21'])

    def test_the_list_fits_the_statistics(self):
        pl = build.d.PLAYER_PAGE
        outcomes = [build.team_outcome(m) for m in build.d.TEAM_HISTORY if m['id'] in pl['changes'] and pl['changes'][m['id']] is not None]
        self.assertEqual((outcomes.count('won'), outcomes.count('drawn'), outcomes.count('lost')), (pl['won'], pl['drawn'], pl['lost']))

    def rating(self) -> Node:
        return by_id(self.page(), 'player-rating-title').parent.parent

    def test_rating_says_how_a_players_rating_moves(self):
        self.assertEqual(by_id(self.page(), 'player-rating-title').text(), 'Rating')
        self.assertEqual(self.rating().find('p', 'section-lede').text(),
                         'A player’s rating moves only in rated matches with them in the line-up, against the other '
                         'side’s average player rating. It starts at 1200, like a team’s.')

    def test_the_rating_line_runs_from_the_start_to_now(self):
        self.assertEqual(self.rating().find(cls='rline__summary').text(),
                         'From 1200 at the start to 1192 now (−8) over 2 rated matches; the lowest was 1180.')

    def test_now_is_the_rating_on_the_roster(self):
        own = next(r[2] for r in build.d.TEAM_ROSTER if r[0] == 'player')
        self.assertIn(f'to {own} now', self.rating().find(cls='rline__summary').text())

    def test_no_folded_list_repeats_the_recent_matches(self):
        self.assertIsNone(self.rating().find('details'))

    def test_description_is_their_own_text(self):
        self.assertEqual(self.facts()['Description'], 'New to league play, on public servers since 2019. Usually around in the '
                                                      'evening, UTC+2. Happy to fill in for practice matches.')

    def test_three_matches_need_no_pages(self):
        self.assertIsNone(self.matches().find('nav', 'pagination'))


class PlayerManyMatchesTest(unittest.TestCase):
    """A player with 14 matches (player-many-matches: candido.herzog, in 14 of
    Treutel-Olson's 15): pages of 10, as on the team page (the user,
    2026-10-31)."""

    def page(self) -> Node:
        return load('player-many-matches')

    def matches(self) -> Node:
        return by_id(self.page(), 'player-matches-title').parent.parent

    def rows(self) -> list[str]:
        return [r.attrs['data-match'] for r in self.matches().find('tbody').find_all('tr')]

    def test_title_is_the_players_name(self):
        self.assertEqual(self.page().find('main').find('h1').text(), 'candido.herzog')

    def test_the_heading_counts_all_fourteen(self):
        self.assertEqual(by_id(self.page(), 'player-matches-title').text(), 'Recent matches (14)')

    def test_the_first_page_shows_ten_newest_entry_first(self):
        self.assertEqual(self.rows(), ['21', '20', '15', '12', '11', '10', '9', '8', '7', '5'])

    def test_page_links_as_on_the_team_page(self):
        nav = self.matches().find('nav', 'pagination')
        self.assertEqual(nav.attrs.get('aria-label'), 'Pages of matches')
        self.assertEqual(nav.find(cls='pagination__status').text(), 'Matches 1 to 10 of 14')
        # The wide screens' row; phones have their own (PagerLineTest).
        wide = [a for li in nav.find_all('li') if 'pagination__item--narrow' not in li.classes for a in li.find_all('a')]
        self.assertEqual([(a.text(), a.attrs['href']) for a in wide],
                         [('1', '?sort=no-desc&page=1'), ('2', '?sort=no-desc&page=2'), ('Next', '?sort=no-desc&page=2')])
        self.assertEqual(nav.find('a', 'pagination__link').attrs.get('aria-current'), 'page')
        self.assertEqual(nav.find(cls='is-disabled').text(), 'Previous')

    def test_matches_played_and_the_statistics_add_up(self):
        pl = build.d.PLAYER_MANY_MATCHES
        self.assertEqual(len(pl['changes']), 14)
        self.assertEqual((pl['matches'], pl['won'] + pl['drawn'] + pl['lost'] + 1), (14, 14))
        outcomes = [build.team_outcome(m) for m in build.d.TEAM_HISTORY if pl['changes'].get(m['id']) is not None]
        self.assertEqual((outcomes.count('won'), outcomes.count('drawn'), outcomes.count('lost')), (pl['won'], pl['drawn'], pl['lost']))

    def test_the_rating_ends_at_the_roster_and_fits_the_match_page(self):
        own = next(r[2] for r in build.d.TEAM_ROSTER if r[0] == 'candido.herzog')
        summary = by_id(self.page(), 'player-rating-title').parent.parent.find(cls='rline__summary').text()
        self.assertEqual(summary, f'From 1200 at the start to {own} now (+40) over 13 rated matches; the lowest was 1174.')
        before, after = next(p[1:] for p in build.d.MATCH['sides'][0]['players'] if p[0] == 'candido.herzog')
        self.assertEqual(build.d.PLAYER_MANY_MATCHES['changes'][build.d.MATCH['id']], after - before)



def parse(html: str) -> Node:
    parser = TreeBuilder()
    parser.feed(html)
    return parser.root


class RatingLineTest(unittest.TestCase):
    """The rating line after five players and six blind testers misread or
    doubted today's labels (the user, 2026-10-26): "1200 / start" left of
    where the line begins, only the change and "now" on the right, a dashed
    base line, no dates under the ends, the span of matches in the note."""

    def team_line(self) -> Node:
        return load('team').find(cls='team-rating').find('figure', 'rline')

    def plots(self, line: Node) -> list[Node]:
        return line.find_all('div', 'rline__plot')

    def texts(self, svg: Node) -> list[Node]:
        return svg.find_all('text')

    def test_start_label_stands_left_of_where_the_line_begins(self):
        for plot in self.plots(self.team_line()):
            with self.subTest(plot=plot.classes[-1]):
                svg = plot.find('svg')
                starts = [t for t in self.texts(svg) if 'rline__label--start' in t.classes]
                self.assertEqual([t.text() for t in starts], ['1200', 'start'])
                begin = float(svg.find('polyline').attrs['points'].split()[0].split(',')[0])
                for t in starts:
                    self.assertEqual(t.attrs.get('text-anchor'), 'end')
                    self.assertLess(float(t.attrs['x']), begin)

    def test_the_right_strip_holds_only_now(self):
        for plot in self.plots(self.team_line()):
            with self.subTest(plot=plot.classes[-1]):
                svg = plot.find('svg')
                right = float(svg.find('line', 'rline__base').attrs['x2'])
                self.assertEqual([t.text() for t in self.texts(svg) if float(t.attrs['x']) > right], ['1260 now'])

    def test_the_change_since_the_start_stands_in_the_sentence_only(self):
        # Five of six blind testers read "↑ +31" beside the last point as the last match's change.
        for name in ('home', 'team', 'player', 'team-deactivated'):
            with self.subTest(page=name):
                line = load(name).find('figure', 'rline')
                self.assertEqual([t for t in line.find_all('text') if 'rline__label--diff' in t.classes], [])
                self.assertRegex(line.find(cls='rline__summary').text(), r'now \([+−]\d+\)')

    def test_no_dates_under_the_line(self):
        for name in ('home', 'team', 'player', 'team-deactivated'):
            with self.subTest(page=name):
                self.assertIsNone(load(name).find('p', 'rline__dates'))

    def test_the_note_names_the_span_of_matches(self):
        for name, span, days in (('team', '2 Aug to 26 Sep', ['2026-08-02', '2026-09-26']),
                                 ('player', '23 Aug to 26 Sep', ['2026-08-23', '2026-09-26'])):
            with self.subTest(page=name):
                note = load(name).find('figure', 'rline').find(cls='rline__note')
                self.assertEqual(note.text(), f'one step per match, in played order, {span}')
                self.assertEqual([t.attrs['datetime'] for t in note.find_all('time')], days)

    def test_fourteen_matches_keep_their_dots_at_the_smallest_size(self):
        svg = next(p for p in self.plots(self.team_line()) if 'rline__plot--s240' in p.classes).find('svg')
        self.assertEqual(len(svg.find_all('circle', 'rline__dot')), 13)

    def test_dots_never_touch(self):
        svg = self.plots(self.team_line())[0].find('svg')
        radius = float(svg.find('circle', 'rline__dot').attrs['r'])
        outline = 1.5  # .rline__dot stroke-width in base.css
        self.assertLessEqual(2 * (radius + outline / 2), build.MIN_DOT_STEP)

    def dots(self, matches: int) -> int:
        """The dots of a zigzag line of that many matches at the widest size."""
        steps = [(f'{i % 28 + 1} Jan 2026', 1200 + (5 if i % 2 else -5)) for i in range(matches)]
        svg = parse(build.rating_line_svg(build.rating_line_geometry(1200, steps, 640, 230), 'test'))
        return len(svg.find_all('circle', 'rline__dot'))

    def test_twenty_five_matches_keep_their_dots(self):
        # A usual team keeps them (the user, 2026-11-05); the last point is "now".
        self.assertEqual(self.dots(25), 24)

    def test_above_twenty_five_matches_the_line_has_no_dots(self):
        # A longer line reads like a price chart (the user, 2026-11-05).
        self.assertEqual(self.dots(26), 0)

    def test_the_lowest_number_never_enters_the_left_room(self):
        steps = [('1 Jan 2026', 1195)] + [(f'{d} Jan 2026', 1200 + 5 * d) for d in range(2, 15)]
        g = build.rating_line_geometry(1200, steps, 240, 170)
        svg = parse(build.rating_line_svg(g, 'test'))
        low = next(t for t in svg.find_all('text') if 'rline__label--down' in t.classes and t.text() == '1195')
        x, anchor = float(low.attrs['x']), low.attrs.get('text-anchor')
        left = g['left']
        self.assertGreaterEqual(x - (build.LOW_LABEL_HALF if anchor == 'middle' else 0), left)

    def test_a_lowest_number_with_room_stays_centred_under_its_point(self):
        svg = load('player').find('figure', 'rline').find('svg')
        low = next(t for t in svg.find_all('text') if t.text() == '1180')
        dip = svg.find('circle', 'rline__dot')
        self.assertEqual((low.attrs.get('text-anchor'), low.attrs['x']), ('middle', dip.attrs['cx']))



class RatingLineTooltipTest(unittest.TestCase):
    """A tooltip per match step of the rating line (the user, 2026-10-26):
    one text per rated match in played order, in data-tips on the figure,
    opened by js/rline-tooltip.js; keyboard and screen reader users keep the
    sentence and the match list."""

    PAGES = ('home', 'team', 'player', 'team-deactivated')

    def tips(self, name: str) -> tuple[Node, list[str]]:
        import json
        figure = next(f for f in load(name).find_all('figure', 'rline') if f.find('svg'))
        return figure, json.loads(figure.attrs.get('data-tips', '[]'))

    def test_each_line_carries_one_text_per_rated_match(self):
        for name in self.PAGES:
            with self.subTest(page=name):
                figure, tips = self.tips(name)
                for svg in figure.find_all('svg'):
                    steps = len(svg.find('polyline').attrs['points'].split()) - 1
                    self.assertEqual(len(tips), steps)

    def test_a_team_text_says_match_result_change_and_rating_after(self):
        _, tips = self.tips('team')
        self.assertEqual(tips[0], '#1 · Lost 2:4 against Halvorson-Gulgowski · −12, now 1188')
        self.assertEqual(tips[-1], '#20 · Won 5:3 against Leffler-Stark · +14, now 1260')

    def test_a_player_text_names_the_team_they_played_for(self):
        _, tips = self.tips('player')
        self.assertEqual(tips, ['#7 · Lost 2:3 for Treutel-Olson against Corwin Ltd · −20, now 1180',
                                '#20 · Won 5:3 for Treutel-Olson against Leffler-Stark · +12, now 1192'])

    def test_the_texts_carry_no_dates(self):
        # Dates written on the server would show in UTC, not in the viewer's zone.
        _, tips = self.tips('team')
        self.assertFalse(any(month in tip for tip in tips for month in ('Aug', 'Sep')))

    def test_the_script_is_loaded_on_every_page(self):
        for name in self.PAGES:
            with self.subTest(page=name):
                srcs = [sc.attrs.get('src') for sc in load(name).find_all('script')]
                self.assertIn('../js/rline-tooltip.js', srcs)

    def test_a_wrong_number_of_texts_is_refused(self):
        steps = [('1 Sep 2026', 1210), ('2 Sep 2026', 1220)]
        with self.assertRaises(ValueError):
            build.rating_line_block(1200, steps, 'x', tips=['only one'])

    def test_the_home_line_keeps_its_link_to_the_whole_list(self):
        # Home lists only three matches; the rest of the texts are one link away.
        link = load('home').find(cls='your-team__more').find('a')
        self.assertEqual(link.text(), 'Treutel-Olson: team page')



class PlayerSelfTest(unittest.TestCase):
    """The own player page (player-self): the player page seen by "player"
    themself, with "You" and "Edit profile" as the daylight-data-2 proposal
    draws it (the user, 2026-10-26)."""

    def page(self) -> Node:
        return load('player-self')

    def card(self) -> Node:
        return self.page().find('main').find(cls='card')

    def test_header_shows_the_player_themself(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'player')

    def test_the_title_says_you(self):
        title = self.card().find('h1')
        self.assertEqual(title.find(cls='you-tag').text(), 'You')
        self.assertIsNotNone(title.find('img', 'flag'))

    def test_edit_profile_is_the_one_action(self):
        actions = self.card().find(cls='page-head__actions')
        self.assertEqual([b.text() for b in actions.find_all(cls='btn')], ['Edit profile'])
        self.assertIn('btn--primary', actions.find(cls='btn').classes)

    def test_another_players_page_says_no_you(self):
        self.assertIsNone(load('player').find('main').find(cls='you-tag'))

    def test_the_sections_are_those_of_another_players_page(self):
        other = [h.text() for h in load('player').find('main').find_all('h2')]
        self.assertEqual([h.text() for h in self.page().find('main').find_all('h2')], other)

    def test_the_facts_are_those_of_another_players_page(self):
        def facts(node: Node) -> list[str]:
            return [i.text() for i in node.find('main').find(cls='card').find_all('div', 'datalist__item')]
        self.assertEqual(facts(self.page()), facts(load('player')))



class PlayerAdminTest(unittest.TestCase):
    """A player's page seen by an admin (player-admin): the website's actions
    (Edit, Send message, Delete) and the admin comments in a box of their own,
    as the daylight-data-2 proposal draws it (the user, 2026-10-26)."""

    def page(self) -> Node:
        return load('player-admin')

    def comments(self) -> Node:
        return by_id(self.page(), 'player-admin-title').parent.parent

    def test_header_shows_the_admin(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'admin')

    def test_the_actions_are_the_websites(self):
        actions = self.page().find('main').find(cls='card').find(cls='page-head__actions')
        kinds = [(next(c for c in b.classes if c.startswith('btn--')), b.text()) for b in actions.find_all(cls='btn')]
        self.assertEqual(kinds, [('btn--primary', 'Edit'), ('btn--secondary', 'Send message'), ('btn--danger', 'Delete')])

    def test_delete_carries_the_bin(self):
        delete = self.page().find('main').find(cls='btn--danger')
        self.assertIsNotNone(delete.find('svg'))

    def test_admin_comments_are_a_box_of_their_own(self):
        self.assertEqual(by_id(self.page(), 'player-admin-title').text(), 'Admin comments')
        self.assertNotIn('Admin comments', [dt.text() for dt in self.page().find('main').find(cls='card').find_all('dt')])

    def test_admin_comments_say_who_sees_them(self):
        self.assertEqual(self.comments().find('p', 'section-lede').text(), 'Visible to admins only.')

    def test_admin_comments_hold_the_text(self):
        self.assertEqual(self.comments().find('p', 'pre-wrap').text(),
                         'Played as “pl4yer” until 12 Sep 2026; renamed on request. Same forum account.')

    def test_admin_comments_follow_the_card_before_the_statistics(self):
        heads = [h.text() for h in self.page().find('main').find_all('h2')]
        self.assertEqual(heads, ['Admin comments', 'Bans', 'Statistics', 'Recent matches (3)', 'Rating'])

    def test_no_one_else_sees_admin_comments(self):
        for name in ('player', 'player-self'):
            with self.subTest(page=name):
                self.assertIsNone(by_id(load(name), 'player-admin-title'))
                self.assertNotIn('pl4yer', load(name).find('main').text())


class BanPageTest(unittest.TestCase):
    """Banning a player from league matches as an admin (player-ban), lifting
    it (player-ban-lift), and asking for a second ban (player-ban-already):
    the pages of the website (the user, 2026-12-23)."""
    PAGES = {'player-ban': ('Ban player from league matches?', 'Ban', 'player-admin.html'),
             'player-ban-error': ('Ban player from league matches?', 'Ban', 'player-admin.html'),
             'player-ban-lift': ('Lift the ban of player?', 'Lift ban', 'player-ban-placed.html'),
             'player-ban-already': ('Ban player from league matches?', 'Ban', 'player-ban-placed.html')}
    REASON = 'Insulted players of the other team during and after a match.'

    def form(self, name: str = 'player-ban') -> Node:
        return load(name).find('section', 'confirm').find('form')

    def test_title_breadcrumb_and_cancel_lead_back_to_the_player(self):
        for name, (title, crumb, back) in self.PAGES.items():
            with self.subTest(page=name):
                page = load(name)
                crumbs = page.find('nav', 'breadcrumb')
                self.assertEqual(page.find('h1').text(), title)
                self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Players', 'player', crumb])
                self.assertEqual([a.attrs['href'] for a in crumbs.find_all('a')], ['players.html', back])
                self.assertEqual(links(page.find('main').find(cls='form-actions'))[-1], ('Cancel', back))
                self.assertEqual(page.find(cls='account__name').text(), 'admin')

    def test_what_happens_stands_above_the_form(self):
        self.assertEqual(load('player-ban').find('section', 'confirm').find('h2').text(), 'What happens')
        self.assertEqual([li.text() for li in load('player-ban').find('ul', 'confirm__list').find_all('li')], [
            'A game server of the league does not start a match with player in the line-up, and tells everyone there why.',
            'They stay on their team and can still log in.',
            'They get a private message from you with the reason and the end, and can answer it.',
            'The reason and the end are public, signed by the League Council: on their page while the ban runs, '
            'and in the list of bans until 12 months after it ends.'])

    def test_reason_first_then_how_long(self):
        self.assertEqual([c.attrs['id'] for c in self.form().find_all() if c.tag in ('input', 'textarea') and 'id' in c.attrs],
                         ['reason', 'length', 'last-day'])
        self.assertEqual(self.form().find('textarea').text(), self.REASON)

    def test_six_lengths_one_under_the_other_two_weeks_chosen(self):
        group = self.form().find('fieldset')
        self.assertEqual(group.find('legend').text(), 'How long')
        checks = group.find_all('label', 'check')
        self.assertEqual([l.text() for l in checks], ['1 week', '2 weeks', '1 month', '3 months', 'No end', 'Until a date'])
        self.assertEqual([l.text() for l in checks if 'checked' in l.find('input').attrs], ['2 weeks'])

    def test_last_day_belongs_to_the_group_and_is_not_marked_optional(self):
        group = self.form().find('fieldset')
        day = by_id(group, 'last-day')
        self.assertEqual((day.attrs['type'], day.attrs['min']), ('date', '2026-09-27'))
        self.assertNotIn('optional', group.text())
        self.assertEqual(by_id(group, day.attrs['aria-describedby']).text(),
                         'Only with “Until a date”. The ban ends when this day is over, in UTC. The other lengths count from now.')

    def test_a_sentence_says_when_the_ban_will_end(self):
        self.assertEqual(self.form().find('p', 'ban-end').text(), 'The ban ends Sun, 11 Oct 2026, 22:00 UTC+2.')
        self.assertIsNone(self.form('player-ban-error').find('p', 'ban-end'), 'no length, no sentence')

    def test_banning_is_red_and_lifting_is_not(self):
        kinds = {'player-ban': ('Ban player', 'btn--danger'), 'player-ban-lift': ('Lift ban', 'btn--primary')}
        for name, (label, kind) in kinds.items():
            button = submit_buttons(load(name))[0]
            self.assertEqual((button.label(), kind in button.classes), (label, True), name)

    def test_the_empty_form_names_both_problems(self):
        form = self.form('player-ban-error')
        self.assertEqual(links(form.find(cls='alert--error')), [('Reason: Give a reason.', '#reason'), ('How long: Choose how long.', '#length')])
        self.assertEqual([p.text() for p in form.find_all('p', 'field__error')], ['Give a reason.', 'Choose how long.'])

    def test_lifting_and_a_second_ban_say_which_ban_runs(self):
        line = f'player is banned from league matches until Sun, 11 Oct 2026, 22:00 UTC+2: “{self.REASON}”'
        for name, more in (('player-ban-lift', 'Once lifted, they can play league matches again right away. The ban stays in the list '
                                               'of bans for 12 months, marked “Lifted early”, and in their history with your name.'),
                           ('player-ban-already', 'A player has one ban at a time. To change it, lift it and ban them again.')):
            box = load(name).find('section', 'confirm')
            self.assertEqual([p.text() for p in box.find_all('p')][:2], [line, more], name)

    def test_a_second_ban_offers_to_lift_the_first(self):
        actions = load('player-ban-already').find('section', 'confirm').find(cls='form-actions')
        self.assertEqual(links(actions), [('Lift ban', 'player-ban-lift.html'), ('Cancel', 'player-ban-placed.html')])


class BannedPlayerTest(unittest.TestCase):
    """The page of a banned player: the notice for everyone, the way to answer
    for the player alone, the history for admins (the user, 2026-12-23)."""

    def notice(self, name: str) -> list[str]:
        return [p.text() for p in load(name).find('main').find(cls='alert--warning').find_all('p')]

    def test_everyone_reads_until_when_and_why(self):
        for name in ('player-banned', 'player-ban-placed'):
            self.assertEqual(self.notice(name), ['player is banned from league matches until Sun, 11 Oct 2026, 22:00 UTC+2',
                                                 BanPageTest.REASON, 'Banned by the League Council. All bans'], name)

    def test_only_the_player_reads_about_the_message(self):
        self.assertEqual(self.notice('player-banned-self')[3:], ['You can answer the message about your ban.'])

    def test_the_notice_stands_above_the_card_and_leads_to_the_list(self):
        main = load('player-banned').find('main')
        blocks = [c.classes for c in main.children if isinstance(c, Node)]
        self.assertLess(next(i for i, c in enumerate(blocks) if 'alert--warning' in c), next(i for i, c in enumerate(blocks) if 'player-card' in c))
        self.assertEqual(links(main.find(cls='alert--warning')), [('All bans', 'bans.html')])

    def test_the_admin_reads_that_it_went_through(self):
        done = {'player-ban-placed': ['The ban is in place', 'We sent player a private message from you with the reason and the end.'],
                'player-ban-lifted': ['The ban is lifted', 'player can play league matches again.']}
        for name, words in done.items():
            box = load(name).find('main').find(cls='alert--success')
            self.assertEqual((box.attrs.get('role'), [p.text() for p in box.find_all('p')]), ('status', words), name)
        self.assertIsNone(load('player-ban-lifted').find('main').find(cls='alert--warning'), 'no notice once it is lifted')

    def history(self, name: str) -> Node | None:
        head = by_id(load(name), 'player-bans-title')
        return head and head.parent.parent

    def test_the_history_offers_what_can_be_done_now(self):
        for name, way in (('player-admin', ('Ban player', 'player-ban.html')), ('player-ban-lifted', ('Ban player', 'player-ban.html')),
                          ('player-ban-placed', ('Lift ban', 'player-ban-lift.html'))):
            buttons = [(b.text(), b.attrs['href']) for b in self.history(name).find_all(cls='btn')]
            self.assertEqual(buttons, [way], name)

    def test_the_history_names_the_admins(self):
        self.assertEqual([p.text() for p in self.history('player-ban-placed').find('li').find_all('p')][:3], [
            'Running until Sun, 11 Oct 2026, 22:00 UTC+2', BanPageTest.REASON, 'Banned by admin on 27 Sep'])
        self.assertEqual([p.text() for p in self.history('player-ban-lifted').find('li').find_all('p')], [
            'Lifted early until Sun, 11 Oct 2026, 22:00 UTC+2; lifted on 27 Sep', BanPageTest.REASON,
            'Banned by admin on 27 Sep; lifted by admin'])

    def test_only_admins_see_the_history(self):
        for name in ('player', 'player-self', 'player-banned', 'player-banned-self'):
            self.assertIsNone(self.history(name), name)


class BanListTest(unittest.TestCase):
    """The list of bans (bans): like the news, each with its state in words,
    then the old website's announcements (the user, 2026-12-23)."""

    def entries(self) -> list[Node]:
        return load('bans').find('main').find_all('article')

    def test_title_and_what_it_lists(self):
        for name in ('bans', 'bans-none'):
            head = load(name).find('header', 'page-head')
            self.assertEqual((head.find('h1').text(), head.find('p').text()),
                             ('Bans', 'Who is banned from league matches, and why. A ban stays here until 12 months after it ends.'), name)

    def test_every_state_is_a_word(self):
        self.assertEqual([a.find(cls='tag').text() for a in self.entries() if a.find(cls='tag')], ['Running', 'Running', 'Lifted early', 'Ended'])

    def test_the_line_below_says_since_when_who_and_how_it_ends(self):
        self.assertEqual([a.find(cls='news-item__meta').text() for a in self.entries()], [
            '27 Sep · by the League Council · until Sun, 11 Oct 2026, 22:00 UTC+2',
            '12 Aug · by the League Council · without an end',
            '3 Jun · by the League Council · lifted early on 12 Jun',
            '2 Mar · by the League Council · ended on 9 Mar',
            '14 Jun 2019 · by the League Council · from the old league website'])

    def test_the_banned_player_is_a_link_an_old_announcement_is_not(self):
        self.assertEqual(links(self.entries()[0].find('h2')), [('player', 'player-banned.html')])
        self.assertEqual(links(self.entries()[-1].find('h2')), [])

    def test_nobody_banned_is_a_sentence(self):
        main = load('bans-none').find('main')
        self.assertEqual(main.find_all('article'), [])
        self.assertEqual(main.find(cls='empty').text(), 'Nobody is banned, and no ban ended in the last 12 months.')


class PlayerEditTest(unittest.TestCase):
    """Editing the own profile (player-edit): the sections, hints and
    "optional" of the daylight-data-2 proposal, plus the website's way to
    remove the picture (the user, 2026-10-26)."""

    def page(self) -> Node:
        return load('player-edit')

    def form(self) -> Node:
        return self.page().find('form', 'profile-form')

    def hint(self, control: Node) -> str:
        return by_id(self.page(), control.attrs['aria-describedby']).text()

    def label(self, control: Node) -> str:
        return next(l for l in self.form().find_all('label') if l.attrs.get('for') == control.attrs['id']).text()

    def test_breadcrumb_leads_back_through_the_own_page(self):
        crumbs = self.page().find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Players', 'player', 'Edit'])
        self.assertEqual([a.attrs['href'] for a in crumbs.find_all('a')], ['players.html', 'player-self.html'])

    def test_title_speaks_to_the_player(self):
        self.assertEqual(self.page().find('h1').text(), 'Edit your profile')

    def test_header_shows_the_player_themself(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'player')

    def test_the_form_has_three_sections(self):
        self.assertEqual([l.text() for l in self.form().find_all('legend')], ['Where you are', 'Picture', 'About you'])

    def test_country_is_optional_and_says_where_it_shows(self):
        country = by_id(self.page(), 'country')
        self.assertEqual(self.label(country), 'Country optional')
        self.assertEqual([o.text() for o in country.find_all('option') if 'selected' in o.attrs], ['Germany'])
        self.assertEqual(country.find('option').attrs.get('value'), '')
        self.assertEqual(self.hint(country), 'Shown with its flag on your profile, in your team’s roster, and in the player list.')

    def test_time_zone_is_optional_and_says_what_others_see(self):
        zone = by_id(self.page(), 'timezone')
        self.assertEqual(self.label(zone), 'Time zone optional')
        selected = [o for o in zone.find_all('option') if 'selected' in o.attrs]
        self.assertEqual([(o.attrs.get('value'), o.text()) for o in selected], [('Europe/Berlin', 'Europe / Berlin')])
        self.assertEqual(zone.find('option').attrs.get('value'), '')
        self.assertEqual(self.hint(zone), 'Others see your local time on your profile, so they know when to write to you.')

    def test_picture_shows_the_current_one(self):
        field = self.form().find(cls='picture-field')
        self.assertEqual(field.find('img').attrs['src'], '../img/demo/player.png')
        self.assertEqual(field.find('p').text(), 'The current picture. Without one, your initial stands in.')
        self.assertTrue((build.TOOLS / 'demo' / 'player.png').is_file())

    def test_picture_may_be_replaced(self):
        upload = by_id(self.page(), 'avatar')
        self.assertEqual((upload.attrs.get('type'), upload.attrs.get('accept')), ('file', 'image/jpeg,image/png,image/webp'))
        self.assertEqual(self.label(upload), 'Replace the picture optional')
        self.assertEqual(self.hint(upload), 'JPEG, PNG or WEBP, up to 2 MB. Square pictures fit best.')

    def test_picture_may_be_removed(self):
        check = self.form().find('label', 'check')
        self.assertEqual(check.text(), 'Remove the current picture')
        self.assertEqual((check.find('input').attrs.get('type'), check.find('input').attrs.get('name')), ('checkbox', 'removeAvatar'))

    def test_profile_text_is_optional_plain_text(self):
        text = by_id(self.page(), 'description')
        self.assertEqual(text.tag, 'textarea')
        self.assertEqual(text.text(), build.d.PLAYER_PAGE['description'])
        self.assertEqual(self.label(text), 'Profile text optional')
        self.assertEqual(self.hint(text), 'Plain text, shown as you type it. What you play, when you are around, what you are looking for.')

    def test_save_is_the_main_action_and_cancel_a_link(self):
        actions = self.form().find(cls='form-actions')
        self.assertEqual([(b.tag, b.label()) for b in actions.find_all(cls='btn')], [('button', 'Save'), ('a', 'Cancel')])
        self.assertIn('btn--primary', actions.find('button').classes)
        self.assertEqual(actions.find('a').attrs['href'], 'player-self.html')

    def test_the_player_cannot_change_their_name(self):
        # Only an admin renames, to fix an inappropriate name (the user, 2026-10-26).
        self.assertIsNone(by_id(self.page(), 'username'))
        self.assertNotIn('username', self.form().text().lower())

    def test_edit_profile_on_the_own_page_leads_here(self):
        actions = load('player-self').find('main').find(cls='page-head__actions')
        self.assertEqual(actions.find(cls='btn').attrs['href'], 'player-edit.html')

    def test_the_roster_shows_the_new_picture(self):
        cell = next(n.parent.parent.parent for n in load('team').find('main').find_all(cls='player-cell__name')
                    if n.text() == 'player')
        self.assertEqual(cell.find('img', 'avatar').attrs['src'], '../img/demo/player.png')


class EmailNotificationsTest(unittest.TestCase):
    """E-mail about unread private messages (the user, 2026-12-13): a page of
    its own behind the account menu. Each state says in words whether it is
    on; one orange action at most, none while only the mailbox can help."""

    def state(self, name: str) -> str:
        return load(name).find('p', 'form-state').text()

    def buttons(self, name: str) -> list[tuple[str, bool]]:
        main = load(name).find('main')
        return [(b.find(cls='btn__label').text() if b.find(cls='btn__label') else b.text(), 'btn--primary' in b.attrs['class'].split())
                for b in main.find_all(cls='btn')]

    def test_every_state_says_whether_it_is_on(self):
        self.assertTrue(self.state('email-notifications-start').startswith('Off.'))
        self.assertTrue(self.state('email-notifications').startswith('On.'))
        self.assertTrue(self.state('email-notifications-off').startswith('Off.'))
        self.assertEqual(load('email-notifications-sent').find('main').find(cls='alert__title').text(), 'Not on yet: confirm your address')

    def test_the_three_kinds_say_what_they_mean(self):
        for name in ('email-notifications-start', 'email-notifications', 'email-notifications-off'):
            options = load(name).find('main').find_all('label', 'form-option')
            self.assertEqual([o.find(cls='form-option__title').text() for o in options],
                             ['Messages to you', 'Messages to your team', 'Automatic messages'])
            self.assertTrue(all(o.find(cls='form-option__text').text() for o in options))

    def test_the_buttons_of_each_state(self):
        self.assertEqual(self.buttons('email-notifications-start'), [('Send confirmation link', True)])
        self.assertEqual(self.buttons('email-notifications-sent'),
                         [('Send the link again', False), ('Change address', False), ('Remove address', False)])
        self.assertEqual(self.buttons('email-notifications'), [('Save', True), ('Turn off e-mails', False)])
        self.assertEqual(self.buttons('email-notifications-off'), [('Turn on e-mails', True), ('Remove address', False)])

    def test_the_address_field_says_who_sees_it(self):
        page = load('email-notifications-start')
        field = by_id(page, 'email')
        self.assertEqual((field.attrs['type'], field.attrs['autocomplete']), ('email', 'email'))
        self.assertEqual(by_id(page, field.attrs['aria-describedby']).text(),
                         'Only used for these e-mails. Other players and admins cannot see it.')


class PlayerEditAdminTest(unittest.TestCase):
    """Editing a player as an admin (player-edit-admin): the player's own
    form with a section "Admin" on top: username, account status, admin
    comments; the username hint as on the website (the user, 2026-10-26)."""

    def page(self) -> Node:
        return load('player-edit-admin')

    def form(self) -> Node:
        return self.page().find('form', 'profile-form')

    def admin(self) -> Node:
        return self.form().find('fieldset')

    def hint(self, control: Node) -> str:
        return by_id(self.page(), control.attrs['aria-describedby']).text()

    def label(self, control: Node) -> str:
        return next(l for l in self.form().find_all('label') if l.attrs.get('for') == control.attrs['id']).text()

    def test_header_shows_the_admin(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'admin')

    def test_breadcrumb_leads_back_to_the_admins_view(self):
        crumbs = self.page().find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Players', 'player', 'Edit'])
        self.assertEqual([a.attrs['href'] for a in crumbs.find_all('a')], ['players.html', 'player-admin.html'])

    def test_title_names_the_task(self):
        self.assertEqual(self.page().find('h1').text(), 'Edit player')

    def test_admin_comes_first_then_the_players_sections(self):
        self.assertEqual([l.text() for l in self.form().find_all('legend')], ['Admin', 'Where you are', 'Picture', 'About you'])

    def test_admin_section_says_who_sees_it(self):
        self.assertEqual(self.admin().find('p', 'section-lede').text(), 'Only admins see and change these fields.')

    def test_username_may_be_changed_with_the_websites_hint(self):
        name = by_id(self.page(), 'username')
        self.assertEqual((name.attrs.get('value'), 'required' in name.attrs), ('player', True))
        self.assertEqual(self.label(name), 'Username')
        self.assertEqual(self.hint(name), 'Changing this will desync it from BZBB if locked.')

    def test_account_status_is_a_choice_of_three(self):
        status = by_id(self.page(), 'status')
        self.assertEqual(self.label(status), 'Account status')
        self.assertEqual([o.text() for o in status.find_all('option')], ['Active', 'Login disabled', 'Deleted'])
        self.assertEqual([o.text() for o in status.find_all('option') if 'selected' in o.attrs], ['Active'])
        self.assertEqual(self.hint(status), 'With login disabled, the player cannot log in; their page and results stay.')

    def test_admin_comments_hold_the_text(self):
        notes = by_id(self.page(), 'admin-comments')
        self.assertEqual(notes.tag, 'textarea')
        self.assertEqual(notes.text(), build.d.PLAYER_PAGE['admin_comments'])
        self.assertEqual(self.label(notes), 'Admin comments optional')
        self.assertEqual(self.hint(notes), 'Notes for other admins, such as earlier names.')

    def test_the_admin_fields_sit_in_the_admin_section(self):
        ids = [c.attrs.get('id') for c in self.admin().find_all() if c.tag in ('input', 'select', 'textarea')]
        self.assertEqual(ids, ['username', 'status', 'admin-comments'])

    def test_the_players_fields_are_those_of_the_own_form(self):
        def controls(form: Node) -> list:
            return [(c.tag, c.attrs.get('id'), c.attrs.get('name')) for c in form.find_all()
                    if c.tag in ('input', 'select', 'textarea')]
        own = controls(load('player-edit').find('form', 'profile-form'))
        self.assertEqual(controls(self.form())[3:], own)

    def test_cancel_leads_back_to_the_admins_view(self):
        actions = self.form().find(cls='form-actions')
        self.assertEqual([(b.tag, b.label()) for b in actions.find_all(cls='btn')], [('button', 'Save'), ('a', 'Cancel')])
        self.assertEqual(actions.find('a').attrs['href'], 'player-admin.html')

    def test_edit_on_the_admins_view_leads_here(self):
        edit = next(b for b in load('player-admin').find('main').find_all(cls='btn') if b.text() == 'Edit')
        self.assertEqual(edit.attrs['href'], 'player-edit-admin.html')

    def test_the_player_sees_no_admin_section(self):
        self.assertIsNone(by_id(load('player-edit'), 'status'))
        self.assertNotIn('pl4yer', load('player-edit').find('main').text())


class PlayersTableTest(unittest.TestCase):
    """The table of all players: the country as flag and name, as the
    daylight-data-2 proposal draws it (the user, 2026-10-26)."""

    def rows(self) -> list[Node]:
        """In the order of the demo data, whatever the page sorts by."""
        by_name = {r.find(cls='player-cell__name').text(): r
                   for r in load('players').find('table', 'players-table').find('tbody').find_all('tr')}
        return [by_name[name] for name, *_ in build.d.PLAYERS]

    def test_a_link_below_the_players_leads_to_the_bans(self):
        for name in ('players', 'players-search', 'players-search-none'):
            link = load(name).find(cls='page-foot').find('a')
            self.assertEqual((link.text(), link.attrs['href']), ('Bans', 'bans.html'), name)

    def test_country_shows_flag_and_name(self):
        for row, (name, _, code, *_) in zip(self.rows(), build.d.PLAYERS):
            with self.subTest(player=name):
                cell = row.find_all('td')[1].find(cls='nation')
                flag = cell.find('img', 'flag')
                self.assertEqual((flag.attrs['src'], flag.attrs.get('alt')), (f'../img/flags/{code.lower()}.svg', ''))
                self.assertEqual(cell.text(), build.d.COUNTRIES[code])

    def test_callsign_shows_the_picture_or_the_initial(self):
        # As the roster does (the user, 2026-10-26).
        for row, (name, *_) in zip(self.rows(), build.d.PLAYERS):
            with self.subTest(player=name):
                pic = build.d.PLAYER_PICTURES.get(name)
                img = row.find('img', 'avatar')
                self.assertEqual(img.attrs['src'] if img else None, pic and f'../img/demo/{pic}')

    def test_the_proposals_demo_pictures_show(self):
        # Pictures and initials side by side, as the proposal shows them (the user, 2026-10-26).
        rows = {r.find(cls='player-cell__name').text(): r for r in self.rows()}
        for name, file in (('Løkke', 'lokke.png'), ('Zoë_K', 'zoe-k.png'), ('Mirabelle', 'mirabelle.png')):
            with self.subTest(player=name):
                self.assertTrue((build.TOOLS / 'demo' / file).is_file())
                self.assertEqual(rows[name].find('img', 'avatar').attrs['src'], f'../img/demo/{file}')

    def test_only_the_viewers_own_row_says_you(self):
        # Marked as in the roster (the user, 2026-10-26); the viewer is "player".
        self.assertEqual(load('players').find(cls='account__name').text(), 'player')
        name = lambda r: r.find(cls='player-cell__name').text()
        self.assertEqual([name(r) for r in self.rows() if r.find(cls='you-tag')], ['player'])
        self.assertEqual([name(r) for r in self.rows() if 'is-you' in r.classes], ['player'])

    def test_a_player_without_a_team_says_no_team(self):
        # Words, not a dash (the user, 2026-10-26).
        for row, (name, team, *_) in zip(self.rows(), build.d.PLAYERS):
            if team is None:
                with self.subTest(player=name):
                    cell = row.find_all('td')[0]
                    self.assertEqual((cell.text(), cell.find('span').classes), ('no team', ['no-value']))

    def test_rating_follows_country_on_wide_screens_only(self):
        # Too narrow on phones: "Last seen" would be cut off (the user, 2026-10-26).
        head = load('players').find('table', 'players-table').find('thead').find_all('th')
        self.assertEqual([h.text() for h in head], ['Callsign', 'Team', 'Country', 'Rating', 'Activity', 'Joined', 'Last seen'])
        self.assertIn('col-wide', head[3].classes)

    def test_activity_follows_rating_with_two_decimals(self):
        # As in the team list; seven players chose it (the user, 2026-10-26).
        for row, (name, *_) in zip(self.rows(), build.d.PLAYERS):
            with self.subTest(player=name):
                cell = row.find_all('td')[3]
                self.assertEqual(cell.classes, ['col-wide', 'col-num', 'col-activity'])
                self.assertEqual(cell.text(), f'{build.d.PLAYER_ACTIVITY[name]:.2f}')

    def test_activity_matches_the_player_page(self):
        self.assertEqual(build.d.PLAYER_ACTIVITY['player'], build.d.PLAYER_PAGE['activity'])

    def test_activity_header_is_set_like_the_other_headers(self):
        # Not in the numbers' font: players took it for a different kind of heading.
        head = load('players').find('table', 'players-table').find('thead').find_all('th')[4]
        self.assertEqual(head.classes, ['col-wide', 'col-activity'])

    def test_joined_is_for_desktops(self):
        # Tablets show Activity instead (the user, 2026-10-26).
        table = load('players').find('table', 'players-table')
        self.assertIn('col-joined', table.find('thead').find_all('th')[5].classes)
        for row in self.rows():
            self.assertIn('col-joined', row.find_all('td')[4].classes)

    def test_the_intro_explains_activity_on_wide_screens(self):
        lede = load('players').find(cls='page-head__lede').find(cls='wide-only').text()
        self.assertEqual(lede, 'Activity counts the match minutes of the last 45 days, divided by 15: one 30-minute match makes 2.00.')

    def test_rating_shows_rank_and_number(self):
        for row, (name, *_) in zip(self.rows(), build.d.PLAYERS):
            with self.subTest(player=name):
                cell = row.find_all('td')[2]
                self.assertEqual(cell.classes, ['col-num', 'col-wide', 'col-rating'])
                self.assertIsNotNone(cell.find(cls='rank'))
                self.assertEqual(cell.find(cls='rating__num').text(), str(build.d.PLAYER_RATINGS[name]))

    def test_ratings_match_the_roster(self):
        for name, _, rating, _ in build.d.TEAM_ROSTER:
            if name in build.d.PLAYER_RATINGS:
                with self.subTest(player=name):
                    self.assertEqual(build.d.PLAYER_RATINGS[name], rating)

    def test_last_seen_is_a_time_for_everyone(self):
        # No "online": the box above says who is here now (the user, 2026-10-26).
        for row, (name, *_) in zip(self.rows(), build.d.PLAYERS):
            with self.subTest(player=name):
                cell = row.find('td', 'col-seen')
                time = cell.find('time')
                self.assertEqual(time.attrs['datetime'], build.d.PLAYER_SEEN[name])
                self.assertEqual(cell.text(), parse(build.ago(build.d.PLAYER_SEEN[name])).text())
                self.assertIsNone(cell.find(cls='presence'))

    def test_the_viewer_was_seen_just_now(self):
        own = next(r for r in self.rows() if 'is-you' in r.classes)
        self.assertEqual(own.find('td', 'col-seen').text(), 'just now')

    def test_phones_name_the_country_under_the_player(self):
        for row, (name, team, code, *_) in zip(self.rows(), build.d.PLAYERS):
            with self.subTest(player=name):
                self.assertTrue(row.find(cls='row-meta').text().endswith(f' · {build.d.COUNTRIES[code]}'))



class PlayersOnlineTest(unittest.TestCase):
    """"Online now" above the player table, as seven independent players drew
    it (the user, 2026-10-26): everyone once; the game servers first, each
    with its address and its players, who say whether they are on the website
    too; then "Only on this website"; the team on every width; no summary
    sentence and no "Message" links."""

    def box(self) -> Node:
        return load('players').find('section', 'online')

    def groups(self) -> list[Node]:
        return self.box().find_all('section', 'online-group')

    def names(self, group: Node) -> list[str]:
        return [c.find(cls='player-chip__name').text() for c in group.find_all(cls='player-chip')]

    def test_servers_with_players_come_first_then_the_website(self):
        heads = [g.find('h3').text() for g in self.groups()]
        self.assertEqual(heads, ['Owl CTF 3 playing', 'Practice 1 playing', 'Only on this website 5'])

    def test_each_server_says_its_address(self):
        hosts = [g.find(cls='online-group__host').text() for g in self.groups()[:2]]
        self.assertEqual(hosts, ['league.bzflag.example:5154', 'practice.example.org:5154'])

    def test_a_server_without_players_is_one_line(self):
        empty = self.box().find('p', 'online-group--empty')
        self.assertEqual(empty.text(), 'Owl CTF 2 league.bzflag.example:5155 nobody playing')

    def test_server_players_say_whether_they_are_on_the_website(self):
        league, practice = self.groups()[:2]
        self.assertEqual(self.names(league), ['candido.herzog', 'vhackett', 'Løkke'])
        self.assertEqual([w.text() for w in league.find_all(cls='player-chip__where')], ['also on this website'] * 3)
        self.assertEqual(self.names(practice), ['blinkfast'])
        self.assertEqual(practice.find(cls='player-chip__where').text(), 'not on this website')

    def test_everyone_online_appears_once(self):
        shown = [c.find(cls='player-chip__name').text() for c in self.box().find_all(cls='player-chip')]
        online = {p[0] for p in build.d.PLAYERS if p[5]} | {n for *_, ns in build.d.SERVERS_ONLINE for n in ns}
        self.assertEqual(sorted(shown), sorted(online))

    def test_the_website_group_holds_the_rest(self):
        on_server = {n for *_, ns in build.d.SERVERS_ONLINE for n in ns}
        rest = [p[0] for p in build.d.PLAYERS if p[5] and p[0] not in on_server]
        self.assertEqual(self.names(self.groups()[-1]), rest)
        self.assertIsNone(self.groups()[-1].find(cls='player-chip__where'))

    def test_every_card_names_the_team(self):
        team = {p[0]: p[1] for p in build.d.PLAYERS}
        for chip in self.box().find_all(cls='player-chip'):
            name = chip.find(cls='player-chip__name').text()
            if name == 'player':
                continue  # the own card says "You" instead
            with self.subTest(player=name):
                self.assertEqual(chip.find(cls='player-chip__team').text(), team[name] or 'no team')

    def test_no_summary_and_no_message_links(self):
        self.assertNotIn('Message', self.box().text())
        self.assertNotIn('9 online', self.box().text())

    def test_only_the_name_is_the_link(self):
        # A screen reader hears just the name as the link (the user, 2026-10-26).
        for chip in self.box().find_all(cls='player-chip'):
            with self.subTest(chip=chip.text()):
                self.assertEqual(chip.tag, 'span')
                links = chip.find_all('a')
                self.assertEqual([(a.classes, a.text()) for a in links], [(['player-chip__name'], chip.find(cls='player-chip__name').text())])
                self.assertIsNone(links[0].find(cls='player-chip__team'))

    def chip_of(self, name: str) -> Node:
        return next(c for c in self.box().find_all(cls='player-chip') if c.find(cls='player-chip__name').text() == name)

    def test_the_viewer_finds_themself_as_you(self):
        # As in the table; the viewer is "player" (the user, 2026-10-26).
        marked = [c.find(cls='player-chip__name').text() for c in self.box().find_all(cls='player-chip') if c.find(cls='you-tag')]
        self.assertEqual(marked, ['player'])
        self.assertEqual(self.chip_of('player').find(cls='you-tag').text(), 'You')
        self.assertIsNone(self.chip_of('player').find(cls='player-chip__team'))

    def test_teammates_say_your_team(self):
        team = {p[0]: p[1] for p in build.d.PLAYERS}
        mates = [c.find(cls='player-chip__name').text() for c in self.box().find_all(cls='player-chip') if c.find(cls='your-team-label')]
        self.assertEqual(mates, ['candido.herzog', 'vhackett'])
        self.assertTrue(all(team[n] == team['player'] for n in mates))

    def test_the_servers_links_land_on_the_box(self):
        # The menu's "Servers" leads to players.html#servers.
        target = by_id(load('players'), 'servers')
        self.assertEqual((target.tag, target.classes), ('section', ['online']))

    def test_the_note_says_when_and_links_the_tracker(self):
        self.assertEqual(self.box().find('p', 'online__note').text(), 'Updated 1 min ago · Server Tracker')


class FormSpecimenTest(unittest.TestCase):
    """The specimen's form block shows the rule "Errors at the field" (the user,
    2026-10-26): the error right below its field, then the hint, and the field
    points to both in that order; a group of choices is a fieldset whose error
    stands at its end and whose own controls carry the invalid mark."""

    def form(self) -> Node:
        parser = TreeBuilder()
        parser.feed((build.ROOT / 'daylight' / 'index.html').read_text())
        return parser.root.find('div', 'ds-form')

    def described(self, node: Node) -> list[Node]:
        ids = node.attrs.get('aria-describedby', '').split()
        return [by_id(self.form(), i) for i in ids]

    def test_every_description_points_to_text_in_the_block(self):
        for node in self.form().find_all():
            for target in self.described(node) if 'aria-describedby' in node.attrs else []:
                self.assertIsNotNone(target, node.attrs['aria-describedby'])
                self.assertTrue(target.text())

    def test_a_hint_is_tied_to_its_field(self):
        self.assertEqual(self.described(by_id(self.form(), 'ds1'))[0].text(), 'Up to 50 characters.')

    def test_a_field_with_an_error_points_to_the_error_then_the_hint(self):
        score = by_id(self.form(), 'ds2')
        self.assertEqual(score.attrs.get('aria-invalid'), 'true')
        error, hint = self.described(score)
        self.assertEqual((error.classes, hint.classes), (['field__error'], ['field__hint']))
        self.assertEqual(hint.text(), 'Whole numbers, 0 or more.')

    def test_a_group_is_a_fieldset_named_by_its_legend(self):
        group = self.form().find('fieldset')
        self.assertIsNotNone(group)
        self.assertEqual(group.find('legend').text(), 'Type')

    def test_a_groups_error_stands_at_its_end_then_its_hint(self):
        group = self.form().find('fieldset')
        error, hint = self.described(group)
        self.assertEqual(error.text(), 'Choose official or fun.')
        order = [n.attrs.get('id') for n in group.children if isinstance(n, Node)]
        self.assertEqual(order[-2:], [error.attrs['id'], hint.attrs['id']])

    def test_a_groups_own_controls_carry_the_invalid_mark(self):
        radios = self.form().find('fieldset').find_all('input')
        self.assertEqual([r.attrs.get('aria-invalid') for r in radios], ['true', 'true'])
        self.assertNotIn('aria-invalid', self.form().find('fieldset').attrs)


class MessagesListTest(unittest.TestCase):
    """The message list (messages): the sender's picture where they have one,
    else the initial, as in the player list (the user, 2026-10-26)."""

    def test_the_sender_shows_their_picture_or_initial(self):
        items = load('messages').find('ul', 'message-list').find_all('li', 'message-item')
        self.assertEqual(len(items), len(build.d.INBOX))
        for item, (sender, *_) in zip(items, build.d.INBOX):
            with self.subTest(sender=sender):
                pic = build.d.PLAYER_PICTURES.get(sender)
                img = item.find('img', 'avatar')
                self.assertEqual(img.attrs['src'] if img else None, pic and f'../img/demo/{pic}')


class MessagesAllReadTest(unittest.TestCase):
    """The inbox when every message is read (messages-all-read): no number in
    the header or on the Inbox tab, and no sentence; all nine players and
    admins chose so (the user, 2026-10-29)."""

    def page(self, name: str = 'messages-all-read') -> Node:
        return load(name)

    def test_the_header_shows_messages_without_a_number(self):
        inbox = self.page().find('a', 'account__inbox')
        self.assertEqual(inbox.attrs['aria-label'], 'Messages')
        self.assertIsNone(inbox.find(cls='account__count'))

    def test_the_inbox_tab_has_no_number(self):
        tab = self.page().find('a', 'folder-tab')
        self.assertEqual(tab.text(), 'Inbox')
        self.assertIsNone(tab.find(cls='count'))

    def test_every_message_is_listed_as_read(self):
        items = self.page().find('ul', 'message-list').find_all('li', 'message-item')
        self.assertEqual(len(items), len(build.d.INBOX))
        self.assertEqual([i for i in items if 'is-unread' in i.classes], [])

    def test_no_sentence_says_so(self):
        self.assertNotIn('unread', self.page().find('main').text().lower())

    def test_with_unread_messages_the_numbers_stay(self):
        page = self.page('messages')
        inbox = page.find('a', 'account__inbox')
        self.assertEqual((inbox.attrs['aria-label'], inbox.find(cls='account__count').text()), ('Messages, 2 unread', '2'))
        count = page.find('a', 'folder-tab').find(cls='count')
        self.assertEqual((count.children[0], count.find(cls='visually-hidden').text()), ('2', 'unread'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/messages-all-read.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class MessagesUnreadTest(unittest.TestCase):
    """An unread message as the app marks it (the user, 2026-11-12): screen
    readers hear "Unread:" first, the "New" label stands at the end of the
    subject line; bar and tint live in the CSS (test_messages_unread.mjs)."""

    def items(self) -> list[Node]:
        return load('messages').find('ul', 'message-list').find_all('li', 'message-item')

    def test_unread_says_so_first_and_new_stands_last(self):
        unread = [i for i in self.items() if 'is-unread' in i.classes]
        self.assertTrue(unread)
        for item in unread:
            subject = item.find('span', 'message-item__subject')
            nodes = [c for c in subject.children if not (isinstance(c, str) and not c.strip())]
            self.assertEqual(nodes[0].text(), 'Unread:', subject.text())
            self.assertIn('visually-hidden', nodes[0].classes)
            self.assertIsInstance(nodes[1], str)
            self.assertIn('unread-dot', nodes[-1].classes)
            self.assertEqual(nodes[-1].attrs.get('aria-hidden'), 'true')

    def test_a_read_message_has_no_label(self):
        read = [i for i in self.items() if 'is-unread' not in i.classes]
        self.assertTrue(read)
        for item in read:
            self.assertIsNone(item.find(cls='unread-dot'))
            self.assertIsNone(item.find(cls='visually-hidden'))


class TeamInitialsTest(unittest.TestCase):
    """A team without a picture shows its initials, made from its name (the
    user, 2026-11-13): letters and digits count, everything else parts the
    words; the first letter of the first two words, or the first two letters
    of a single word, in capitals."""

    def test_the_rule(self):
        for name, initials in [('Treutel-Olson', 'TO'), ('Effertz, Bashirian and Blanda', 'EB'),
                               ('Mayer Ltd', 'ML'), ('Night Shift', 'NS'), ('Owlbears', 'OW'),
                               ('42 Clan', '4C'), ('øresund łódź', 'ØŁ'), ('  --Night--  ', 'NI'),
                               ('X', 'X')]:
            self.assertEqual(build.team_initials(name), initials, name)

    def test_the_new_team_shows_its_initials(self):
        self.assertEqual(load('team-new').find('header', 'team-head').find(cls='team-avatar').text(), 'OW')


class MatchPageTest(unittest.TestCase):
    """A match's page (match): head, result as one row per team by place,
    players per team and the entry line, as the daylight-data-2 proposal
    draws it; seven players chose it over the two-sided scoreboard (the user,
    2026-10-27)."""

    def page(self, name: str = 'match') -> Node:
        return load(name)

    def article(self, name: str = 'match') -> Node:
        return self.page(name).find('article', 'match')

    def test_the_head_names_type_time_length_and_server(self):
        meta = self.article().find('p', 'match__meta').text()
        self.assertEqual(meta, 'Official Sat, 26 Sep 2026, 21:30 UTC+2 30 min Server: Owl CTF Map: hix')
        self.assertEqual(self.article().find('h1').text(), 'Treutel-Olson beat Leffler-Stark 5–3')

    def test_the_result_lists_each_team_by_place(self):
        result = by_id(self.page(), 'standing-title').parent
        self.assertEqual(result.find('h2').text(), 'Result')
        rows = result.find('ol', 'standing').find_all('li', 'standing__row')
        got = [(r.find(cls='standing__rank').text(), r.find(cls='standing__name').text(), r.find(cls='standing__num').text()) for r in rows]
        self.assertEqual(got, [('1st', 'Treutel-Olson', '5'), ('2nd', 'Leffler-Stark', '3')])

    def test_the_place_alone_names_the_winner_and_ratings_show_before_and_after(self):
        # No "Winner" tag: the headline and "1st" say it; nine people chose so (the user, 2026-10-27).
        rows = self.article().find('ol', 'standing').find_all('li', 'standing__row')
        self.assertEqual([r.find(cls='win-tag') for r in rows], [None, None])
        self.assertNotIn('Winner', self.article().find('ol', 'standing').text())
        self.assertEqual([r.find(cls='standing__rating').text() for r in rows], ['1246 → 1260', '1258 → 1244'])
        # The parser joins the hidden "up " to the number.
        self.assertEqual([r.find(cls='delta').text() for r in rows], ['up+14', 'down−14'])
        self.assertEqual([r.find(cls='team-color').text() for r in rows], ['Red', 'Green'])

    def test_a_sentence_explains_the_rating_change(self):
        self.assertEqual(self.article().find('p', 'standing-note').text(),
                         'Rating moved 14 points for a full 30-minute match: what one team wins, the other loses.')

    def test_players_are_listed_per_team(self):
        players = by_id(self.page(), 'lineup-title').parent
        self.assertEqual(players.find('h2').text(), 'Players')
        teams = players.find_all(cls='lineup')
        self.assertEqual([t.find('h3').text() for t in teams], ['Treutel-Olson', 'Leffler-Stark'])
        self.assertEqual([[p.find('a').text() for p in t.find_all('li', 'lineup__player')] for t in teams],
                         [['candido.herzog', 'vhackett', 'player'], ['Løkke', 'Mirabelle']])

    def test_the_entry_line_says_who_entered_and_who_edited(self):
        self.assertEqual(self.article().find('p', 'footnote').text(),
                         'Entered Sat, 26 Sep 2026, 22:31 UTC+2 by candido.herzog · last edited Sat, 26 Sep 2026, 22:35 UTC+2 by referee')

    def test_the_two_sided_scoreboard_and_the_facts_are_gone(self):
        self.assertIsNone(self.article().find(cls='scoreboard'))
        self.assertIsNone(self.article().find('dl', 'facts'))

    def below(self) -> Node:
        return by_id(self.page(), 'more').parent

    def test_below_stand_the_two_teams_other_matches(self):
        # Seven players chose it over the league's latest results (the user, 2026-10-27).
        self.assertEqual(by_id(self.page(), 'more').text(), 'Other matches between Treutel-Olson and Leffler-Stark')
        self.assertIsNone(self.below().find('p'))
        self.assertIsNone(self.below().find('ol', 'result-list'))

    def test_they_come_by_date_played_without_this_match(self):
        dates = [r.find('time').text() for r in self.below().find_all('tr', 'match-table__date-row')]
        self.assertEqual(dates, ['Sun 27 Sep, 20:00 UTC+2', 'Sat 12 Sep, 21:30 UTC+2', 'Sat 29 Aug, 21:30 UTC+2', 'Sat 15 Aug, 21:00 UTC+2'])

    def test_each_has_both_teams(self):
        for group in self.below().find_all('tbody'):
            teams = [t.find('a').text() for t in group.find_all('td', 'match-table__team')]
            with self.subTest(teams=teams):
                self.assertTrue({'Treutel-Olson', 'Leffler-Stark'} <= set(teams))

    def test_referee_and_admin_keep_their_actions(self):
        for name, labels in (('match-referee', ['Edit']), ('match-admin', ['Edit', 'Delete'])):
            with self.subTest(page=name):
                actions = self.article(name).find(cls='match__actions')
                self.assertEqual([b.text() for b in actions.find_all(cls='btn')], labels)
                self.assertIsNotNone(self.article(name).find('ol', 'standing'))



class Match3PageTest(unittest.TestCase):
    """A match of three teams (match-3) on the same page as two teams: not
    rated, said once; nine people chose it over the proposal's page (the
    user, 2026-10-27)."""

    def page(self) -> Node:
        return load('match-3')

    def article(self) -> Node:
        return self.page().find('article', 'match')

    def test_the_head_says_three_teams(self):
        self.assertEqual(self.article().find('p', 'match__meta').text(),
                         'Official 3 teams Sun, 27 Sep 2026, 20:00 UTC+2 30 min Server: Owl CTF Map: hix')
        self.assertEqual(self.article().find('h1').text(),
                         'Treutel-Olson won ahead of Corwin Ltd and Leffler-Stark (6–4–1)')

    def test_the_result_has_three_rows_and_no_ratings(self):
        result = self.article().find('ol', 'standing')
        rows = result.find_all('li', 'standing__row')
        got = [(r.find(cls='standing__rank').text(), r.find(cls='standing__name').text(), r.find(cls='standing__num').text()) for r in rows]
        self.assertEqual(got, [('1st', 'Treutel-Olson', '6'), ('2nd', 'Corwin Ltd', '4'), ('3rd', 'Leffler-Stark', '1')])
        self.assertIsNone(result.find(cls='standing__rating'))
        self.assertNotIn('Rating', result.find(cls='standing__header').text())
        self.assertEqual([('is-winner' in r.classes) for r in rows], [True, False, False])

    def test_not_rated_is_said_once(self):
        self.assertEqual(self.article().find('p', 'standing-note').text(),
                         'Not rated: the league rates matches between two teams only. It decides later how matches with 3 teams count.')
        self.assertEqual(self.article().text().lower().count('not rated'), 1)

    def test_players_are_names_per_team(self):
        teams = by_id(self.page(), 'lineup-title').parent.find_all(cls='lineup')
        self.assertEqual([[p.find('a').text() for p in t.find_all('li', 'lineup__player')] for t in teams],
                         [['candido.herzog', 'vhackett', 'player'], ['Ştefan.P', 'Zoë_K'], ['Løkke', 'Mirabelle']])
        self.assertIsNone(by_id(self.page(), 'lineup-title').parent.find(cls='lineup__rating'))

    def test_the_entry_line_names_the_referee(self):
        self.assertEqual(self.article().find('p', 'footnote').text(), 'Entered Sun, 27 Sep 2026, 20:52 UTC+2 by referee')

    def test_below_the_matches_between_two_of_these_teams(self):
        below = by_id(self.page(), 'more')
        self.assertEqual(below.text(), 'Other matches between two of these teams')
        dates = [r.find('time').text() for r in below.parent.find_all('tr', 'match-table__date-row')]
        self.assertEqual(dates, ['Sat 26 Sep, 21:30 UTC+2', 'Sat 12 Sep, 21:30 UTC+2', 'Sat 5 Sep, 21:00 UTC+2'])


class OldMatchCssTest(unittest.TestCase):
    """The old match pages' scoreboard, sides, facts box and three-team result
    rows have no page left, so their rules are gone (the user, 2026-10-27)."""

    OLD = re.compile(r'\.(scoreboard|side__|side--|result--multi|result__ranking|result__entry|result__place)'
                     r'|\.(side|facts)(?![\w-])')

    def test_no_rules_for_the_old_classes(self):
        for path in (Path(__file__).parent / 'base.css', build.ROOT / 'daylight' / 'css' / 'system.css'):
            hits = [line.strip() for line in path.read_text().splitlines() if self.OLD.search(line)]
            self.assertEqual(hits, [], path.name)

    def test_no_rules_for_the_two_team_result_list(self):
        """The result list (one line per match, "5 : 3") had its last page in
        the old three-team page's "Recent matches"."""
        result = re.compile(r'\.result(?![\w-])|\.result(__|-list)')
        for path in (Path(__file__).parent / 'base.css', build.ROOT / 'daylight' / 'css' / 'system.css'):
            hits = [line.strip() for line in path.read_text().splitlines() if result.search(line)]
            self.assertEqual(hits, [], path.name)

    def test_no_code_or_data_for_the_two_team_result_list(self):
        self.assertFalse(hasattr(build, 'result_row'))
        self.assertFalse(hasattr(build.d, 'RESULTS'))

    def test_the_specimen_shows_the_match_page_score(self):
        root = parse((build.ROOT / 'daylight' / 'index.html').read_text())
        samples = root.find('div', 'ds-type').find_all('p')
        score = [p.text() for p in samples].index('Score') + 1
        self.assertIn('standing__num', samples[score].classes)


class HeadlineTest(unittest.TestCase):
    """The match headline. From four teams on it names the winner, the score
    against the runner-up and how many others played; listing every team
    blurred names with commas and "and" (nine people chose so, the user,
    2026-10-27). Two and three teams keep naming every team."""

    @staticmethod
    def text(*scores) -> str:
        names = ['Treutel-Olson', 'Leffler-Stark', 'Wilkinson, Swift and Fadel', 'Corwin Ltd',
                 'Abbott, Dach and Marquardt', 'Kub-Rempel']
        return parse(build.headline([{'team': n, 'score': s} for n, s in zip(names, scores)])).text()

    def test_six_teams_name_the_winner_the_runner_up_and_the_rest(self):
        self.assertEqual(self.text(9, 7, 5, 3, 3, 0), 'Treutel-Olson won 9–7 ahead of Leffler-Stark and 4 other teams')

    def test_four_teams(self):
        self.assertEqual(self.text(4, 6, 2, 1), 'Leffler-Stark won 6–4 ahead of Treutel-Olson and 2 other teams')

    def test_three_teams_name_every_team(self):
        self.assertEqual(self.text(6, 4, 1), 'Treutel-Olson won ahead of Leffler-Stark and Wilkinson, Swift and Fadel (6–4–1)')

    def test_two_teams(self):
        self.assertEqual(self.text(5, 3), 'Treutel-Olson beat Leffler-Stark 5–3')

    # Shared places from four teams on: a team is named where it holds its
    # place alone, or where two share the win; else the teams are counted
    # (nine people chose so, the user, 2026-10-27).
    def test_a_shared_second_place_is_counted(self):
        self.assertEqual(self.text(9, 7, 7, 3, 3, 0), 'Treutel-Olson won 9–7 ahead of 5 other teams')

    def test_two_teams_sharing_the_win_are_named(self):
        self.assertEqual(self.text(9, 9, 5, 3, 3, 0),
                         'Treutel-Olson and Leffler-Stark shared the win 9–9 ahead of 4 other teams')

    def test_more_teams_sharing_the_win_are_counted_and_one_team_behind_is_named(self):
        self.assertEqual(self.text(3, 3, 3, 3, 3, 0), '5 teams shared the win 3–0 ahead of Kub-Rempel')

    def test_more_teams_sharing_the_win_ahead_of_several(self):
        self.assertEqual(self.text(5, 5, 5, 2, 1, 0), '3 teams shared the win 5–2 ahead of 3 other teams')

    def test_all_teams_level(self):
        self.assertEqual(self.text(3, 3, 3, 3, 3, 3), 'All 6 teams drew, 3 each')

    def test_the_score_never_breaks_across_lines(self):
        """Six of nine saw "9–" and "7" on two lines on a desktop."""
        names = ['Treutel-Olson', 'Leffler-Stark', 'Corwin Ltd', 'Kub-Rempel', 'Runte-Fadel', 'Koelpin-Batz']
        for scores, score in (((5, 3), '5–3'), ((4, 4), '4–4'), ((6, 4, 1), '(6–4–1)'), ((6, 6, 1), '(6–6–1)'),
                              ((9, 7, 5, 3, 3, 0), '9–7'), ((9, 7, 7, 3), '9–7'), ((9, 9, 5, 3), '9–9'),
                              ((3, 3, 3, 0), '3–0')):
            sides = [{'team': n, 'score': s} for n, s in zip(names, scores)]
            kept = [s.text() for s in parse(build.headline(sides)).find_all('span', 'nobr')]
            self.assertIn(score, kept, scores)


class StandingWinnerTest(unittest.TestCase):
    """The winner's bar in the result: every team on 1st carries it when the
    win is shared (the user, 2026-10-27); when every team is level nobody won,
    so no row carries it."""

    @staticmethod
    def winners(*scores) -> list[bool]:
        names = ['Treutel-Olson', 'Leffler-Stark', 'Corwin Ltd', 'Kub-Rempel', 'Runte-Fadel', 'Koelpin-Batz']
        sides = [{'team': n, 'score': s, 'color': 'red', 'color_label': 'Red'} for n, s in zip(names, scores)]
        return [('is-winner' in r.classes) for r in parse(build.standing(sides)).find_all('li', 'standing__row')]

    def test_headers_of_number_columns_keep_the_text_face(self):
        css = (build.ROOT / 'daylight' / 'css' / 'system.css').read_text()
        self.assertRegex(css, r'thead \.col-num \{ font-family: inherit; letter-spacing: normal; \}')

    def test_the_result_header_shares_the_columns_of_its_rows(self):
        # Every row is a grid of its own: a column as wide as its content differs per row.
        css = (build.TOOLS / 'base.css').read_text()
        columns = re.findall(r'grid-template-columns: (5\.5rem [^;]+);', css)
        self.assertTrue(columns)
        for value in columns:
            self.assertNotIn('content', value)

    def test_one_winner(self):
        self.assertEqual(self.winners(9, 7, 5, 3), [True, False, False, False])

    def test_a_shared_win_marks_every_winner(self):
        self.assertEqual(self.winners(3, 3, 3, 3, 3, 0), [True, True, True, True, True, False])

    def test_two_teams_sharing_the_win(self):
        self.assertEqual(self.winners(9, 9, 5, 3), [True, True, False, False])

    def test_everyone_level_marks_nobody(self):
        self.assertEqual(self.winners(4, 4), [False, False])
        self.assertEqual(self.winners(3, 3, 3, 3), [False, False, False, False])


class StandingSharedTest(unittest.TestCase):
    """A shared place says so in a small "shared" under it, for everyone:
    nine people chose it over "=2nd" and over a word only screen readers hear
    (the user, 2026-10-27). It must read well: at least 7:1 on white."""

    @staticmethod
    def places(*scores) -> list[str]:
        names = ['Treutel-Olson', 'Leffler-Stark', 'Corwin Ltd', 'Kub-Rempel', 'Runte-Fadel', 'Koelpin-Batz']
        sides = [{'team': n, 'score': s, 'color': 'red', 'color_label': 'Red'} for n, s in zip(names, scores)]
        return [r.find(cls='standing__place').text() for r in parse(build.standing(sides)).find_all('li', 'standing__row')]

    def test_shared_places_say_shared(self):
        self.assertEqual(self.places(9, 7, 7, 3, 3, 0),
                         ['1st', '2nd shared', '2nd shared', '4th shared', '4th shared', '6th'])

    def test_a_shared_win_and_a_draw(self):
        self.assertEqual(self.places(3, 3, 3, 0), ['1st shared', '1st shared', '1st shared', '4th'])
        self.assertEqual(self.places(4, 4), ['1st shared', '1st shared'])

    def test_places_held_alone_say_nothing_more(self):
        self.assertEqual(self.places(9, 7, 5), ['1st', '2nd', '3rd'])

    def test_shared_reads_well(self):
        from contrast import ratio
        css = (build.ROOT / 'daylight' / 'css' / 'system.css').read_text()
        rule = re.search(r'\.standing__shared\s*\{([^}]*)\}', css)
        self.assertIsNotNone(rule, 'no rule for .standing__shared')
        token = re.search(r'(?<![-\w])color:\s*var\((--[\w-]+)\)', rule.group(1)).group(1)
        palette = {c['token']: c['hex'] for c in build.load_system('daylight')['palette']}
        self.assertGreaterEqual(ratio(palette[token], palette['--c-surface']), 7)


class StandingColourTest(unittest.TestCase):
    """A team without a recorded colour shows only its name: an empty circle
    read as white or observer, words repeated six times when no team had one
    (nine people chose so, the user, 2026-10-27)."""

    @staticmethod
    def rows(*colours) -> list[Node]:
        names = ['Treutel-Olson', 'Leffler-Stark', 'Kub-Rempel']
        sides = [{'team': n, 'score': 3 - i, 'color': c, 'color_label': c.title()}
                 for i, (n, c) in enumerate(zip(names, colours))]
        return parse(build.standing(sides)).find_all('li', 'standing__row')

    def test_a_team_without_a_colour_shows_its_name_only(self):
        last = self.rows('red', 'green', '')[2]
        self.assertIsNone(last.find(cls='standing__colour'))
        self.assertIsNone(last.find(cls='swatch'))
        self.assertEqual(last.find(cls='standing__team').text(), 'Kub-Rempel')

    def test_teams_with_a_colour_keep_it(self):
        first = self.rows('red', 'green', '')[0]
        self.assertEqual(first.find(cls='standing__colour').text(), 'Red')

    def test_no_team_with_a_colour(self):
        self.assertEqual([r.find(cls='standing__colour') for r in self.rows('', '', '')], [None, None, None])


class LineupsMissingTest(unittest.TestCase):
    """Players not recorded for a match: one sentence instead of empty boxes,
    with the rating effect in rated matches; the recorded teams keep their
    boxes (nine people chose so, the user, 2026-10-27)."""

    RATED = 'Recording them is optional; without them, player ratings stay as they were.'

    @staticmethod
    def lineups(*players, rated=False) -> Node:
        names = ['Treutel-Olson', 'Leffler-Stark', 'Corwin Ltd', 'Kub-Rempel', 'Runte-Fadel', 'Koelpin-Batz']
        sides = []
        for n, p in zip(names, players):
            side = {'team': n, 'players': [(x, 1200, 1210) for x in p] if rated else list(p)}
            if rated:
                side.update(old=1200, new=1210)
            sides.append(side)
        return parse(build.lineups(sides))

    def note(self, root: Node) -> str | None:
        found = root.find('p', 'lineups-note')
        return found.text() if found else None

    def test_a_rated_match_without_players(self):
        root = self.lineups([], [], rated=True)
        self.assertEqual(root.find_all(cls='lineup'), [])
        self.assertEqual(self.note(root), f'Players were not recorded for this match. {self.RATED}')

    def test_an_unrated_match_without_players(self):
        root = self.lineups([], [], [], [], [], [])
        self.assertEqual(root.find_all(cls='lineup'), [])
        self.assertEqual(self.note(root), 'Players were not recorded for this match.')

    def test_some_teams_recorded(self):
        root = self.lineups(['candido.herzog', 'vhackett'], ['Løkke'], [], [], [], [])
        self.assertEqual([b.find('h3').text() for b in root.find_all('div', 'lineup')], ['Treutel-Olson', 'Leffler-Stark'])
        self.assertEqual(self.note(root), 'Players were not recorded for the other 4 teams.')

    def test_one_team_of_a_rated_match_recorded(self):
        root = self.lineups(['candido.herzog'], [], rated=True)
        self.assertEqual(self.note(root), f'Players were not recorded for the other team. {self.RATED}')

    def test_every_team_recorded_says_nothing_more(self):
        self.assertIsNone(self.note(self.lineups(['candido.herzog'], ['Løkke'], rated=True)))


class Match6PageTest(unittest.TestCase):
    """A match of six teams (match-6) from the data proposal, on the match
    page with the decisions of 2026-10-27: the short headline, "shared" at a
    shared place, no colour where none was recorded, one sentence for
    players not recorded."""

    def page(self) -> Node:
        return load('match-6')

    def article(self) -> Node:
        return self.page().find('article', 'match')

    def test_the_head(self):
        self.assertEqual(self.article().find('p', 'match__meta').text(),
                         'Official 6 teams Sun, 30 Aug 2026, 21:00 UTC+2 30 min')
        self.assertEqual(self.article().find('h1').text(), 'Treutel-Olson won 9–7 ahead of Leffler-Stark and 4 other teams')

    def test_the_result(self):
        rows = self.article().find('ol', 'standing').find_all('li', 'standing__row')
        got = [(r.find(cls='standing__place').text(), r.find(cls='standing__name').text(), r.find(cls='standing__num').text())
               for r in rows]
        self.assertEqual(got, [('1st', 'Treutel-Olson', '9'), ('2nd', 'Leffler-Stark', '7'),
                               ('3rd', 'Wilkinson, Swift and Fadel', '5'), ('4th shared', 'Corwin Ltd', '3'),
                               ('4th shared', 'Abbott, Dach and Marquardt', '3'), ('6th', 'Kub-Rempel', '0')])
        self.assertEqual([('is-winner' in r.classes) for r in rows], [True] + [False] * 5)
        self.assertIsNone(rows[5].find(cls='standing__colour'))
        self.assertEqual(self.article().find('p', 'standing-note').text(),
                         'Not rated: the league rates matches between two teams only. It decides later how matches with 6 teams count.')

    def test_players_were_not_recorded(self):
        section = by_id(self.page(), 'lineup-title').parent
        self.assertEqual(section.find_all(cls='lineup'), [])
        self.assertEqual(section.find('p', 'lineups-note').text(), 'Players were not recorded for this match.')

    def test_the_entry_line(self):
        self.assertEqual(self.article().find('p', 'footnote').text(),
                         'Entered Sun, 30 Aug 2026, 22:15 UTC+2 by referee · last edited Sun, 30 Aug 2026, 22:41 UTC+2 by referee')

    def test_below_the_matches_between_two_of_these_teams(self):
        below = by_id(self.page(), 'more')
        self.assertEqual(below.text(), 'Other matches between two of these teams')
        dates = [r.find('time').text() for r in below.parent.find_all('tr', 'match-table__date-row')]
        self.assertEqual(dates, ['Sat 26 Sep, 21:30 UTC+2', 'Thu 24 Sep, 22:00 UTC+2', 'Sat 19 Sep, 21:00 UTC+2', 'Sat 12 Sep, 21:30 UTC+2'])

    def test_the_specimen_lists_it(self):
        index = (build.ROOT / 'daylight' / 'index.html').read_text()
        self.assertIn('href="pages/match-6.html"', index)


class MatchLatePageTest(unittest.TestCase):
    """A match entered late (match-late): the lists' tag under the headline
    and, above the entry line, a note on what the late entry changed, worded
    without pointing at the person (nine people chose so, the user,
    2026-10-27)."""

    def page(self) -> Node:
        return load('match-late')

    def article(self) -> Node:
        return self.page().find('article', 'match')

    def test_the_tag_follows_the_headline(self):
        head = self.article().find('header', 'match__head')
        children = [c for c in head.children if isinstance(c, Node)]
        self.assertEqual(children[1].tag, 'h1')
        self.assertEqual(children[1].text(), 'Treutel-Olson beat Kub-Rempel 5–2')
        self.assertIn('late-tag', children[2].classes)
        self.assertEqual(children[2].text(), 'Entered 12 days after the match')

    def test_the_note_sits_above_the_entry_line(self):
        children = [c for c in self.article().children if isinstance(c, Node)]
        note, foot = children[-2], children[-1]
        self.assertIn('alert--warning', note.classes)
        self.assertIn('footnote', foot.classes)
        self.assertEqual(foot.text(), 'Entered Fri, 21 Aug 2026, 22:10 UTC+2 by nth_degree')

    def test_the_note_says_what_changed_and_names_nobody_first(self):
        note = self.article().find('div', 'alert')
        self.assertEqual(note.find('p', 'alert__title').text(), 'Entered 12 days after the match')
        body = [p.text() for p in note.find('div', 'alert__body').find_all('p')][1:]
        self.assertEqual(body, ['Ratings are counted in the order matches were played, so entering it on 21 Aug '
                                'changed the ratings of Treutel-Olson and Kub-Rempel in every match they played since 9 Aug. '
                                'Questions? Write to nth_degree.'])
        # The teams are links on their first mention, as every name in running text (the user, 2026-11-06).
        self.assertEqual(links(note), [('Treutel-Olson', 'team.html'), ('Kub-Rempel', '#team'),
                                       ('Write to nth_degree', 'message-compose.html')])

    def test_matches_entered_on_time_say_nothing(self):
        for name in ('match', 'match-3', 'match-6'):
            article = load(name).find('article', 'match')
            self.assertIsNone(article.find(cls='late-tag'), name)
            self.assertIsNone(article.find(cls='alert'), name)

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/match-late.html"', (build.ROOT / 'daylight' / 'index.html').read_text())

    def test_team_names_below_never_break_at_their_hyphen(self):
        kept = [s.text() for s in by_id(self.page(), 'more').find_all('span', 'nobr')]
        self.assertEqual(kept, ['Treutel-Olson', 'Kub-Rempel'])


class PlayersLoadingTest(unittest.TestCase):
    """"Online now" before the list arrives (players-loading): a spinner and
    "Loading who is online…", the dot grey; five of nine chose the spinner,
    the user took it, and the arrival is not announced (2026-10-29)."""

    def box(self) -> Node:
        return by_id(load('players-loading'), 'servers')

    def test_the_heading_stays_with_a_grey_dot(self):
        title = self.box().find('h2')
        self.assertEqual(title.text(), 'Online now')
        self.assertIn('live-dot--off', title.find(cls='live-dot').classes)

    def test_a_spinner_and_the_line_say_it_loads(self):
        line = self.box().find('p', 'loading-line')
        self.assertEqual(line.text(), 'Loading who is online…')
        spinner = line.find('span', 'spinner')
        self.assertEqual(spinner.attrs.get('aria-hidden'), 'true')

    def test_nothing_else_yet(self):
        self.assertEqual(self.box().find_all(cls='chip-list'), [])
        self.assertIsNone(self.box().find(cls='online__note'))

    def test_the_arrival_is_not_announced(self):
        self.assertNotIn('aria-live', self.box().attrs)

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/players-loading.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class PlayersFailedTest(unittest.TestCase):
    """"Online now" when its list could not load (players-failed): a quiet
    grey line with "Try again", the Server Tracker link under it; the spinner
    has stopped and nothing is announced. Seven of nine chose the quiet line;
    the user kept its first sentence and left retrying to the button
    (2026-10-29)."""

    def box(self) -> Node:
        return by_id(load('players-failed'), 'servers')

    def test_the_heading_stays_with_a_grey_dot(self):
        title = self.box().find('h2')
        self.assertEqual(title.text(), 'Online now')
        self.assertIn('live-dot--off', title.find(cls='live-dot').classes)

    def test_the_spinner_has_stopped(self):
        self.assertEqual(self.box().find_all(cls='spinner'), [])
        self.assertEqual(self.box().find_all(cls='loading-line'), [])

    def test_one_quiet_line_says_it_and_offers_to_try_again(self):
        line = self.box().find('p', 'failed-line')
        self.assertEqual(line.text(), 'Could not load who is online. Try again')
        button = line.find('button')
        self.assertEqual(button.attrs.get('type'), 'button')
        self.assertEqual(button.text(), 'Try again')

    def test_no_box_no_colour_no_icon(self):
        self.assertEqual(self.box().find_all(cls='alert'), [])
        self.assertEqual(self.box().find_all('svg'), [])

    def test_the_server_tracker_stays_where_the_loaded_box_has_it(self):
        note = self.box().find('p', 'online__note')
        self.assertEqual(note.text(), 'Server Tracker')
        self.assertEqual(note.find('a').attrs.get('href'), '#servers-all')

    def test_nothing_is_announced(self):
        for node in [self.box(), *self.box().find_all()]:
            self.assertNotIn('aria-live', node.attrs)
            self.assertNotIn(node.attrs.get('role'), ('status', 'alert'))

    def test_the_rest_is_the_players_page(self):
        def heads(name):
            return [h.text() for h in load(name).find('main').find_all('h2')]
        self.assertEqual(heads('players-failed'), heads('players'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/players-failed.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class PlayersOfflineTest(unittest.TestCase):
    """"Online now" on a page opened without a connection (players-offline):
    the failed line with the reason, "Try again", no Server Tracker link and
    no note at the top; nothing loads by itself, so the words promise
    nothing (the user chose C and the reason, 2026-10-30)."""

    def box(self) -> Node:
        return by_id(load('players-offline'), 'servers')

    def test_the_heading_stays_with_a_grey_dot(self):
        title = self.box().find('h2')
        self.assertEqual(title.text(), 'Online now')
        self.assertIn('live-dot--off', title.find(cls='live-dot').classes)

    def test_the_spinner_has_stopped(self):
        self.assertEqual(self.box().find_all(cls='spinner'), [])
        self.assertEqual(self.box().find_all(cls='loading-line'), [])

    def test_the_failed_line_gives_the_reason(self):
        line = self.box().find('p', 'failed-line')
        self.assertEqual(line.text(), 'Could not load who is online: no connection. Try again')
        button = line.find('button')
        self.assertEqual(button.attrs.get('type'), 'button')
        self.assertEqual(button.text(), 'Try again')

    def test_no_server_tracker_link(self):
        self.assertEqual(self.box().find_all('a'), [])

    def test_no_box_no_colour_no_icon(self):
        self.assertEqual(self.box().find_all(cls='alert'), [])
        self.assertEqual(self.box().find_all('svg'), [])

    def test_nothing_is_announced(self):
        for node in [self.box(), *self.box().find_all()]:
            self.assertNotIn('aria-live', node.attrs)
            self.assertNotIn(node.attrs.get('role'), ('status', 'alert'))

    def test_no_note_at_the_top(self):
        def alerts(name):
            return len(load(name).find('main').find_all(cls='alert'))
        self.assertEqual(alerts('players-offline'), alerts('players'))

    def test_the_rest_is_the_players_page(self):
        def heads(name):
            return [h.text() for h in load(name).find('main').find_all('h2')]
        self.assertEqual(heads('players-offline'), heads('players'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/players-offline.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class HowLongTest(unittest.TestCase):
    """How long since a moment, for "Not updated for 8 min": the rounding of
    relative times without "ago"; never under a minute, one day is "1 day"."""

    @staticmethod
    def text(minutes: float) -> str:
        now = build.parse_iso(build.d.NOW_ISO)
        return parse(build.how_long((now - build.timedelta(minutes=minutes)).strftime('%Y-%m-%dT%H:%MZ'))).text()

    def test_minutes_hours_days(self):
        self.assertEqual(self.text(8), '8 min')
        self.assertEqual(self.text(120), '2 h')
        self.assertEqual(self.text(60 * 24), '1 day')
        self.assertEqual(self.text(60 * 24 * 3), '3 days')

    def test_never_under_a_minute(self):
        self.assertEqual(self.text(0), '1 min')

    def test_a_time_with_the_moment(self):
        self.assertEqual(parse(build.how_long('2026-09-27T19:52Z')).find('time').attrs.get('datetime'), '2026-09-27T19:52Z')


class PlayersStaleTest(unittest.TestCase):
    """"Online now" when the connection was lost after the list loaded
    (players-stale): the grey dot, one quiet line right under the heading
    saying how long the list has not been updated, with "Try again"; the list
    stays. Eight of nine chose the line on top; the user took it, with the
    minutes (2026-10-30)."""

    def box(self) -> Node:
        return by_id(load('players-stale'), 'servers')

    def test_the_dot_turns_grey(self):
        self.assertIn('live-dot--off', self.box().find('h2').find(cls='live-dot').classes)

    def test_one_quiet_line_right_under_the_heading(self):
        first = [c for c in self.box().children if isinstance(c, Node)][1]
        self.assertEqual(first.tag, 'p')
        self.assertIn('failed-line', first.classes)
        self.assertEqual(first.text(), 'Not updated for 8 min: no connection. Try again')
        button = first.find('button')
        self.assertEqual(button.attrs.get('type'), 'button')
        self.assertEqual(button.text(), 'Try again')

    def test_the_age_counts_from_the_last_update(self):
        time = self.box().find('p', 'failed-line').find('time')
        self.assertEqual(time.attrs.get('datetime'), '2026-09-27T19:52Z')
        self.assertEqual(time.text(), '8 min')

    def test_the_list_stays(self):
        def subtitles(name):
            return [h.text() for h in by_id(load(name), 'servers').find_all('h3')]
        self.assertEqual(subtitles('players-stale'), subtitles('players'))

    def test_no_updated_line_and_no_server_tracker(self):
        self.assertEqual(self.box().find_all('p', 'online__note'), [])

    def test_no_box_no_colour_no_icon(self):
        self.assertEqual(self.box().find_all(cls='alert'), [])
        self.assertEqual(self.box().find('p', 'failed-line').find_all('svg'), [])

    def test_nothing_is_announced(self):
        for node in [self.box(), *self.box().find_all()]:
            self.assertNotIn('aria-live', node.attrs)
            self.assertNotIn(node.attrs.get('role'), ('status', 'alert'))

    def test_the_rest_is_the_players_page(self):
        def heads(name):
            return [h.text() for h in load(name).find('main').find_all('h2')]
        self.assertEqual(heads('players-stale'), heads('players'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/players-stale.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class PlayersServerSilentTest(unittest.TestCase):
    """"Online now" when a game server does not answer (players-server-silent):
    one quiet line like an empty server, "no answer for 18 min"; no count, no
    names, no "?". Four of nine picked the line, four the proposal's "?";
    the user took the line as rated (2026-10-30)."""

    def box(self) -> Node:
        return by_id(load('players-server-silent'), 'servers')

    def line(self) -> Node:
        return next(p for p in self.box().find_all('p', 'online-group--empty')
                    if p.find(cls='online-group__name').text() == 'Owl CTF 2')

    def test_one_quiet_line_like_an_empty_server(self):
        self.assertEqual(self.line().text(), 'Owl CTF 2 league.bzflag.example:5155 no answer for 18 min')

    def test_the_age_counts_from_the_last_answer(self):
        time = self.line().find('time')
        self.assertEqual(time.attrs.get('datetime'), '2026-09-27T19:42Z')
        self.assertEqual(time.text(), '18 min')

    def test_no_count_no_names_no_question_mark(self):
        self.assertEqual(self.line().find_all(cls='count'), [])
        self.assertEqual(self.line().find_all(cls='player-chip'), [])
        self.assertNotIn('?', self.box().text())

    def test_the_rest_of_the_box_stays(self):
        def subtitles(name):
            return [h.text() for h in by_id(load(name), 'servers').find_all('h3')]
        self.assertEqual(subtitles('players-server-silent'), subtitles('players'))
        self.assertEqual(self.box().find('p', 'online__note').text(), 'Updated 1 min ago · Server Tracker')
        self.assertNotIn('live-dot--off', self.box().find('h2').find(cls='live-dot').classes)

    def test_nothing_is_announced(self):
        for node in [self.box(), *self.box().find_all()]:
            self.assertNotIn('aria-live', node.attrs)
            self.assertNotIn(node.attrs.get('role'), ('status', 'alert'))

    def test_the_rest_is_the_players_page(self):
        def heads(name):
            return [h.text() for h in load(name).find('main').find_all('h2')]
        self.assertEqual(heads('players-server-silent'), heads('players'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/players-server-silent.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class PlayersGuestTest(unittest.TestCase):
    """"Online now" with a callsign on a game server that matches no league
    account (players-guest): a card like the others, after them, with a grey
    "?", the name without a link, and "no league account"; the server counts
    it. Five of nine picked the card; all nine asked for "no league account"
    (the user, 2026-10-30)."""

    def practice(self) -> Node:
        return by_id(load('players-guest'), 'server-3').parent

    def guest(self) -> Node:
        return self.practice().find(cls='player-chip--guest')

    def test_the_server_counts_everyone_on_it(self):
        self.assertEqual(by_id(load('players-guest'), 'server-3').text(), 'Practice 2 playing')

    def test_a_card_after_the_league_players(self):
        cards = self.practice().find_all(cls='player-chip')
        self.assertEqual([c.find(cls='player-chip__name').text() for c in cards], ['blinkfast', 'roadkill'])
        self.assertEqual(['player-chip--guest' in c.classes for c in cards], [False, True])

    def test_a_grey_question_mark_instead_of_an_initial(self):
        avatar = self.guest().find(cls='avatar')
        self.assertEqual(avatar.text(), '?')
        self.assertIn('avatar--guest', avatar.classes)
        self.assertEqual(avatar.attrs.get('aria-hidden'), 'true')

    def test_the_name_without_a_link(self):
        self.assertEqual(self.guest().find_all('a'), [])
        self.assertEqual(self.guest().find(cls='player-chip__name').text(), 'roadkill')

    def test_no_league_account_and_no_team(self):
        self.assertEqual(self.guest().find(cls='player-chip__where').text(), 'no league account')
        self.assertEqual(self.guest().find_all(cls='player-chip__team'), [])

    def test_a_callsign_from_the_game_is_escaped(self):
        box = build.online_box('player', guests={'Practice': ['<b>x</b>']})
        self.assertIn('&lt;b&gt;x&lt;/b&gt;', box)
        self.assertNotIn('<b>x</b>', box)

    def test_the_other_servers_stay(self):
        def subtitles(name):
            return [h.text() for h in by_id(load(name), 'servers').find_all('h3') if not h.text().startswith('Practice')]
        self.assertEqual(subtitles('players-guest'), subtitles('players'))

    def test_the_rest_is_the_players_page(self):
        def heads(name):
            return [h.text() for h in load(name).find('main').find_all('h2')]
        self.assertEqual(heads('players-guest'), heads('players'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/players-guest.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class PageHeadLoadingTest(unittest.TestCase):
    """The buttons in a page head depend on who you are and load after the
    page: until then the head shows none and no loading line, as a visitor
    sees it (team-visitor); eight of nine chose so (the user, 2026-10-29)."""

    def test_no_page_head_shows_a_loading_line(self):
        for path in sorted((build.ROOT / 'daylight' / 'pages').glob('*.html')):
            if path.name.startswith('mockup-'):
                continue
            with self.subTest(page=path.stem):
                for head in load(path.stem).find_all('header', 'page-head'):
                    self.assertIsNone(head.find(cls='loading-line'))
                    self.assertIsNone(head.find(cls='spinner'))

    def test_before_the_buttons_the_team_head_is_the_visitors(self):
        head = load('team-visitor').find('header', 'team-head')
        self.assertIsNone(head.find(cls='page-head__actions'))
        self.assertEqual(head.find('h1').text(), load('team-captain').find('header', 'team-head').find('h1').text())


class TeamActionsFailedTest(unittest.TestCase):
    """The captain's team page when the head buttons could not load
    (team-actions-failed): the quiet line of the failed boxes in the
    buttons' place, so a missing Edit never reads as lost rights; all nine
    chose it, the user the words "what you can do here" (2026-10-29)."""

    def head(self) -> Node:
        return load('team-actions-failed').find('header', 'team-head')

    def test_one_quiet_line_in_the_buttons_place(self):
        line = self.head().find(cls='page-head__actions').find('p', 'failed-line')
        self.assertEqual(line.text(), 'Could not load what you can do here. Try again')
        self.assertEqual(line.find('button').attrs.get('type'), 'button')

    def test_try_again_is_named_for_its_part(self):
        # Two "Try again" on one page differ for screen readers (the user, 2026-11-27).
        button = self.head().find(cls='page-head__actions').find('button')
        self.assertEqual(button.attrs.get('aria-label'), 'Try again: what you can do here')

    def test_no_button_but_try_again(self):
        labels = [n.text() for n in self.head().find_all() if 'btn' in n.classes]
        self.assertEqual(labels, ['Try again'])

    def test_no_box_no_colour_no_icon(self):
        actions = self.head().find(cls='page-head__actions')
        self.assertEqual(actions.find_all(cls='alert'), [])
        self.assertEqual(actions.find_all('svg'), [])

    def test_nothing_is_announced(self):
        for node in [self.head(), *self.head().find_all()]:
            self.assertNotIn('aria-live', node.attrs)
            self.assertNotIn(node.attrs.get('role'), ('status', 'alert'))

    def test_the_rest_is_the_captains_page(self):
        def heads(name):
            return [h.text() for h in load(name).find('main').find_all('h2')]
        self.assertEqual(heads('team-actions-failed'), heads('team-captain'))

    def test_a_visitor_never_gets_the_line(self):
        self.assertIsNone(load('team-visitor').find(cls='failed-line'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/team-actions-failed.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class TeamInvitationsFailedTest(unittest.TestCase):
    """The captain's team page when the pending invitations could not load
    (team-invitations-failed): the section keeps its heading, the quiet line
    of the other failed parts stands in its panel (the user, 2026-10-29)."""

    def section(self) -> Node:
        return by_id(load('team-invitations-failed'), 'team-invitations-title').parent.parent

    def test_the_heading_stays(self):
        self.assertEqual(self.section().find('h2').text(), 'Pending invitations')

    def test_one_quiet_line_offers_to_try_again(self):
        line = self.section().find('p', 'failed-line')
        self.assertEqual(line.text(), 'Could not load the invitations. Try again')
        self.assertEqual(line.find('button').attrs.get('type'), 'button')

    def test_try_again_is_named_for_its_part(self):
        button = self.section().find('p', 'failed-line').find('button')
        self.assertEqual(button.attrs.get('aria-label'), 'Try again: the invitations')

    def test_no_list_no_revoke(self):
        self.assertIsNone(self.section().find('ul', 'invitations'))
        labels = [n.text() for n in self.section().find_all() if 'btn' in n.classes]
        self.assertEqual(labels, ['Try again'])

    def test_no_box_no_colour_no_icon(self):
        self.assertEqual(self.section().find_all(cls='alert'), [])
        self.assertEqual(self.section().find_all('svg'), [])

    def test_nothing_is_announced(self):
        for node in [self.section(), *self.section().find_all()]:
            self.assertNotIn('aria-live', node.attrs)
            self.assertNotIn(node.attrs.get('role'), ('status', 'alert'))

    def test_the_rest_is_the_captains_page(self):
        def heads(name):
            return [h.text() for h in load(name).find('main').find_all('h2')]
        self.assertEqual(heads('team-invitations-failed'), heads('team-captain'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/team-invitations-failed.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


def spoken(node: Node) -> str:
    """The text a screen reader reads: without parts marked aria-hidden,
    spaces kept where the markup has them."""
    def raw(n: Node) -> str:
        return ''.join(c if isinstance(c, str) else raw(c) for c in n.children
                       if isinstance(c, str) or c.attrs.get('aria-hidden') != 'true')
    return ' '.join(raw(node).split())


class AccountMenuTest(unittest.TestCase):
    """The avatar opens the account menu on every width: who is signed in,
    the own profile, the own team, the team invitations, and Log out. It replaces the footer's
    "Signed in as player · Log out" (the user, 2026-11-06)."""

    def header(self, name: str = 'home') -> Node:
        return load(name).find('header', 'site-header')

    def menu(self, name: str = 'home') -> Node:
        return self.header(name).find(cls='account-menu')

    def entries(self, name: str) -> list[tuple[str, str]]:
        return [(spoken(a), a.attrs['href']) for a in self.menu(name).find('ul').find_all('a')]

    def signed_in_pages(self) -> list[str]:
        return sorted(p.stem for p in PAGES_DIR.glob('*.html') if 'class="account__name"' in p.read_text())

    def test_the_footer_says_nothing_about_the_session(self):
        for path in sorted(PAGES_DIR.glob('*.html')):
            with self.subTest(page=path.stem):
                footer = load(path.stem).find('footer', 'site-footer')
                if footer is not None:
                    self.assertNotIn('Signed in as', footer.text())
                    self.assertNotIn('Log out', footer.text())

    def test_the_footer_has_no_powered_by_line(self):
        # As in the app (the user, 2026-12-16): the band already names the site.
        for path in sorted(PAGES_DIR.glob('*.html')):
            with self.subTest(page=path.stem):
                footer = load(path.stem).find('footer', 'site-footer')
                if footer is not None:
                    self.assertNotIn('powered by', footer.text())

    def test_the_footer_starts_with_the_pages_the_league_wrote(self):
        # Rules and FAQ first; only admins see the ones without a text (the user, 2026-12-25).
        for path in sorted(PAGES_DIR.glob('*.html')):
            with self.subTest(page=path.stem):
                page = load(path.stem)
                nav = page.find('footer', 'site-footer').find('nav')
                self.assertEqual(nav.attrs['aria-label'], 'League pages')
                admin = page.find(cls='account__name') is not None and page.find(cls='account__name').text() == 'admin'
                self.assertEqual([li.text() for li in nav.find_all('li')],
                                 ['Rules', 'FAQ empty', 'Contact', 'Links'] if admin else ['Rules', 'Contact', 'Links'])

    def test_below_them_the_footer_names_the_zone_of_the_times(self):
        # As in the app (the user, 2026-12-16): the zone every time on the page
        # is shown in; who is signed in can change it.
        signed_in = set(self.signed_in_pages())
        for path in sorted(PAGES_DIR.glob('*.html')):
            with self.subTest(page=path.stem):
                meta = load(path.stem).find('div', 'footer-meta')
                if meta is None:
                    continue
                zone = next((c for c in meta.children if not isinstance(c, str)), None)
                self.assertIn('footer-meta__zone', zone.classes)
                self.assertTrue(zone.text().startswith('Times in Europe / Berlin (UTC+2)'), zone.text())
                links = [a.text() for a in zone.find_all('a')]
                self.assertEqual(links, ['Change'] if path.stem in signed_in else [])

    def test_the_avatar_is_the_button_that_opens_it(self):
        button = self.header().find(cls='account__user')
        self.assertEqual((button.tag, button.attrs.get('type')), ('button', 'button'))
        self.assertEqual((button.attrs['aria-expanded'], button.attrs['aria-controls']), ('false', 'account-menu'))
        self.assertEqual(self.menu().attrs.get('id'), 'account-menu')
        self.assertIn('hidden', self.menu().attrs)

    def test_the_button_names_the_callsign(self):
        # On phones only the avatar shows; the name must still carry the callsign.
        for name, callsign in (('home', 'player'), ('team-captain', 'candido.herzog'), ('player-admin', 'admin')):
            with self.subTest(page=name):
                button = self.header(name).find(cls='account__user')
                self.assertEqual(button.attrs.get('aria-label'), f'{callsign}, your account')
                self.assertEqual(button.find(cls='account__name').text(), callsign)

    def test_it_says_who_is_signed_in(self):
        self.assertEqual(self.menu().find(cls='account-menu__signed').text(), 'Signed in as player')

    def test_profile_team_and_log_out(self):
        self.assertEqual(self.entries('home'), [('My profile', 'player-self.html'),
                                                ('My team, Treutel-Olson', 'team.html'),
                                                ('Team invitations', 'invitations.html'),
                                                ('E-mail notifications', 'email-notifications.html'), ('Log out', '#logout')])

    def test_another_team_links_its_page(self):
        self.assertIn(('My team, Leffler-Stark', '#team'), self.entries('player'))

    def test_team_invitations_always_show(self):
        # A fixed entry, also with no invitation open (the user, 2026-11-06).
        for name in self.signed_in_pages():
            with self.subTest(page=name):
                self.assertIn(('Team invitations', 'invitations.html'), self.entries(name))

    def test_without_a_team_no_team_entry(self):
        self.assertEqual(self.entries('player-admin'), [('My profile', '#profile'), ('Team invitations', 'invitations.html'),
                                                       ('E-mail notifications', 'email-notifications.html'),
                                                       ('Maps', 'maps.html'), ('Pages', 'pages.html'), ('Log out', '#logout')])

    def test_only_admins_have_the_pages(self):
        for name in self.signed_in_pages():
            with self.subTest(page=name):
                admin = self.header(name).find(cls='account__name').text() == 'admin'
                self.assertEqual(('Pages', 'pages.html') in self.entries(name), admin)

    def test_only_those_who_correct_matches_have_the_maps(self):
        for name in self.signed_in_pages():
            with self.subTest(page=name):
                corrects = self.header(name).find(cls='account__name').text() in ('admin', 'referee')
                self.assertEqual(('Maps', 'maps.html') in self.entries(name), corrects)

    def test_every_signed_in_page_has_one_log_out(self):
        for name in self.signed_in_pages():
            with self.subTest(page=name):
                page = load(name)
                self.assertIsNotNone(page.find(cls='account-menu'))
                self.assertEqual([a.text() for a in page.find_all('a') if a.text() == 'Log out'], ['Log out'])

    def test_a_visitor_has_no_menu(self):
        self.assertIsNone(self.header('team-visitor').find(cls='account-menu'))

    def test_the_open_menu_is_in_the_reference(self):
        button = self.header('home-account-open').find(cls='account__user')
        self.assertEqual(button.attrs['aria-expanded'], 'true')
        self.assertNotIn('hidden', self.menu('home-account-open').attrs)
        self.assertIn('href="pages/home-account-open.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class HomeAccountRememberedTest(unittest.TestCase):
    """The header before the check answers who you are (home-account-
    remembered): the browser shows the name it remembered from the last
    visit at once, the unread count only after the check; seven of nine
    chose remembering, the user the name alone (2026-10-29)."""

    def header(self, name: str = 'home-account-remembered') -> Node:
        return load(name).find('header', 'site-header')

    def test_the_remembered_name_shows_at_once(self):
        self.assertEqual(self.header().find(cls='account__name').text(), 'player')

    def test_no_unread_count_before_the_check(self):
        inbox = self.header().find('a', 'account__inbox')
        self.assertEqual(inbox.attrs['aria-label'], 'Messages')
        self.assertIsNone(inbox.find(cls='account__count'))

    def test_after_the_check_the_count_shows(self):
        self.assertEqual(self.header('home').find(cls='account__count').text(), '2')

    def test_with_nothing_remembered_it_is_login(self):
        # Almost always a visitor; the same as without JavaScript.
        self.assertIsNotNone(self.header('team-visitor').find('a', 'account__login'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/home-account-remembered.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class HomeUnreadFailedTest(unittest.TestCase):
    """The header when the unread count could not load (home-unread-failed):
    a grey "?" where the count goes, so it never reads as "nothing new"; six
    of nine chose it, the user too (2026-10-29)."""

    def inbox(self, name: str = 'home-unread-failed') -> Node:
        return load(name).find('header', 'site-header').find('a', 'account__inbox')

    def test_a_question_mark_where_the_count_goes(self):
        count = self.inbox().find(cls='account__count')
        self.assertEqual(count.text(), '?')
        self.assertIn('account__count--unknown', count.classes)
        self.assertEqual(count.attrs.get('aria-hidden'), 'true')

    def test_its_name_says_it_could_not_check(self):
        self.assertEqual(self.inbox().attrs['aria-label'], 'Messages, could not check for new ones')

    def test_it_differs_from_nothing_unread(self):
        self.assertIsNone(self.inbox('messages-all-read').find(cls='account__count'))
        self.assertNotEqual(self.inbox().attrs['aria-label'], self.inbox('messages-all-read').attrs['aria-label'])

    def test_the_name_is_known(self):
        self.assertEqual(load('home-unread-failed').find('header', 'site-header').find(cls='account__name').text(), 'player')

    def test_the_rest_is_the_home_page(self):
        def heads(name):
            return [h.text() for h in load(name).find('main').find_all('h2')]
        self.assertEqual(heads('home-unread-failed'), heads('home'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/home-unread-failed.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class PageTitleTest(unittest.TestCase):
    """The browser's tab says what the heading says, as in the app (2026-12-27):
    whoever has several matches open tells them apart."""

    def test_matches_and_questions_are_named_as_their_heading(self):
        names = ['match', 'match-3', 'match-6', 'match-late', 'match-delete', 'team-deactivate', 'player-invite', 'page-delete']
        for name in names:
            with self.subTest(page=name):
                page = load(name)
                self.assertEqual(page.find('title').text(), f'{page.find("h1").text()} · Owl League')


class RegionNameTest(unittest.TestCase):
    """What a screen reader hears of a page's parts, as in the app (2026-12-27)."""

    def test_no_region_repeats_the_heading_of_the_page(self):
        for page in sorted(PAGES_DIR.glob('*.html')):
            with self.subTest(page=page.stem):
                found = load(page.stem)
                names = [section.attrs.get('aria-label') for section in found.find_all('section')]
                self.assertNotIn(found.find('h1').text(), names)

    def test_the_teams_of_the_match_form_are_a_group(self):
        for name in ('match-create', 'match-edit-3'):
            group = load(name).find(cls='sides-form')
            self.assertEqual((group.attrs.get('role'), group.attrs.get('aria-label')), ('group', 'Teams and scores'))


class ReaderTimesTest(unittest.TestCase):
    """Times stand in the zone the footer names, as the browser writes them in
    the app (the user, 2026-12-26). What people write keeps its own zone."""

    def test_a_time_moves_to_berlin_in_summer_and_in_winter(self):
        for utc, date, clock in (('Sat 26 Sep, 19:30 UTC', 'Sat 26 Sep,', '21:30\u00a0UTC+2'),
                                 ('Sat, 26 Sep 2026, 19:30 UTC', 'Sat, 26 Sep 2026,', '21:30\u00a0UTC+2'),
                                 ('Wed 31 Dec 2025, 18:00 UTC', 'Wed 31 Dec 2025,', '19:00\u00a0UTC+1'),
                                 ('Tue 20 Jan, 18:00 UTC', 'Tue 20 Jan,', '19:00\u00a0UTC+1')):
            self.assertEqual(
                build.reader_times(f'<time datetime="x">{utc}</time>'),
                f'<time datetime="x"><span class="when__part when__part--date">{date}</span>'
                f' <span class="when__part when__part--clock">{clock}</span></time>')

    def test_a_date_with_a_clock_reads_as_before(self):
        """Its two parts stand in the page with one space between."""
        written = build.reader_times('<time datetime="x">Sat 26 Sep, 19:30 UTC</time>')
        self.assertEqual(re.sub(r'<[^>]+>', '', written), 'Sat 26 Sep, 21:30\u00a0UTC+2')

    def test_a_mark_after_a_date_in_two_parts_stays_on_its_line(self):
        written = build.reader_times('<p>Played <time datetime="x">Sat 26 Sep, 19:30 UTC</time>, fun match.</p>')
        self.assertRegex(written, r'<span class="nobr"><time datetime="x">.*</time>,</span> fun match')

    def test_only_times_of_the_website_move(self):
        text = '<p>Saturday, 26 Sep, 19:30 UTC on Owl CTF</p><time>3 days ago</time><time>26 Sep</time>'
        self.assertEqual(build.reader_times(text), text)

    def test_a_time_that_would_change_its_day_stops_the_build(self):
        with self.assertRaises(ValueError):
            build.reader_times('<time>Sat 26 Sep, 22:30 UTC</time>')

    def test_no_page_shows_a_time_in_utc(self):
        for page in sorted(PAGES_DIR.glob('*.html')):
            for time in load(page.stem).find_all('time'):
                self.assertNotRegex(time.text(), r'UTC$', page.name)

    def test_the_zone_stays_on_the_line_of_its_clock_time(self):
        for page in sorted(PAGES_DIR.glob('*.html')):
            self.assertNotRegex(page.read_text(), r'<time[^>]*>(?:[^<]|</?span[^>]*>)*\d\d:\d\d UTC', page.name)
        self.assertIn('22:00\u00a0UTC+2 for them now', (PAGES_DIR / 'player.html').read_text())


class HomeLoadingTest(unittest.TestCase):
    """"Your team" on the home page before it arrives (home-loading): the box
    with a spinner and "Loading…", as "Online now"; eight of nine chose it
    (the user, 2026-10-29). "Loading…" alone since 2026-11-27: "your team"
    is untrue for a player without one, and the heading names the part. The
    viewer's team is not yet marked in "Latest results"."""

    def page(self) -> Node:
        return load('home-loading')

    def box(self) -> Node:
        return by_id(self.page(), 'home-your-team-title').parent.parent

    def test_the_box_says_it_loads(self):
        line = self.box().find('p', 'loading-line')
        self.assertEqual(line.text(), 'Loading…')
        self.assertEqual(line.find('span', 'spinner').attrs.get('aria-hidden'), 'true')

    def test_it_holds_the_box(self):
        self.assertIsNotNone(self.box().find('div', 'your-team'))
        self.assertIsNone(self.box().find(cls='your-team__head'))

    def test_no_team_is_marked_yet(self):
        results = by_id(self.page(), 'home-results-title').parent.parent
        self.assertIsNone(results.find(cls='your-team-label'))
        self.assertEqual([r for r in results.find_all('tr') if 'is-your-team' in r.classes], [])

    def test_the_arrival_is_not_announced(self):
        self.assertNotIn('aria-live', self.box().attrs)

    def test_once_loaded_the_team_is_marked(self):
        self.assertIsNotNone(load('home').find(cls='your-team-label'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/home-loading.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class HomeShortTeamTest(unittest.TestCase):
    """"Your team" on phones and tablets is a short block, so "Latest
    results" stays in place while it loads (the user, 2026-12-26): name,
    rating, rank, the record in a line, the last match, and a link to the
    rest, which only wide screens show here (test_sections.mjs)."""

    def summary(self) -> Node:
        return load('home').find('div', 'your-team__summary')

    def test_the_record_and_the_last_match_in_a_line_each(self):
        lines = [p.text() for p in self.summary().find_all('p')]
        self.assertEqual(lines, ['9 won · 2 drawn · 3 lost', 'Last match: 1st of 3, not rated', 'Rating history and matches'])

    def test_a_rated_match_says_its_change(self):
        self.assertEqual(parse(build.last_match_line('Won 5:3 against Leffler-Stark', 14, 1260)).text(), 'Last match: won 5:3, up+14')

    def test_the_link_leads_to_the_team_page(self):
        self.assertEqual(self.summary().find('a').attrs.get('href'), '#team')

    def test_the_full_numbers_are_one_part(self):
        details = load('home').find('div', 'your-team__details')
        for cls in ('stats', 'rline', 'ledger', 'your-team__more'):
            self.assertIsNotNone(details.find(cls=cls), cls)


class HomeFailedTest(unittest.TestCase):
    """"Your team" when it could not load (home-failed): the quiet line of
    "Online now" with "Try again", then the loaded box's own link to the team
    page; five of nine chose the link, all nine the quiet look (the user,
    2026-10-29). The viewer's team is not marked in "Latest results"."""

    def page(self) -> Node:
        return load('home-failed')

    def box(self) -> Node:
        return by_id(self.page(), 'home-your-team-title').parent.parent

    def test_the_spinner_has_stopped(self):
        self.assertEqual(self.box().find_all(cls='spinner'), [])
        self.assertEqual(self.box().find_all(cls='loading-line'), [])

    def test_one_quiet_line_says_it_and_offers_to_try_again(self):
        line = self.box().find('p', 'failed-line')
        self.assertEqual(line.text(), 'Could not load your team. Try again')
        self.assertEqual(line.find('button').attrs.get('type'), 'button')

    def test_try_again_is_named_for_its_part(self):
        button = self.box().find('p', 'failed-line').find('button')
        self.assertEqual(button.attrs.get('aria-label'), 'Try again: your team')

    def test_no_box_no_colour_no_icon(self):
        self.assertEqual(self.box().find_all(cls='alert'), [])
        self.assertEqual(self.box().find_all('svg'), [])

    def test_the_way_out_is_the_loaded_boxs_own_link(self):
        def more(name):
            box = by_id(load(name), 'home-your-team-title').parent.parent
            link = box.find('p', 'your-team__more').find('a')
            return link.text(), link.attrs.get('href')
        self.assertEqual(more('home-failed'), ('Treutel-Olson: team page', '#team'))
        self.assertEqual(more('home-failed'), more('home'))

    def test_nothing_else_of_the_box(self):
        self.assertIsNone(self.box().find(cls='your-team__head'))
        self.assertEqual(self.box().find_all('table'), [])

    def test_no_team_is_marked(self):
        results = by_id(self.page(), 'home-results-title').parent.parent
        self.assertIsNone(results.find(cls='your-team-label'))
        self.assertEqual([r for r in results.find_all('tr') if 'is-your-team' in r.classes], [])

    def test_nothing_is_announced(self):
        for node in [self.box(), *self.box().find_all()]:
            self.assertNotIn('aria-live', node.attrs)
            self.assertNotIn(node.attrs.get('role'), ('status', 'alert'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/home-failed.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class PlayersNobodyOnlineTest(unittest.TestCase):
    """"Online now" when nobody is online (players-nobody-online, seen by a
    visitor): one sentence and a grey dot; nine people chose it over a 0
    above an empty list (the user, 2026-10-27)."""

    def page(self) -> Node:
        return load('players-nobody-online')

    def box(self) -> Node:
        return by_id(self.page(), 'servers')

    def test_it_says_nobody_is_online(self):
        line = self.box().find('p', 'online__empty')
        self.assertEqual(line.text(), 'Nobody is online right now. The player list below shows when each player was last seen.')
        self.assertEqual(line.find('a').attrs.get('href'), '#all-players')

    def test_the_dot_is_grey(self):
        self.assertIn('live-dot--off', self.box().find(cls='live-dot').classes)

    def test_a_visitor_sees_no_servers(self):
        # The servers are for those who may open the server tracker (the user, 2026-12-11).
        self.assertEqual(self.box().find_all('p', 'online-group--empty'), [])
        self.assertIsNone(self.box().find(cls='online__note'))
        self.assertEqual(self.box().text(), 'Online now Nobody is online right now. The player list below shows when each player was last seen.')

    def test_nobody_was_here_just_now(self):
        seen = [c.text() for c in self.page().find_all('td', 'col-seen')]
        self.assertTrue(seen)
        self.assertFalse([s for s in seen if s == 'just now' or 'min' in s], seen)

    def test_the_players_page_with_people_online_is_unchanged(self):
        box = by_id(load('players'), 'servers')
        self.assertIsNone(box.find('p', 'online__empty'))
        self.assertNotIn('live-dot--off', box.find(cls='live-dot').classes)

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/players-nobody-online.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class PlayersListOrderTest(unittest.TestCase):
    """Most recently seen first, and every column sorts the whole list (the
    user, 2026-12-12). The hidden caption names the list, the line above it
    the order."""

    def test_the_most_recently_seen_come_first(self):
        for name in ('players', 'players-nobody-online', 'players-only-you'):
            table = load(name).find('table', 'players-table')
            seen = [cell.find('time').attrs['datetime'] for cell in table.find('tbody').find_all('td', 'col-seen')]
            self.assertEqual(seen, sorted(seen, reverse=True), name)

    def test_every_heading_sorts(self):
        heads = load('players').find('table', 'players-table').find('thead').find_all('th')
        self.assertEqual([h.find('a', 'sort').attrs['href'] for h in heads],
                         ['?sort=callsign-asc', '?sort=team-asc', '?sort=country-asc', '?sort=rating-desc',
                          '?sort=activity-desc', '?sort=joined-desc', '?sort=seen-asc'])
        self.assertEqual([h.attrs.get('aria-sort') for h in heads], [None] * 6 + ['descending'])

    def test_the_page_says_the_order_and_what_seen_means(self):
        page = load('players')
        self.assertEqual(page.find('p', 'section-lede').text(), 'Most recently seen first; players never seen are at the end.')
        self.assertIn('Last seen is the last visit to this website.', page.find('p', 'page-head__lede').text())

    def test_the_caption_names_the_list_only(self):
        for name in ('players', 'players-nobody-online', 'players-only-you'):
            self.assertEqual(load(name).find('table', 'players-table').find('caption').text(), 'All players', name)


class PlayersSearchTest(unittest.TestCase):
    """Search on top of the player list: one field for a part of the callsign
    or the team's name, or a whole BZID, and who to show (the user,
    2026-12-14, from three drafts)."""

    FOUND = {
        'players-search': ('treutel', 'all', 'Players matching “treutel”', '4 players found. Show all players'),
        'players-search-bzid': ('60452', 'all', 'Players matching “60452”', '1 player found. Show all players'),
        'players-without-team': ('', 'without', 'Players without a team', '3 players found. Show all players'),
        'players-search-none': ('kreutz', 'without', 'No player without a team matches “kreutz”', 'Try fewer letters. Show all players'),
    }

    def form(self, name: str) -> Node:
        return load(name).find('form', 'player-search')

    def names(self, name: str) -> list[str]:
        return [a.text() for a in load(name).find_all('a', 'player-cell__name')]

    def test_the_search_is_folded_until_it_is_used(self):
        # Most come for who is around: the search waits behind one line (the user, 2026-12-15).
        fold = load('players').find('details', 'search-fold')
        self.assertNotIn('open', fold.attrs)
        self.assertEqual(fold.find('summary').text(), 'Search players')
        self.assertIsNotNone(fold.find('summary').find('svg', 'search-fold__chevron'))
        self.assertIsNotNone(fold.find('form', 'player-search'))
        for name in self.FOUND:
            self.assertIn('open', load(name).find('details', 'search-fold').attrs, name)

    def test_the_search_stands_above_online_now(self):
        main = load('players').find('main')
        found = main.find_all()
        self.assertLess(found.index(main.find('form', 'player-search')), found.index(main.find('section', 'online')))

    def test_every_control_has_a_visible_label(self):
        for name in ('players', *self.FOUND):
            form = self.form(name)
            labels = {l.attrs['for']: l.text() for l in form.find_all('label')}
            self.assertEqual(labels, {'player-q': 'Callsign, team or BZID', 'player-show': 'Show'}, name)
            self.assertEqual((form.attrs['method'], form.attrs['role']), ('get', 'search'))
            self.assertEqual([o.text() for o in form.find_all('option')], ['All', 'On a team', 'No team'])
            self.assertIn('btn--secondary', form.find('button').classes)

    def test_the_result_page_keeps_what_was_asked(self):
        for name, (text, show, *_) in self.FOUND.items():
            form = self.form(name)
            self.assertEqual(form.find('input').attrs.get('value', ''), text, name)
            chosen = [o.attrs['value'] for o in form.find_all('option') if 'selected' in o.attrs]
            self.assertEqual(chosen, [] if show == 'all' else [show], name)

    def test_the_result_page_says_what_it_shows(self):
        for name, (_, _, title, line) in self.FOUND.items():
            page = load(name)
            self.assertEqual(by_id(page, 'all-players').text(), title)
            self.assertEqual(page.find('p', 'player-search__found').text(), line)
            self.assertTrue(page.find('title').text().startswith(title), name)
            self.assertIsNone(page.find('section', 'online'), 'only the players asked for')
            self.assertIsNone(page.find('p', 'page-head__lede'), name)

    def test_the_rows_are_the_players_asked_for(self):
        self.assertEqual(self.names('players-search'), ['player', 'candido.herzog', 'vhackett', 'tankgirl'])
        self.assertEqual(self.names('players-without-team'), ['referee', 'blinkfast', 'admin'])
        self.assertEqual(self.names('players-search-none'), [])
        self.assertIsNone(load('players-search-none').find('table'))

    def test_a_player_found_by_the_bzid_shows_it(self):
        self.assertEqual(self.names('players-search-bzid'), ['Kreuzfeuer'])
        self.assertEqual(load('players-search-bzid').find('span', 'player-cell__bzid').text(), 'BZID 60452')
        self.assertIsNone(load('players-search').find('span', 'player-cell__bzid'))


class PagerLineTest(unittest.TestCase):
    """Below a list: the line in words ("Matches 201 to 250 of 517"; a screen
    reader read "1–20 of 64" as "120 of 64"), and the page links. Phones show
    the first, the current and the last page with "…" between, and Previous
    and Next as arrows; wide screens add the pages beside the current one and
    the words (the user, 2026-12-15: draft 1, as GOV.UK's pattern)."""

    def test_every_pager_line_names_its_list_in_words(self):
        lines = {}
        for path in sorted(PAGES_DIR.glob('*.html')):
            for line in load(path.stem).find_all('p', 'pagination__status'):
                lines[path.stem] = line.text()
        self.assertGreater(len(lines), 3)
        for name, line in lines.items():
            self.assertRegex(line, r'^(Matches|Players|News|Bans) \d+ to \d+ of \d+$', name)

    def items(self, name: str) -> dict[str, list[str]]:
        """The page numbers and gaps of each row: "narrow" for phones, "wide" for the rest."""
        nav = load(name).find('nav', 'pagination')
        return {where: [li.text() for li in nav.find_all('li', f'pagination__item--{where}')] for where in ('narrow', 'wide')}

    def test_a_middle_page_shows_its_neighbours_on_wide_screens_only(self):
        self.assertEqual(self.items('matches-page-5'), {'narrow': ['1', '…', '5', '…', '56'], 'wide': ['1', '…', '4', '5', '6', '…', '56']})

    def test_the_first_page(self):
        self.assertEqual(self.items('matches'), {'narrow': ['1', '…', '56'], 'wide': ['1', '2', '…', '56']})

    def test_a_gap_of_one_page_shows_the_page(self):
        self.assertEqual(self.items('matches-page-4'), {'narrow': ['1', '…', '4', '…', '56'], 'wide': ['1', '2', '3', '4', '5', '…', '56']})

    def test_numbers_are_named_pages_and_the_current_one_is_marked(self):
        nav = load('matches-page-5').find('nav', 'pagination')
        links = nav.find_all('a', 'pagination__link')
        self.assertEqual([a.attrs.get('aria-label') for a in links if a.attrs.get('aria-label')],
                         ['Page 1', 'Page 5', 'Page 56', 'Page 1', 'Page 4', 'Page 5', 'Page 6', 'Page 56'])
        self.assertEqual([a.text() for a in links if a.attrs.get('aria-current') == 'page'], ['5', '5'])
        for gap in nav.find_all('span', 'pagination__gap'):
            self.assertEqual(gap.attrs.get('aria-hidden'), 'true')

    def test_previous_and_next_are_an_arrow_and_a_word(self):
        nav = load('matches-page-5').find('nav', 'pagination')
        steps = nav.find_all('li', 'pagination__step')
        self.assertEqual([s.find(cls='pagination__word').text() for s in steps], ['Previous', 'Next'])
        self.assertEqual([s.find('a').attrs.get('rel') for s in steps], ['prev', 'next'])
        for step in steps:
            self.assertEqual(step.find('svg').attrs.get('aria-hidden'), 'true')

    def test_on_the_first_page_previous_is_no_link(self):
        first = load('matches').find('nav', 'pagination').find_all('li', 'pagination__step')[0]
        self.assertIn('pagination__step--off', first.classes)
        self.assertIsNone(first.find('a'))
        self.assertEqual(first.find(cls='pagination__link').attrs.get('aria-disabled'), 'true')

    def test_the_specimen_lists_the_pages(self):
        index = (build.ROOT / 'daylight' / 'index.html').read_text()
        for name in ('matches-page-4', 'matches-page-5'):
            self.assertIn(f'href="pages/{name}.html"', index)


class MatchesSearchTest(unittest.TestCase):
    """The match list's search, folded behind one line: a team, optionally a
    second one it played against, a map (2026-12-28), and when (the user,
    2026-12-15, out of four drafts; folded like the player search)."""

    FOUND = {
        'matches-search': (('treutel', 'leffler', '', ''), 'Matches of “treutel” against “leffler”',
                           '2 matches found, newest first. Show all matches', [21, 20]),
        'matches-search-team': (('treutel', '', '', ''), 'Matches of teams matching “treutel”',
                                '3 matches found, newest first. Show all matches', [21, 20, 15]),
        'matches-year': (('', '', '', '2026'), 'Matches in 2026',
                         '9 matches found, newest first. Show all matches', [21, 20, 19, 18, 17, 16, 15, 14, 13]),
        'matches-month': (('', '', '', '2026-09'), 'Matches in September 2026',
                          '9 matches found, newest first. Show all matches', [21, 20, 19, 18, 17, 16, 15, 14, 13]),
        'matches-map': (('', '', 'hix', 'summer-2026'), 'Matches on hix in Summer 2026',
                        '4 matches found, newest first. Show all matches', [21, 20, 17, 14]),
        'matches-search-none': (('kreutz', '', '', ''), 'No matches of teams matching “kreutz”',
                                'Try fewer letters. Show all matches', []),
    }

    def form(self, name: str) -> Node:
        return load(name).find('form', 'match-search')

    def numbers(self, name: str) -> list[int]:
        played = {re.sub(r'<[^>]+>', '', build.reader_times(f'<time>{m[1]}</time>')).replace('\u00a0', ' '): m[0] for m in build.d.MATCH_LIST}
        return [played[row.find('time').text()] for row in load(name).find_all('tr', 'match-table__date-row')]

    def test_the_search_is_folded_until_it_is_used(self):
        fold = load('matches').find('details', 'search-fold')
        self.assertNotIn('open', fold.attrs)
        self.assertEqual(fold.find('summary').text(), 'Search matches')
        self.assertIsNotNone(fold.find('summary').find('svg', 'search-fold__chevron'))
        for name in self.FOUND:
            self.assertIn('open', load(name).find('details', 'search-fold').attrs, name)

    def test_the_search_stands_above_the_list(self):
        main = load('matches').find('main')
        found = main.find_all()
        self.assertLess(found.index(main.find('form', 'match-search')), found.index(main.find('table')))

    def test_every_control_has_a_visible_label(self):
        for name in ('matches', *self.FOUND):
            form = self.form(name)
            labels = {l.attrs['for']: l.text() for l in form.find_all('label')}
            self.assertEqual(labels, {'match-team': 'Team', 'match-against': 'Against (optional)', 'match-map': 'Map', 'match-when': 'When'}, name)
            self.assertEqual((form.attrs['method'], form.attrs['role']), ('get', 'search'))
            self.assertIn('btn--secondary', form.find('button').classes)

    def test_when_offers_any_time_the_last_twelve_months_and_each_year(self):
        options = [(o.attrs['value'], o.text()) for o in by_id(load('matches'), 'match-when').find_all('option')]
        self.assertEqual(options, [('', 'Any time'), ('last-12-months', 'Last 12 months'), ('2026', '2026'), ('2025', '2025'), ('2024', '2024')])

    def test_a_month_and_a_season_from_an_address_are_offered_too(self):
        for name, asked in (('matches-month', ('2026-09', 'September 2026', True)), ('matches-map', ('summer-2026', 'Summer 2026', True))):
            options = [(o.attrs['value'], o.text(), 'selected' in o.attrs) for o in by_id(load(name), 'match-when').find_all('option')]
            self.assertIn(asked, options)

    def test_map_offers_any_map_and_each_one_by_the_alphabet(self):
        options = [(o.attrs['value'], o.text()) for o in by_id(load('matches'), 'match-map').find_all('option')]
        self.assertEqual(options, [('', 'Any map'), ('hix', 'hix'), ('Pillbox', 'Pillbox'), ('Two Castles', 'Two Castles')])

    def test_the_result_page_keeps_what_was_asked(self):
        for name, ((team, against, where, when), *_) in self.FOUND.items():
            form = self.form(name)
            values = {i.attrs['name']: i.attrs.get('value', '') for i in form.find_all('input')}
            self.assertEqual(values, {'team': team, 'against': against}, name)
            chosen = [o.attrs['value'] for o in form.find_all('option') if 'selected' in o.attrs]
            self.assertEqual(chosen, [value for value in (where, when) if value], name)

    def test_the_result_page_says_what_it_shows(self):
        for name, (_, title, line, _numbers) in self.FOUND.items():
            page = load(name)
            self.assertEqual(by_id(page, 'matches-found-title').text(), title, name)
            self.assertEqual(by_id(page, 'matches-found-title').attrs.get('tabindex'), '-1')
            self.assertEqual(page.find('p', 'match-search__found').text(), line, name)
            self.assertTrue(page.find('title').text().startswith(title), name)
            self.assertIsNone(page.find('p', 'page-head__lede'), name)

    def test_the_rows_are_the_matches_asked_for(self):
        for name, (*_, numbers) in self.FOUND.items():
            self.assertEqual(self.numbers(name), numbers, name)
        self.assertIsNone(load('matches-search-none').find('table'))

    def test_a_year_links_its_months(self):
        months = load('matches-year').find('nav', 'match-search__months')
        self.assertEqual(months.attrs.get('aria-label'), 'Months of 2026')
        links = months.find_all('a')
        self.assertEqual([a.text() for a in links], ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep'])
        self.assertEqual(links[-1].attrs.get('aria-label'), 'September 2026')
        self.assertIsNone(load('matches-month').find('nav', 'match-search__months'))

    def test_the_specimen_lists_the_pages(self):
        index = (build.ROOT / 'daylight' / 'index.html').read_text()
        for name in self.FOUND:
            self.assertIn(f'href="pages/{name}.html"', index)


class MapsInLatestResultsTest(unittest.TestCase):
    """The home page names the map of a match after its date (the user, 2026-12-28)."""

    def test_a_known_map_follows_the_date_and_is_no_link(self):
        for name in ('home', 'home-no-news', 'home-admin'):
            rows = load(name).find_all('tr', 'match-table__date-row')
            maps = [row.find('span', 'match-table__map') for row in rows]
            self.assertEqual([m and m.text() for m in maps], ['Map: hix', 'Map: hix', None, 'Map: Two Castles'], name)
            for m in filter(None, maps):
                self.assertIsNotNone(m.find('bdi'))
                self.assertEqual(m.find_all('a'), [])

    def test_the_match_list_does_not_name_it(self):
        for name in ('matches', 'matches-map', 'match'):
            self.assertEqual(load(name).find_all(cls='match-table__map'), [], name)


class PlayersOnlyYouOnlineTest(unittest.TestCase):
    """A signed-in player alone online is online: "Nobody else", their own
    card under "Only on this website", the dot stays green (two players asked
    for "Nobody else", the user, 2026-10-27)."""

    def page(self) -> Node:
        return load('players-only-you')

    def box(self) -> Node:
        return by_id(self.page(), 'servers')

    def test_it_says_nobody_else(self):
        self.assertEqual(self.box().find('p', 'online__empty').text(),
                         'Nobody else is online right now. The player list below shows when each player was last seen.')
        self.assertNotIn('live-dot--off', self.box().find(cls='live-dot').classes)

    def test_the_own_card_is_on_the_website(self):
        chips = by_id(self.page(), 'site-only').parent.find_all('span', 'player-chip')
        self.assertEqual([c.find('a').text() for c in chips], ['player'])
        self.assertIn('You', chips[0].text())
        self.assertEqual(len(self.box().find_all('p', 'online-group--empty')), 3)

    def test_only_the_viewer_was_here_just_now(self):
        seen = [c.text() for c in self.page().find_all('td', 'col-seen')]
        self.assertEqual([s for s in seen if s == 'just now' or 'min' in s], ['just now'])

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/players-only-you.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class OnlineNobodyOnlyOnTheWebsiteTest(unittest.TestCase):
    """People play, but nobody is only on the website: one line, no 0 above
    an empty list (the user, 2026-10-27)."""

    def test_one_line_instead_of_an_empty_list(self):
        root = parse(build.online_box('player', servers=[('league.bzflag.example:5154', 'Owl CTF', ['candido.herzog', 'vhackett'])],
                                      on_site={'candido.herzog'}))
        self.assertIsNone(by_id(root, 'site-only'))
        self.assertEqual([p.text() for p in root.find_all('p', 'online-group--empty')], ['Only on this website nobody'])
        self.assertIsNone(root.find('p', 'online__empty'))
        self.assertNotIn('live-dot--off', root.find(cls='live-dot').classes)


class HomeNoNewsTest(unittest.TestCase):
    """The home page without any news: the heading and the link stay, the
    strip says it is empty (the user, 2026-10-27)."""

    def section(self, name: str) -> Node:
        return by_id(load(name), 'news-strip-title').parent.parent

    def test_no_news_yet(self):
        news = self.section('home-no-news')
        self.assertEqual(news.find('p', 'empty').text(), 'No news yet.')
        self.assertIsNone(news.find('ol', 'news-feed'))
        link = news.find('a', 'section-head__more')
        self.assertEqual((link.text(), link.attrs.get('href')), ('All news', 'news.html'))

    def test_the_home_page_with_news_is_unchanged(self):
        self.assertIsNotNone(self.section('home').find('ol', 'news-feed'))
        self.assertIsNone(self.section('home').find('p', 'empty'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/home-no-news.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class HomeOwnTextTest(unittest.TestCase):
    """The home page with a text the league wrote, such as the one of its old
    website: it takes the place of the fixed sentence (the user, 2026-12-24)."""

    def intro(self, name: str) -> Node:
        return by_id(load(name), 'home-intro-title').parent

    def test_the_text_takes_the_place_of_the_sentence(self):
        intro = self.intro('home-own-text')
        self.assertIn('user-content', intro.find(cls='home-intro__text').classes)
        self.assertNotIn('A league website for BZFlag teams', intro.text())
        # The title and the way in stay.
        self.assertEqual(intro.find('h1').text(), self.intro('home').find('h1').text())
        self.assertEqual(intro.find(cls='home-intro__actions').text(), 'Browse teams')

    def test_its_headings_go_below_the_title(self):
        intro = self.intro('home-own-text')
        self.assertEqual(len(intro.find_all('h1')), 1)
        self.assertEqual(intro.find('h2').text(), 'How to play')

    def test_without_a_text_the_sentence_stays(self):
        self.assertEqual(self.intro('home').find('p', 'home-intro__text').text(),
                         'A league website for BZFlag teams: find a team, arrange your matches, and keep score.')

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/home-own-text.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class LeaguePagesTest(unittest.TestCase):
    """Admins write the league's own texts, near the old bzowl: "Edit" on the
    page, and one overview (the user, 2026-12-25)."""

    NAMES = ['pages', 'rules', 'rules-admin', 'rules-edit', 'rules-edit-first', 'rules-edit-conflict',
             'home-admin', 'home-text-edit', 'page-add', 'page-add-taken', 'page-rename', 'page-delete',
             'rules-rename', 'rules-version', 'rules-version-old']

    def headings(self, name: str) -> list[str]:
        return [h.text() for h in load(name).find('main').find_all('h2') if h.parent.classes[:1] == ['preview']]

    def test_the_specimen_lists_them(self):
        index = (build.ROOT / 'daylight' / 'index.html').read_text()
        for name in self.NAMES:
            with self.subTest(page=name):
                self.assertIn(f'href="pages/{name}.html"', index)

    def test_only_admins_have_the_way_in(self):
        self.assertIsNone(load('rules').find('main').find(cls='btn'))
        self.assertEqual(load('rules-admin').find('main').find(cls='btn').text(), 'Edit')
        for name, expected in (('home', ['Browse teams']), ('home-admin', ['Edit welcome text', 'Browse teams'])):
            intro = load(name).find('section', 'home-intro')
            self.assertEqual([a.text() for a in intro.find_all('a', 'btn')], expected)

    def test_the_overview_says_what_each_page_is(self):
        rows = load('pages').find('tbody').find_all('tr')
        self.assertEqual([r.find('th').find('a').text() for r in rows], ['Home', 'Rules', 'FAQ', 'Contact', 'Map list', 'Winter cup'])
        self.assertEqual([r.find(cls='league-pages__state').text() if r.find(cls='league-pages__state') else '' for r in rows],
                         ['Welcome text', '', 'Empty: only admins see the link', 'Text from the old website', '', ''])
        self.assertEqual([r.find(cls='btn').attrs['aria-label'] for r in rows][:2], ['Edit welcome text', 'Edit Rules'])

    def test_home_keeps_its_name_and_only_the_other_pages_can_be_deleted(self):
        main = load('pages').find('main')
        self.assertEqual(main.find(cls='page-head').find(cls='btn--primary').text(), 'Add page')
        # Each row has its buttons twice: under the name on phones, else in their own column.
        for place in ('th', 'td'):
            self.assertEqual([[a.text() for cell in r.find_all(place) for a in cell.find_all(cls='btn')] for r in main.find('tbody').find_all('tr')],
                             [['Edit'], ['Edit', 'Rename'], ['Edit', 'Rename']] + [['Edit', 'Rename', 'Delete']] * 3)

    def test_rules_and_faq_keep_their_address(self):
        self.assertEqual([x.text() for x in load('page-rename').find('form').find_all('label')], ['Name', 'Address'])
        self.assertEqual([x.text() for x in load('rules-rename').find('form').find_all('label')], ['Name'])
        self.assertIn('The address stays /Rules/.', by_id(load('rules-rename'), 'name-hint').text())
        self.assertIn('links to /Map-list/ stop working', by_id(load('page-rename'), 'address-hint').text())

    def test_deleting_says_what_is_lost_and_names_the_other_way(self):
        main = load('page-delete').find('main')
        self.assertEqual(main.find('ul', 'confirm__list').find_all('li')[-1].find('strong').text(), 'This cannot be undone.')
        self.assertIn('Empty its text', main.text())

    def test_an_older_version_is_brought_back_or_only_read(self):
        self.assertEqual([a.attrs['target'] for a in load('rules-edit').find('details', 'text-edit__versions').find_all('a')], ['_blank'] * 3)
        self.assertEqual(self.headings('rules-version'), ['Current text', 'Preview'])
        self.assertEqual(self.headings('rules-version-old'), ['Preview', 'Older version'])
        self.assertEqual([by_id(load(n), 'text').parent.find('label').text().split(' optional')[0] for n in ('rules-version', 'rules-version-old')],
                         ['Older version', 'Current text'])
        self.assertEqual([load(n).find('form').find('button').label() for n in ('rules-version', 'rules-version-old')],
                         ['Bring this text back', 'Save changes'])

    def test_what_stands_beside_the_field(self):
        self.assertEqual(self.headings('rules-edit'), ['Preview'])
        self.assertEqual(self.headings('rules-edit-first'), ['Preview', 'Old text'])
        self.assertEqual(self.headings('rules-edit-conflict'), ['Their text', 'Preview'])

    def test_every_box_with_a_text_is_a_named_tab_stop(self):
        for name in ('rules-edit', 'rules-edit-first', 'rules-edit-conflict', 'rules-version', 'rules-version-old', 'home-text-edit'):
            page = load(name)
            for box in page.find_all(cls='league-text'):
                with self.subTest(page=name, box=box.attrs.get('aria-labelledby')):
                    self.assertEqual((box.attrs['role'], box.attrs['tabindex']), ('region', '0'))
                    self.assertIsNotNone(by_id(page, box.attrs['aria-labelledby']))

    def test_the_second_admin_replaces_on_purpose(self):
        page = load('rules-edit-conflict')
        alert = page.find('main').find(cls='alert--error')
        self.assertIn('autofocus', alert.attrs)
        self.assertEqual(alert.find(cls='alert__title').text(), 'Your text is not saved yet')
        self.assertEqual(page.find('form').find('button').label(), 'Replace their text')
        self.assertEqual([dt.text() for dt in page.find_all('dt')], ['New lines', 'Lines that are gone'])


class TeamNewPageTest(unittest.TestCase):
    """A new team without an official match (team-new, the captain's view):
    a sentence instead of 0/0/0/0, and a rating sentence without an empty
    fold (six people chose so; the user, 2026-10-28)."""

    def page(self) -> Node:
        return load('team-new')

    def section(self, name: str, title: str) -> Node:
        return by_id(load(name), title).parent.parent

    def test_statistics_say_there_is_nothing_to_count(self):
        stats = self.section('team-new', 'team-stats-title')
        self.assertEqual(stats.find('p', 'empty').text(), 'No official two-team match yet.')
        self.assertIsNone(stats.find('dl', 'stats'))

    def test_the_rating_says_where_the_team_starts(self):
        rating = self.section('team-new', 'team-rating-title')
        self.assertEqual(rating.find('p', 'empty').text(),
                         'Owlbears stands at the start rating of 1200 until its first official two-team match.')
        self.assertIsNone(rating.find('details'))
        self.assertIsNone(rating.find('figure'))

    def test_the_new_team_is_ranked_from_its_founding(self):
        # The user, 2026-12-11; five active teams stand above 1200, the list's 16 and itself.
        self.assertEqual(self.page().find('h1').text(), 'Owlbears')
        self.assertEqual(self.page().find('p', 'team-head__meta').text(), '1200 · rank 6 of 17 · 3 members')
        self.assertNotIn('not ranked', self.page().find('main').text())

    def test_a_team_with_matches_is_unchanged(self):
        self.assertIsNotNone(self.section('team', 'team-stats-title').find('dl', 'stats'))
        self.assertIsNotNone(self.section('team', 'team-rating-title').find('details'))

    def test_recent_matches_say_there_are_none_yet(self):
        recent = self.section('team-new', 'team-matches-title')
        self.assertEqual(recent.find('h2').text(), 'Recent matches')
        self.assertEqual(recent.find('p', 'empty').text(), 'No matches yet. A match shows up here as soon as its result is recorded.')
        self.assertIsNone(recent.find('table'))

    def test_recent_matches_with_matches_are_unchanged(self):
        recent = self.section('team', 'team-matches-title')
        self.assertIsNotNone(recent.find('table'))
        self.assertIsNone(recent.find('p', 'empty'))

    def test_the_roster_removes_nobody(self):
        self.assertNotIn('Remove from team', self.page().find('main').text())

    def test_invitations_say_none_and_where_to_invite(self):
        # All nine chose the way to invite in one visible sentence (the user, 2026-10-28).
        box = self.section('team-new', 'team-invitations-title')
        empty = box.find('p', 'empty')
        # "without a team" went: anyone may be invited (the user, 2026-10-31).
        self.assertEqual(empty.text(), 'No pending invitations. To invite a player, '
                                       'open their page under Players and choose “Invite to team”.')
        self.assertEqual(empty.find('a').attrs['href'], 'players.html')
        self.assertIsNone(box.find('ul'))

    def test_invitations_with_invitations_are_unchanged(self):
        box = self.section('team-captain', 'team-invitations-title')
        self.assertIsNotNone(box.find('ul'))
        self.assertIsNone(box.find('p', 'empty'))

    def test_who_may_not_invite_reads_only_that_there_are_none(self):
        # An admin without a team has no "Invite to team" on player pages.
        html = build.invitations_block(revoke=True, invitations=[], team='Owlbears', can_invite=False)
        self.assertEqual(parse(html).find('p', 'empty').text(), 'No pending invitations.')

    def test_the_record_component_says_so_anywhere(self):
        self.assertEqual(parse(build.record_block(0, 0, 0)).find('p', 'empty').text(), 'No official two-team match yet.')

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/team-new.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class TeamEditMembersTest(unittest.TestCase):
    """Removing a member happens under Edit only, in its own section below
    the form, then on the website's confirmation page; the captain cannot be
    removed (the user, 2026-10-28)."""

    def section(self, name: str = 'team-edit') -> Node:
        return by_id(load(name), 'members-title').parent.parent

    def test_every_member_is_listed_captain_first(self):
        names = [li.attrs.get('data-player') for li in self.section().find_all('li', 'person')]
        self.assertEqual(names, [r[0] for r in build.d.TEAM_ROSTER])

    def test_every_member_but_the_captain_can_be_removed(self):
        items = self.section().find_all('li', 'person')
        removable = [li.attrs.get('data-player') for li in items if li.find('a', 'btn')]
        self.assertEqual(removable, [r[0] for r in build.d.TEAM_ROSTER if r[0] != 'candido.herzog'])

    def test_remove_names_the_member_for_screen_readers(self):
        item = next(li for li in self.section().find_all('li', 'person') if li.attrs.get('data-player') == 'vhackett')
        button = item.find('a', 'btn')
        self.assertEqual((button.text(), button.attrs.get('aria-label')), ('Remove from team', 'Remove vhackett from team'))

    def test_it_says_a_page_asks_first(self):
        self.assertEqual(self.section().find('p', 'members__note').text(),
                         'Removing a member asks you to confirm on the next page.')

    def test_it_sits_outside_the_form(self):
        self.assertIsNone(load('team-edit').find('form').find(cls='members'))

    def test_each_member_says_when_last_seen(self):
        item = next(li for li in self.section().find_all('li', 'person') if li.attrs.get('data-player') == 'vhackett')
        self.assertEqual(item.find(cls='person__also').text(), 'United States · last seen 5 min ago')


def pieces(link: Node) -> list[str]:
    """A link's text, split where it may break (<wbr>)."""
    out = ['']
    for c in link.children:
        if isinstance(c, str):
            out[-1] += c
        elif c.tag == 'wbr':
            out.append('')
        else:
            out[-1] += c.text()
    return out


class CallsignTest(unittest.TestCase):
    """A callsign breaks at its own seams first: after "." or "_", and before
    a capital that follows a small letter, with three letters or more on each
    side; in the middle of a word only when a piece does not fit. No sign is
    added, so a copied callsign stays exact. Six of nine wanted every rating
    in view, all nine the seams first (the user, 2026-10-31)."""

    def test_after_a_dot_or_an_underscore(self):
        self.assertEqual(build.callsign('candido.herzog'), 'candido.<wbr>herzog')
        self.assertEqual(build.callsign('nth_degree'), 'nth_<wbr>degree')

    def test_before_a_capital_that_follows_a_small_letter(self):
        self.assertEqual(build.callsign('xX_ThunderPyramidTeleporter_Xx'), 'xX_Thunder<wbr>Pyramid<wbr>Teleporter_Xx')
        self.assertEqual(build.callsign('KönigÖsterreich'), 'König<wbr>Österreich')

    def test_never_fewer_than_three_letters_on_a_side(self):
        for name in ('mo.otto', 'Zoë_K', 'vhackett', 'Saxifrage', 'abc.', '.abc', 'ab_cdEf'):
            self.assertEqual(build.callsign(name), name)

    def test_escaped(self):
        self.assertEqual(build.callsign('a<b>c.def'), 'a&lt;b&gt;c.<wbr>def')

    def test_a_callsign_in_a_message_has_its_seams(self):
        # The sender's chip held a message 12 px past its card at 320 px (the user, 2026-11-28).
        seen = 0
        for path in sorted(PAGES_DIR.glob('message*.html')):
            for chip in load(path.stem).find_all(cls='recipient'):
                if 'recipient--team' in chip.classes:
                    continue
                name = Node('a', {}, None)
                name.children = [c for c in chip.children if isinstance(c, str) or 'avatar' not in c.classes]
                with self.subTest(page=path.stem, callsign=name.text()):
                    seen += 1
                    self.assertEqual(len(pieces(name)), build.callsign(name.text()).count('<wbr>') + 1)
        self.assertGreater(seen, 5)
        chip = load('message-invitation').find('dl', 'message__meta').find(cls='recipient')
        self.assertEqual(pieces(chip)[-1], 'herzog')

class TeamRosterSeamsTest(unittest.TestCase):
    """The roster's callsigns may break at their seams (the user, 2026-10-31)."""

    def link(self, page: str, name: str) -> Node:
        row = next(r for r in load(page).find('table', 'roster').find('tbody').find_all('tr') if r.attrs['data-player'] == name)
        return row.find('a', 'player-cell__name')

    def test_a_callsign_with_a_seam(self):
        self.assertEqual(pieces(self.link('team', 'candido.herzog')), ['candido.', 'herzog'])

    def test_every_callsign_reads_whole(self):
        for page, roster in (('team', build.d.TEAM_ROSTER), ('team-roster-17', build.d.TEAM_ROSTER + build.d.TEAM_ROSTER_MORE)):
            for name, *_ in roster:
                self.assertEqual(self.link(page, name).text(), name)


class TeamRoster17Test(unittest.TestCase):
    """A roster of 17, one callsign of 30 characters (team-roster-17): the
    roster keeps every rating in view on a phone (the user, 2026-10-31)."""

    def rows(self) -> list[Node]:
        return load('team-roster-17').find('table', 'roster').find('tbody').find_all('tr')

    def test_seventeen_members_captain_first(self):
        names = [r.attrs['data-player'] for r in self.rows()]
        self.assertEqual(len(names), 17)
        self.assertEqual(names[0], 'candido.herzog')
        self.assertIn('xX_ThunderPyramidTeleporter_Xx', names)

    def test_the_counts_say_seventeen(self):
        doc = load('team-roster-17')
        self.assertEqual(by_id(doc, 'team-roster-title').text(), 'Roster (17)')
        self.assertIn('· 17 members', doc.find(cls='team-head__meta').text())

    def test_the_long_callsign_breaks_at_its_seams(self):
        row = next(r for r in self.rows() if r.attrs['data-player'] == 'xX_ThunderPyramidTeleporter_Xx')
        self.assertEqual(pieces(row.find('a', 'player-cell__name')), ['xX_Thunder', 'Pyramid', 'Teleporter_Xx'])


class Match6LongNamesTest(unittest.TestCase):
    """Long names in a result with many sides (match-6-long): the proposal's
    46-character team name, and the league's "Halvorson-Gulgowski" as the
    winner. A name keeps its own hyphen while it fits its line (the user,
    2026-10-31)."""

    def test_the_headline_names_the_winner(self):
        self.assertEqual(load('match-6-long').find('h1').text(), 'Halvorson-Gulgowski won 9–7 ahead of 5 other teams')

    def test_the_result_holds_both_long_names(self):
        names = [n.text() for n in load('match-6-long').find_all(cls='standing__name')]
        self.assertEqual(names[0], 'Halvorson-Gulgowski')
        self.assertIn('Schmidt-Oberhausen Flag Runners and Associates', names)

    def test_a_hyphenated_word_is_one_piece(self):
        winner = load('match-6-long').find(cls='standing__name').find(cls='nobr')
        self.assertEqual(winner.text(), 'Halvorson-Gulgowski')


class TeamMemberRemovedTest(unittest.TestCase):
    """Back on the team page after removing a member (under Edit, then the
    website's "are you sure" page): a notice says it is done, that the player
    was told in the captain's name, and how to undo it (the user, 2026-10-28)."""

    def page(self) -> Node:
        return load('team-member-removed')

    def notice(self) -> Node:
        return self.page().find('div', 'alert--success')

    def test_the_notice_follows_the_page_head(self):
        main = [c for c in self.page().find('main').children if isinstance(c, Node)]
        heads = [i for i, c in enumerate(main) if c.tag == 'header']
        self.assertIn('alert--success', main[heads[0] + 1].classes)
        self.assertEqual(self.notice().attrs.get('role'), 'status')

    def test_the_notice_says_what_happened(self):
        self.assertEqual(self.notice().find('p', 'alert__title').text(), 'vhackett was removed from Treutel-Olson')
        body = self.notice().find('div', 'alert__body').find_all('p')[1]
        self.assertEqual(body.text(), 'We sent vhackett a private message in your name. Removed by mistake? Invite them again.')
        # The title stays as it is, like a heading; the text links the player (the user, 2026-11-06).
        self.assertEqual(links(self.notice().find('p', 'alert__title')), [])
        self.assertEqual(links(body), [('vhackett', '#u'), ('private message', 'message.html')])

    def test_the_roster_no_longer_lists_them(self):
        rows = self.page().find('table', 'roster').find('tbody').find_all('tr')
        self.assertNotIn('vhackett', [r.attrs.get('data-player') for r in rows])
        self.assertIn('7 members', self.page().find('p', 'team-head__meta').text())

    def test_the_team_page_without_a_removal_has_no_notice(self):
        self.assertIsNone(load('team-captain').find('div', 'alert--success'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/team-member-removed.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class MatchDeletedTest(unittest.TestCase):
    """Back on the match list after deleting a match (on the website's "are
    you sure" page): a notice names the match by number and time, and says the
    ratings were recalculated only when the match was rated (the user,
    2026-11-26). No teams, no score, no undo."""

    @staticmethod
    def notice(name: str) -> Node:
        alerts = load(name).find('main').find_all(cls='alert')
        assert len(alerts) == 1, name
        return alerts[0]

    def test_the_notice_follows_the_page_head(self):
        main = [c for c in load('matches-match-deleted').find('main').children if isinstance(c, Node)]
        heads = [i for i, c in enumerate(main) if c.tag == 'header']
        self.assertIn('alert--success', main[heads[0] + 1].classes)
        self.assertEqual(self.notice('matches-match-deleted').attrs.get('role'), 'status')

    def test_a_rated_match_says_the_ratings_were_recalculated(self):
        notice = self.notice('matches-match-deleted')
        self.assertEqual(notice.find('p', 'alert__title').text(), 'Match #20 was deleted')
        self.assertEqual(notice.find('div', 'alert__body').find_all('p')[1].text(),
                         'It was played on Sat 26 Sep, 21:30 UTC+2. The ratings of all later matches were recalculated.')

    def test_an_unrated_match_says_only_when_it_was_played(self):
        notice = self.notice('matches-match-deleted-unrated')
        self.assertEqual(notice.find('p', 'alert__title').text(), 'Match #17 was deleted')
        self.assertEqual(notice.find('div', 'alert__body').find_all('p')[1].text(),
                         'It was played on Mon 21 Sep, 20:30 UTC+2.')

    def test_the_time_is_the_list_s_and_stays_on_one_line(self):
        # The list's form, so the admin recognises it; the browser localizes it.
        time = self.notice('matches-match-deleted').find('time')
        self.assertEqual(time.attrs.get('datetime'), '2026-09-26T19:30:00Z')
        self.assertIn('nobr', time.parent.classes)

    def test_nothing_else_is_named_or_linked(self):
        for name in ('matches-match-deleted', 'matches-match-deleted-unrated'):
            self.assertEqual(links(self.notice(name)), [])
            self.assertIsNone(self.notice(name).find('button'))

    def test_the_list_no_longer_shows_the_match(self):
        def days(name):
            return [t.text() for t in load(name).find('table', 'match-table').find_all('time')]
        self.assertIn('Sat 26 Sep, 21:30 UTC+2', days('matches'))
        self.assertNotIn('Sat 26 Sep, 21:30 UTC+2', days('matches-match-deleted'))
        self.assertNotIn('Mon 21 Sep, 20:30 UTC+2', days('matches-match-deleted-unrated'))

    def test_the_list_without_a_deletion_has_no_notice(self):
        self.assertIsNone(load('matches').find('main').find(cls='alert'))

    def test_the_specimen_lists_both(self):
        index = (build.ROOT / 'daylight' / 'index.html').read_text()
        self.assertIn('href="pages/matches-match-deleted.html"', index)
        self.assertIn('href="pages/matches-match-deleted-unrated.html"', index)


class MatchDeleteTest(unittest.TestCase):
    """The page that asks before a match is deleted (the user, 2026-12-14):
    the match as the match list shows it, who entered it, then what happens
    and the button. A rated match, a match of six teams, one without results."""
    PAGES = {'match-delete': 20, 'match-delete-6': 8, 'match-delete-no-results': 390}
    GONE = 'The match disappears from the match list and from the pages of its teams and players.'
    RATINGS = ('The ratings of its teams and players, and of all later matches, are recalculated '
               'as if it had never been played.')
    SEASON = 'The standings of its season are counted again without it.'
    FINAL = 'The match cannot be restored.'

    @staticmethod
    def effects(name: str) -> list[str]:
        return [li.text() for li in load(name).find('ul', 'confirm__list').find_all('li')]

    def test_the_heading_asks_and_the_button_answers(self):
        for name, number in self.PAGES.items():
            main = load(name).find('main')
            self.assertEqual(main.find('h1').text(), f'Delete match #{number}?')
            button = submit_buttons(load(name))[0]
            self.assertIn('btn--danger', button.classes)
            self.assertEqual(button.find('span', 'btn__label').text(), f'Delete match #{number}')
            self.assertEqual(links(main.find('div', 'form-actions')), [('Cancel', 'match-admin.html')])

    def test_the_trail_leads_through_the_match(self):
        crumbs = load('match-delete').find('nav', 'breadcrumb')
        self.assertEqual(links(crumbs), [('Matches', 'matches.html'), ('Match #20', 'match-admin.html')])

    def test_the_match_stands_before_the_question(self):
        # Teams, score, and date are read before the button can be pressed.
        column = load('match-delete').find('main').find('div', 'deactivate')
        about, box = [c for c in column.children if isinstance(c, Node)]
        self.assertIsNotNone(about.find('table', 'match-table'))
        self.assertIsNotNone(box.find('ul', 'confirm__list'))

    def test_the_match_looks_as_on_the_match_list(self):
        def row_group(name, day):
            return next(b for b in load(name).find('table', 'match-table').find_all('tbody') if day in b.text()).text()
        self.assertEqual(row_group('match-delete', 'Sat 26 Sep, 21:30 UTC+2'), row_group('matches', 'Sat 26 Sep, 21:30 UTC+2'))
        table = load('match-delete-6').find('table', 'match-table')
        self.assertEqual(table.find('caption').text(), 'The match you are about to delete')
        self.assertEqual(len(table.find('tbody').find_all('tr')), 7, 'the date and six teams')

    def test_who_entered_it_tells_two_equal_matches_apart(self):
        def entered(name):
            return load(name).find('main').find('p', 'footnote').text()
        self.assertEqual(entered('match-delete'), entered('match'))
        self.assertIn('last edited', entered('match-delete'))
        self.assertNotIn('last edited', entered('match-delete-no-results'))

    def test_it_says_only_what_deleting_this_match_does(self):
        self.assertEqual(self.effects('match-delete'), [self.GONE, self.RATINGS, self.SEASON, self.FINAL])
        # Official, so it counts in the season, but six teams are not rated.
        self.assertEqual(self.effects('match-delete-6'), [self.GONE, self.SEASON, self.FINAL])
        # On no list, and no rating or standings come from it.
        self.assertEqual(self.effects('match-delete-no-results'), [self.FINAL])

    def test_fun_matches_and_single_results_count_in_no_standings(self):
        sides = [{'team': 'Treutel-Olson', 'score': 5}, {'team': 'Leffler-Stark', 'score': 3}]
        for m in ({'type': 'fun', 'sides': sides}, {'type': 'official', 'sides': sides[:1]}):
            self.assertEqual(build.delete_effects(m), [self.GONE, f'<strong>{self.FINAL}</strong>'])

    def test_the_date_is_one_time_and_links_to_its_match(self):
        for name, target in (('match-delete', 'match.html'), ('match-delete-6', 'match-6.html')):
            date = load(name).find('table', 'match-table').find('tbody').find('th')
            self.assertEqual(len(date.find_all('time')), 1, 'a time holds no other time')
            self.assertEqual(links(date)[0][1], target)

    def test_what_cannot_be_undone_stands_out(self):
        for name in self.PAGES:
            last = load(name).find('ul', 'confirm__list').find_all('li')[-1]
            self.assertEqual(last.find('strong').text(), self.FINAL)

    def test_editing_is_offered_instead(self):
        why = load('match-delete').find('p', 'confirm__why')
        self.assertEqual(why.text(), 'Only a detail wrong? Edit the match instead.')
        self.assertEqual(links(why), [('Edit the match', 'match-create.html')])

    def test_a_match_without_results_says_so_and_when_it_was_played(self):
        main = load('match-delete-no-results').find('main')
        self.assertIsNone(main.find('table'))
        self.assertIn('Played on Sun 26 Apr, 21:00 UTC+2. No results recorded for this match.', main.text())

    def test_delete_on_the_match_page_leads_here(self):
        self.assertIn(('Delete', 'match-delete.html'), links(load('match-admin').find('div', 'match__actions')))

    def test_the_specimen_lists_them(self):
        index = (build.ROOT / 'daylight' / 'index.html').read_text()
        for name in self.PAGES:
            self.assertIn(f'href="pages/{name}.html"', index)


class TeamsInactiveNoneTest(unittest.TestCase):
    """The Inactive tab without inactive teams says so in one sentence; the
    link to deactivated teams shows only when a team is deactivated (nine
    people chose so, the user, 2026-10-28)."""

    SENTENCE = ('No inactive teams: every team played a match in the last 45 days. '
                'A team that goes 45 days without one shows up here.')

    def page(self) -> Node:
        return load('teams-inactive-none')

    def test_the_tab_stays_with_zero(self):
        tab = self.page().find('nav', 'team-tabs').find_all('a')[1]
        self.assertEqual(tab.text(), 'Inactive 0')

    def test_one_sentence_instead_of_table_and_legend(self):
        main = self.page().find('main')
        self.assertEqual(main.find('p', 'tab-lede').text(), self.SENTENCE)
        self.assertIsNone(main.find('table'))
        self.assertIsNone(main.find('details', 'legend'))

    def test_no_link_to_deactivated_teams_when_there_are_none(self):
        self.assertNotIn('Deactivated teams', self.page().find('main').text())

    def test_inactive_teams_without_deactivated_ones_have_no_link(self):
        s = build.load_system('daylight')
        _, doc = build.page_teams_inactive(s, deactivated=[])
        main = parse(doc).find('main')
        self.assertIsNotNone(main.find('table'))
        self.assertNotIn('Deactivated teams', main.text())

    def test_the_tab_with_teams_is_unchanged(self):
        main = load('teams-inactive').find('main')
        self.assertIsNotNone(main.find('table'))
        self.assertIn('Deactivated teams (1)', main.text())

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/teams-inactive-none.html"', (build.ROOT / 'daylight' / 'index.html').read_text())



class PlayersCrowdTest(unittest.TestCase):
    """"Online now" on a busy evening (players-crowd: 32 online). Above 12
    people every group is closed: its heading holds a button with the count
    and how many of the viewer's team are in it; the list waits behind it,
    found by a search in the page (the user after the nine, 2026-11-04)."""

    def box(self) -> Node:
        return load('players-crowd').find('section', 'online')

    def groups(self) -> list[Node]:
        return self.box().find_all('section', 'online-group')

    def test_thirty_two_online_in_four_groups(self):
        counts = [g.find('h3').find(cls='count').text() for g in self.groups()]
        self.assertEqual(counts, ['13', '9', '2', '8'])

    def test_each_group_heading_holds_a_closed_button(self):
        for group in self.groups():
            button = group.find('h3').find('button')
            with self.subTest(group=group.find('h3').text()):
                self.assertEqual(button.attrs.get('type'), 'button')
                self.assertEqual(button.attrs.get('aria-expanded'), 'false')
                people = by_id(group, button.attrs.get('aria-controls'))
                # On a wrapper without a display of its own: a list's flex would
                # show it again where "until-found" is unknown (Safari).
                self.assertEqual((people.tag, people.classes), ('div', ['online-group__people']))
                self.assertEqual(people.attrs.get('hidden'), 'until-found')
                self.assertIsNotNone(people.find('ul', 'chip-list'))

    def test_the_button_says_the_group_the_count_and_your_team(self):
        self.assertEqual([g.find('h3').find('button').text() for g in self.groups()],
                         ['Owl CTF 13 playing, 3 of your team', 'Owl CTF 2 9 playing', 'Practice 2 playing',
                          'Only on this website 8, you and 1 of your team'])

    def test_the_address_stays_outside_the_button(self):
        owl = self.groups()[0]
        self.assertEqual(owl.find('p', 'online-group__host').text(), 'league.bzflag.example:5154')
        self.assertNotIn('league.bzflag', owl.find('h3').find('button').text())

    def test_everyone_is_in_the_closed_lists(self):
        self.assertEqual([len(g.find_all(cls='player-chip')) for g in self.groups()], [13, 9, 2, 8])

    def test_twelve_online_stay_open_thirteen_close(self):
        names = [p[0] for p in build.d.PLAYERS] + [p[0] for p in build.d.CROWD_PLAYERS]
        for count, closed in ((12, False), (13, True)):
            box = parse(build.online_box('player', servers=[('h:1', 'Owl CTF', names[:count - 1])], on_site={names[count - 1]}))
            with self.subTest(online=count):
                self.assertEqual(box.find('button', 'online-group__toggle') is not None, closed)

    def test_a_quiet_evening_has_no_buttons(self):
        box = load('players').find('section', 'online')
        self.assertIsNone(box.find('button', 'online-group__toggle'))
        self.assertTrue(all('hidden' not in ul.attrs for ul in box.find_all('ul')))

    def test_the_page_loads_the_script_that_opens_a_group(self):
        scripts = [n.attrs.get('src') for n in load('players-crowd').find_all('script')]
        self.assertIn('../js/online-groups.js', scripts)

    def test_a_page_without_closed_groups_does_not_load_it(self):
        scripts = [n.attrs.get('src') for n in load('players').find_all('script')]
        self.assertNotIn('../js/online-groups.js', scripts)



class OnlineCallsignTest(unittest.TestCase):
    """A callsign in an "Online now" card breaks as in the roster: at its own
    seams first, in the middle of a word only when a piece does not fit
    (players-long-callsign: xX_ThunderPyramidTeleporter_Xx on Owl CTF; the
    user, 2026-11-04)."""

    def box(self) -> Node:
        return load('players-long-callsign').find('section', 'online')

    def links(self) -> dict[str, Node]:
        return {a.text(): a for a in self.box().find_all('a', 'player-chip__name')}

    def test_the_long_callsign_plays_on_owl_ctf(self):
        owl = by_id(self.box(), 'server-1').parent
        self.assertIn('xX_ThunderPyramidTeleporter_Xx', [a.text() for a in owl.find_all('a', 'player-chip__name')])

    def test_the_long_callsign_breaks_at_its_seams(self):
        self.assertEqual(pieces(self.links()['xX_ThunderPyramidTeleporter_Xx']), ['xX_Thunder', 'Pyramid', 'Teleporter_Xx'])

    def test_every_callsign_on_the_player_list_has_its_seams(self):
        for a in load('players').find('section', 'online').find_all('a', 'player-chip__name'):
            with self.subTest(callsign=a.text()):
                self.assertEqual(''.join(pieces(a)), a.text())
                self.assertEqual(len(pieces(a)), build.callsign(a.text()).count('<wbr>') + 1)

    def test_a_callsign_without_an_account_has_its_seams_too(self):
        chip = parse(build.guest_chips(['xX_ThunderPyramidTeleporter_Xx'])).find(cls='player-chip__name')
        self.assertEqual(pieces(chip), ['xX_Thunder', 'Pyramid', 'Teleporter_Xx'])


class TeamManyRatedTest(unittest.TestCase):
    """A long-running team (team-many-rated: Treutel-Olson with 64 rated
    matches since 5 Jan 2025): the line without dots, and the folded ledger
    with a choice of 20, 50, or 100 rows per page, 100 by default (the user,
    2026-11-05; all nine agreed)."""

    def page(self) -> Node:
        return load('team-many-rated')

    def fold(self) -> Node:
        return self.page().find('details', 'team-rating__details')

    def ledger(self) -> Node:
        return by_id(self.fold(), 'team-ledger')

    def choice(self) -> Node:
        return self.fold().find('form', 'ledger-size')

    def test_the_index_lists_it(self):
        self.assertIn('href="pages/team-many-rated.html"', (build.ROOT / 'daylight' / 'index.html').read_text())

    def test_the_head_and_the_statistics_count_the_sixty_four(self):
        self.assertIn('1506', self.page().find(cls='team-head__meta').text())
        total = self.page().find(cls='team-stats').find(cls='stats__item--total')
        self.assertEqual((total.find('dt').text(), total.find('dd').text()), ('Official matches', '64'))

    def test_the_sentence_counts_sixty_four_rated_matches(self):
        summary = self.page().find('figure', 'rline').find(cls='rline__summary').text()
        self.assertEqual(summary, 'From 1200 at the start to 1506 now (+306) over 64 rated matches; the lowest was 1200.')

    def test_the_line_has_no_dots(self):
        self.assertEqual(self.page().find('figure', 'rline').find_all('circle', 'rline__dot'), [])

    def test_the_fold_is_closed_and_counts_sixty_four(self):
        self.assertNotIn('open', self.fold().attrs)
        self.assertEqual(self.fold().find('summary').text(), 'Every match with its rating change (64)')

    def test_at_a_hundred_rows_every_match_shows_newest_first(self):
        rows = self.ledger().find('tbody').find_all('tr')
        self.assertEqual(len(rows), 64)
        self.assertEqual(rows[0].find('time').attrs['datetime'], '2026-09-27T18:00Z')
        self.assertEqual(rows[-1].find('time').attrs['datetime'], '2025-01-05T18:00Z')

    def test_no_page_links_when_every_row_fits(self):
        self.assertIsNone(self.ledger().find('nav'))

    def test_the_reader_chooses_twenty_fifty_or_a_hundred_rows(self):
        form = self.choice()
        self.assertEqual((form.attrs['method'], form.attrs['action']), ('get', '#team-ledger'))
        select = form.find('select')
        self.assertEqual(form.find('label').text(), 'Rows per page')
        self.assertEqual(form.find('label').attrs['for'], select.attrs['id'])
        self.assertEqual(select.attrs['name'], 'ledger_rows')
        # Firefox would bring back an old choice after Back.
        self.assertEqual(select.attrs.get('autocomplete'), 'off')
        options = select.find_all('option')
        self.assertEqual([o.text() for o in options], ['20', '50', '100'])
        self.assertEqual([o.text() for o in options if 'selected' in o.attrs], ['100'])

    def test_the_choice_stands_outside_the_list_it_reloads(self):
        # Only the list is loaded again, so the focus stays on the choice.
        fold = self.fold()
        ledger = by_id(fold, 'team-ledger')
        self.assertIsNone(ledger.find('form'))
        kids = [c for c in fold.children if isinstance(c, Node)]
        self.assertLess(kids.index(fold.find('form', 'ledger-size')), kids.index(ledger))

    def test_without_javascript_a_button_sends_the_choice(self):
        button = self.choice().find('noscript').find('button')
        self.assertEqual((button.attrs['type'], button.text()), ('submit', 'Show'))

    def test_a_status_line_outside_the_list_tells_what_loaded(self):
        fold = self.fold()
        status = [p for p in fold.find_all('p') if p.attrs.get('role') == 'status']
        self.assertEqual(len(status), 1)
        self.assertNotIn(status[0], by_id(fold, 'team-ledger').find_all('p'))


class TeamManyRatedTwentyTest(unittest.TestCase):
    """The same team with 20 rows chosen (team-many-rated-20: the address
    carries ledger_rows=20, so the list is open, even without JavaScript)."""

    def fold(self) -> Node:
        return load('team-many-rated-20').find('details', 'team-rating__details')

    def ledger(self) -> Node:
        return by_id(self.fold(), 'team-ledger')

    def test_the_fold_is_open(self):
        self.assertIn('open', self.fold().attrs)

    def test_twenty_is_chosen(self):
        options = self.fold().find('form', 'ledger-size').find_all('option')
        self.assertEqual([o.text() for o in options if 'selected' in o.attrs], ['20'])

    def test_the_twenty_most_recently_played_show(self):
        rows = self.ledger().find('tbody').find_all('tr')
        self.assertEqual(len(rows), 20)
        self.assertEqual(rows[0].find('time').attrs['datetime'], '2026-09-27T18:00Z')

    def test_page_links_of_their_own_under_the_list(self):
        nav = self.ledger().find('nav', 'pagination')
        self.assertEqual(nav.attrs.get('aria-label'), 'Pages of the rating changes')
        self.assertEqual(nav.find(cls='pagination__status').text(), 'Matches 1 to 20 of 64')
        link = '?ledger_rows=20&ledger_page={}#team-ledger'
        wide = [a for li in nav.find_all('li') if 'pagination__item--narrow' not in li.classes for a in li.find_all('a')]
        self.assertEqual([(a.text(), a.attrs['href']) for a in wide],
                         [('1', link.format(1)), ('2', link.format(2)), ('3', link.format(3)),
                          ('4', link.format(4)), ('Next', link.format(2))])
        self.assertEqual(nav.find('a', 'pagination__link').attrs.get('aria-current'), 'page')
        self.assertEqual(nav.find(cls='is-disabled').text(), 'Previous')

    def test_recent_matches_keep_their_own_page_links(self):
        section = by_id(load('team-many-rated-20'), 'team-matches-title').parent.parent
        self.assertEqual(section.find('nav', 'pagination').attrs.get('aria-label'), 'Pages of matches')


class InboxBadgeTest(unittest.TestCase):
    """The inbox badge in the header stops at "99+", so it never grows past
    three characters; the link's name keeps the exact count (the user,
    2026-11-05, from the data proposal)."""

    def inbox(self, unread: int) -> Node:
        return parse(build.header(None, 'player', unread)).find('a', 'account__inbox')

    def test_up_to_ninety_nine_the_badge_shows_the_count(self):
        inbox = self.inbox(99)
        self.assertEqual(inbox.find(cls='account__count').text(), '99')
        self.assertEqual(inbox.attrs['aria-label'], 'Messages, 99 unread')

    def test_from_a_hundred_the_badge_shows_ninety_nine_plus(self):
        inbox = self.inbox(100)
        self.assertEqual(inbox.find(cls='account__count').text(), '99+')
        self.assertEqual(inbox.attrs['aria-label'], 'Messages, 100 unread')


class MatchBigNumbersTest(unittest.TestCase):
    """Big numbers on a match page (match-big-numbers): a 45-minute match won
    27:25, ratings far from the start, 120 unread in the header (the user,
    2026-11-05; seven of nine chose this page and the table)."""

    def page(self) -> Node:
        return load('match-big-numbers')

    def test_the_index_lists_it(self):
        self.assertIn('href="pages/match-big-numbers.html"', (build.ROOT / 'daylight' / 'index.html').read_text())

    def test_the_result_shows_the_scores_and_the_ratings(self):
        rows = self.page().find('ol', 'standing').find_all('li', 'standing__row')
        self.assertEqual([(r.find(cls='standing__name').text(), r.find(cls='standing__num').text(),
                           r.find(cls='standing__rating').text()) for r in rows],
                         [('Treutel-Olson', '27', '1735 → 1751'), ('Leffler-Stark', '25', '1571 → 1555')])

    def test_the_head_says_forty_five_minutes(self):
        self.assertIn('45 min', self.page().find('p', 'match__meta').text())

    def test_the_inbox_shows_ninety_nine_plus_and_says_the_exact_count(self):
        inbox = self.page().find('a', 'account__inbox')
        self.assertEqual(inbox.find(cls='account__count').text(), '99+')
        self.assertEqual(inbox.attrs['aria-label'], 'Messages, 120 unread')


class TeamsBigNumbersTest(unittest.TestCase):
    """The league table with ratings far from the start (teams-big-numbers:
    1735 down to 1060), each with its own rank image (the user, 2026-11-05)."""

    def ratings(self) -> list[tuple[str, str]]:
        rows = load('teams-big-numbers').find('table', 'standings').find('tbody').find_all('tr')
        return [(r.find(cls='rating__num').text(), r.find(cls='rank').attrs['data-rank']) for r in rows]

    def test_the_index_lists_it(self):
        self.assertIn('href="pages/teams-big-numbers.html"', (build.ROOT / 'daylight' / 'index.html').read_text())

    def test_the_first_and_last_ratings_carry_their_own_rank_images(self):
        ratings = self.ratings()
        self.assertEqual((ratings[0], ratings[-1]), (('1735', '1700'), ('1060', '1000')))


class TeamLedgerChoiceTest(unittest.TestCase):
    """The choice of rows shows only above 20 matches, the smallest page."""

    def test_a_usual_team_has_no_choice_and_no_page_links(self):
        fold = load('team').find('details', 'team-rating__details')
        self.assertIsNone(fold.find('form'))
        self.assertIsNone(fold.find('nav'))



class FontFallbackTest(unittest.TestCase):
    """Without the web font, Verdana stands in scaled to the room Atkinson
    Hyperlegible Next takes, so nothing grows or runs over (the user,
    2026-11-05). Plain Verdana stays behind it for where local() is refused."""

    FAMILY = 'Atkinson Hyperlegible Next Fallback'
    # style, weights, local() names, size-adjust
    FACES = [
        ('normal', '200 549', ['Verdana'], 86.8),
        ('normal', '550 800', ['Verdana Bold', 'Verdana-Bold'], 83.8),
        ('italic', '200 549', ['Verdana Italic', 'Verdana-Italic'], 86.8),
        ('italic', '550 800', ['Verdana Bold Italic', 'Verdana-BoldItalic'], 83.8),
    ]

    @classmethod
    def setUpClass(cls):
        cls.css = (build.ROOT / 'daylight' / 'css' / 'system.css').read_text()

    def faces(self) -> list[dict[str, str]]:
        out = []
        for body in re.findall(r'@font-face\s*\{([^}]*)\}', self.css):
            rules = dict((k.strip(), v.strip()) for k, v in
                         (d.split(':', 1) for d in body.split(';') if ':' in d))
            if rules.get('font-family', '').strip('"') == self.FAMILY:
                out.append(rules)
        return out

    @staticmethod
    def percent(value: str) -> float:
        return float(value.rstrip('%'))

    def test_four_faces_from_the_installed_verdana(self):
        got = [(f['font-style'], f['font-weight'], re.findall(r'local\("([^"]+)"\)', f['src']),
                self.percent(f['size-adjust'])) for f in self.faces()]
        self.assertEqual(got, self.FACES)

    def test_line_metrics_are_the_web_font_s(self):
        """Atkinson Hyperlegible Next: ascent 0.98, descent 0.32, no line gap.
        An override counts after size-adjust, so it is divided by it."""
        for f in self.faces():
            scale = self.percent(f['size-adjust']) / 100
            with self.subTest(weight=f['font-weight'], style=f['font-style']):
                self.assertAlmostEqual(self.percent(f['ascent-override']) * scale, 98, delta=0.1)
                self.assertAlmostEqual(self.percent(f['descent-override']) * scale, 32, delta=0.1)
                self.assertEqual(f['line-gap-override'], '0%')

    def test_the_stack(self):
        stack = re.search(r'--font-body:\s*([^;]+);', self.css).group(1)
        self.assertEqual(stack, '"Atkinson Hyperlegible Next", "Atkinson Hyperlegible Next Fallback", '
                                'Verdana, system-ui, sans-serif')

    def test_the_mono_stack_stays(self):
        """Menlo and the system monospace are narrower than Atkinson
        Hyperlegible Mono; they need no scaling."""
        stack = re.search(r'--font-mono:\s*([^;]+);', self.css).group(1)
        self.assertEqual(stack, '"Atkinson Hyperlegible Mono", ui-monospace, Menlo, monospace')



class FlagTest(unittest.TestCase):
    """A flag has a fixed size, so nothing moves when it does not load; the
    browser then shows its own sign in that box, no script hides it. Beside
    the country name its alt text is empty, so a screen reader does not hear
    the country twice; alone in the player's head it names the country
    ("Germany", not "Germany flag") (the user, 2026-11-05)."""

    def flags(self):
        for path in sorted(PAGES_DIR.glob('*.html')):
            if not path.name.startswith('mockup-'):
                page = load(path.stem)
                yield path.stem, page, page.find_all('img', 'flag')

    def test_every_flag_has_a_fixed_size(self):
        bad = [name for name, _, flags in self.flags() for f in flags
               if not f.attrs.get('width') or not f.attrs.get('height')]
        self.assertEqual(sorted(set(bad)), [])

    def test_beside_the_country_name_the_alt_text_is_empty(self):
        bad = []
        for name, page, _ in self.flags():
            for nation in page.find_all('span', 'nation'):
                flag = nation.find('img', 'flag')
                if flag.attrs.get('alt') != '' or not nation.text():
                    bad.append(f'{name}: {flag.attrs.get("alt")!r} {nation.text()!r}')
        self.assertEqual(sorted(set(bad)), [])

    def test_alone_in_the_player_s_head_it_names_the_country(self):
        for name in ('player', 'player-self', 'player-admin', 'player-invited', 'player-new', 'player-many-matches'):
            with self.subTest(page=name):
                page = load(name)
                flag = page.find('h1', 'card__title').find('img', 'flag')
                rows = {item.find('dt').text(): item.find('dd').text() for item in page.find_all('div', 'datalist__item')}
                self.assertEqual(flag.attrs['alt'], rows['Country'])
                self.assertEqual((flag.attrs['width'], flag.attrs['height']), ('28', '21'))


class IconTest(unittest.TestCase):
    """Icons are SVG written into the page, so they cannot fail on their own,
    and screen readers do not hear them. None carries meaning alone: every
    link or button with an icon has a word beside it, except the agreed
    two, which carry a name: the × on a chip ("Remove …") and the envelope
    in the header band ("Messages …") (the user, 2026-11-11)."""

    def pages(self):
        for path in sorted(PAGES_DIR.glob('*.html')):
            yield path.stem, load(path.stem)

    @staticmethod
    def visible_words(node) -> str:
        words = []

        def walk(n):
            if isinstance(n, str):
                words.append(n)
            elif n.tag != 'svg' and 'visually-hidden' not in n.classes:
                for child in n.children:
                    walk(child)
        walk(node)
        return ''.join(words).strip()

    def test_every_svg_is_hidden_from_screen_readers(self):
        bad = []
        for name, page in self.pages():
            def walk(n, hidden):
                if isinstance(n, str):
                    return
                hidden = hidden or n.attrs.get('aria-hidden') == 'true'
                if n.tag == 'svg' and not hidden:
                    bad.append(f'{name}: {n.attrs.get("class")}')
                for child in n.children:
                    walk(child, hidden)
            walk(page, False)
        self.assertEqual(sorted(set(bad)), [])

    def test_no_icon_is_a_file(self):
        bad = [name for name, page in self.pages() for img in page.find_all('img') if '/icons/' in img.attrs.get('src', '')]
        self.assertEqual(sorted(set(bad)), [])

    def test_an_icon_stands_beside_a_word(self):
        bad, seen = [], 0
        for name, page in self.pages():
            for tag in ('a', 'button', 'summary'):
                for el in page.find_all(tag):
                    if not el.find('svg') or el.find(cls='rank'):
                        continue
                    seen += 1
                    if self.visible_words(el):
                        continue
                    label = el.attrs.get('aria-label', '')
                    if ('remove' in el.classes and label.startswith('Remove ')) or \
                            ('account__inbox' in el.classes and label.startswith('Messages')):
                        continue
                    bad.append(f'{name}: {tag}.{el.attrs.get("class")} {label!r}')
        self.assertGreater(seen, 500)
        self.assertEqual(sorted(set(bad)), [])


class PlayerPictureTest(unittest.TestCase):
    """A player shows the picture uploaded on this site, else the initial. The
    picture stands alone in its round box, with no initial behind it: when it
    does not load, the browser shows its own sign there and no script hides
    it, as for team pictures (the user, 2026-11-11)."""

    def pages(self):
        for path in sorted(PAGES_DIR.glob('*.html')):
            yield path.stem, load(path.stem)

    def test_no_picture_lies_over_an_initial(self):
        bad = [name for name, page in self.pages() for a in page.find_all('span', 'avatar') if a.find('img')]
        self.assertEqual(sorted(set(bad)), [])

    def test_a_picture_has_a_fixed_square_size_and_no_alt_text(self):
        seen = 0
        for name, page in self.pages():
            for img in page.find_all('img', 'avatar'):
                seen += 1
                with self.subTest(page=name):
                    self.assertTrue(img.attrs.get('width') and img.attrs.get('width') == img.attrs.get('height'))
                    self.assertEqual(img.attrs.get('alt'), '')
        self.assertGreater(seen, 30)

    def test_the_player_page_shows_it_before_the_callsign(self):
        # At avatar size, not large in the facts (the user, 2026-11-28).
        for name, page_name in (('player', 'player'), ('candido.herzog', 'player-many-matches')):
            with self.subTest(page=page_name):
                first = load(page_name).find('h1', 'card__title').children[0]
                self.assertIsInstance(first, Node, 'the callsign comes first')
                self.assertEqual((first.tag, first.attrs.get('src'), first.attrs.get('alt'), first.attrs.get('width')),
                                 ('img', f'../img/demo/{build.d.PLAYER_PICTURES[name]}', '', '36'))
                self.assertIn('avatar', first.classes)

    def test_without_a_picture_the_player_page_shows_the_initial(self):
        first = load('player-new').find('h1', 'card__title').children[0]
        self.assertIsInstance(first, Node, 'the callsign comes first')
        self.assertEqual((first.tag, first.text()), ('span', 'B'))
        self.assertIn('avatar', first.classes)


class RankInlineTest(unittest.TestCase):
    """A rank image is the league's own SVG written into the page, so no file
    of its own can fail and the theme gives its colour; the files stay as they
    are, no recoloured copies (the user, 2026-11-07). Its title stays out: the
    image is hidden from screen readers and the number beside it says it."""

    RANKS = build.REPO / 'assets/images/ranks'
    SPAN = re.compile(r'<span class="rank[^"]*" data-rank="(\d+)" aria-hidden="true">(.*?)</span>', re.S)

    def original(self, step: str) -> str:
        return re.sub(r'<title>.*?</title>', '', (self.RANKS / f'{step}.svg').read_text().strip(), flags=re.S)

    def test_every_rank_image_is_its_file_without_the_title(self):
        bad, seen = [], 0
        for path in sorted(PAGES_DIR.glob('*.html')):
            html = path.read_text()
            spans = self.SPAN.findall(html)
            self.assertEqual(len(spans), html.count('class="rank'), path.name)
            for step, inner in spans:
                seen += 1
                if inner != self.original(step):
                    bad.append(f'{path.stem}: {step}')
        self.assertGreater(seen, 100)
        self.assertEqual(sorted(set(bad)), [])

    def test_a_file_holds_only_shapes_the_theme_can_colour(self):
        for path in sorted(self.RANKS.glob('*.svg')):
            with self.subTest(file=path.name):
                self.assertEqual(set(re.findall(r'<(\w+)', path.read_text())) - {'svg', 'title', 'path'}, set())


class TeamPictureTest(unittest.TestCase):
    """A team shows the picture uploaded on this site, else its initials, never
    a picture from another site. The picture stands alone in a fixed box, with
    no initials behind it: when it does not load, the browser shows its own
    sign there and no script hides it, on the team page and on its edit page
    alike (the user, 2026-11-07)."""

    def test_no_picture_lies_over_initials(self):
        bad = [path.stem for path in sorted(PAGES_DIR.glob('*.html'))
               for avatar in load(path.stem).find_all(cls='team-avatar') if avatar.find('img')]
        self.assertEqual(sorted(set(bad)), [])

    def test_a_picture_has_a_fixed_size_and_no_alt_text(self):
        seen = 0
        for path in sorted(PAGES_DIR.glob('*.html')):
            page = load(path.stem)
            for img in page.find_all('img', 'team-head__avatar') + page.find_all('img', 'picture-field__image'):
                seen += 1
                with self.subTest(page=path.stem):
                    self.assertEqual((img.attrs.get('width'), img.attrs.get('height'), img.attrs.get('alt')), ('64', '64', ''))
        self.assertGreater(seen, 10)

    def test_the_edit_page_shows_the_picture_as_the_team_page_does(self):
        head = load('team').find('img', 'team-head__avatar')
        current = load('team-edit').find(cls='picture-field').find('img', 'picture-field__image')
        self.assertEqual(current.attrs['src'], head.attrs['src'])



class PlayerInviteOnTeamTest(unittest.TestCase):
    """The page that asks before an invitation goes out, for a player who is
    on another team (player-invite-on-team): Løkke invites player, who is on
    Treutel-Olson. One line says the answer waits until player leaves; no
    own wording for a captain (the user, 2026-10-31)."""

    def page(self) -> Node:
        return load('player-invite-on-team')

    def test_title_asks(self):
        self.assertEqual(self.page().find('h1').text(), 'Invite player to Leffler-Stark?')

    def test_breadcrumb_leads_back_to_the_player(self):
        crumbs = self.page().find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Players', 'player', 'Invite'])
        self.assertEqual([a.attrs['href'] for a in crumbs.find_all('a')], ['players.html', 'player.html'])

    def test_what_happens_says_player_has_to_leave_first(self):
        lines = [li.text() for li in self.page().find('ul', 'confirm__list').find_all('li')]
        self.assertEqual(lines, [
            'player gets a private message from you and can accept or decline.',
            # "Then" read as if leaving alone made player join (the designer; the user, 2026-11-05).
            'player is on Treutel-Olson and can accept only after leaving it; once they accept, '
            'they join Leffler-Stark right away.',
            'The invitation expires after 14 days, on Sun 11 Oct.',
            'Until player answers or it expires, your team sees it under Pending invitations, '
            'with your name. Only the captain or an admin can revoke it.',
        ])

    def test_names_are_links_on_first_mention(self):
        self.assertEqual(links(self.page().find('ul', 'confirm__list')),
                         [('player', 'player.html'), ('Treutel-Olson', 'team.html'), ('Leffler-Stark', '#team')])

    def test_cancel_goes_back_to_the_player(self):
        cancel = self.page().find('main').find(cls='form-actions').find('a')
        self.assertEqual((cancel.text(), cancel.attrs['href']), ('Cancel', 'player.html'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/player-invite-on-team.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class InvitationsTest(unittest.TestCase):
    """The overview of the invitations a player received (route
    app_team_invitation_list), kept after the panel's protests (the user,
    2026-11-06): a list without buttons; each team leads to its page, where
    the player accepts or declines. No sent invitations here: the team
    page's box has them, with Revoke (the user, 2026-11-06)."""

    def page(self) -> Node:
        return load('invitations')

    def received(self) -> Node:
        return by_id(self.page(), 'received-title').parent.parent

    def rows(self) -> list[Node]:
        return self.received().find('table').find('tbody').find_all('tr')

    def test_title_and_breadcrumb(self):
        self.assertEqual(self.page().find('h1').text(), 'Team invitations')
        crumbs = self.page().find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Teams', 'Invitations'])

    def test_a_list_without_buttons(self):
        head = [h.text() for h in self.received().find('thead').find_all('th')]
        self.assertEqual(head, ['Team', 'Invited by', 'Sent', 'Expires'])
        self.assertEqual(self.page().find('main').find_all('button'), [])
        self.assertIsNone(self.page().find('main').find(cls='alert'))

    def test_it_says_where_to_answer(self):
        self.assertEqual(self.received().find('p', 'section-intro').text(), 'To accept or decline, open the team.')

    def test_each_team_leads_to_its_invitation(self):
        teams = [links(r.find('th'))[0] for r in self.rows()]
        self.assertEqual(teams, [('Leffler-Stark', '#team'), ('Treutel-Olson', 'team-invited.html#invitation')])
        self.assertEqual([r.find('th').attrs.get('scope') for r in self.rows()], ['row', 'row'])

    def test_phones_get_who_invited_and_the_expiry_under_the_team(self):
        row = self.rows()[0]
        self.assertEqual(row.find('th').find(cls='row-meta').text(), 'invited by Løkke · expires 11 Oct')
        # Dates never wrap (the designer review, 2026-11-07).
        self.assertEqual(row.find('th').find(cls='row-meta').find(cls='nobr').text(), 'expires 11 Oct')
        self.assertEqual([('col-wide' in c.classes) for c in row.find_all('td')], [True, True, True])

    def test_no_sent_invitations(self):
        self.assertIsNone(by_id(self.page(), 'sent-title'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/invitations.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class InvitationsNoneTest(unittest.TestCase):
    """No open invitation (invitations-none, vhackett): the website's
    sentence only (the user, 2026-11-06)."""

    def page(self) -> Node:
        return load('invitations-none')

    def test_the_websites_sentence(self):
        section = by_id(self.page(), 'received-title').parent.parent
        self.assertEqual(section.find('p', 'empty').text(), 'You have no pending team invitations.')
        self.assertIsNone(section.find('table'))
        self.assertIsNone(section.find('p', 'section-intro'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/invitations-none.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class TeamInvitedTest(unittest.TestCase):
    """The invited player answers on the inviting team's page (the user,
    2026-11-06): blinkfast, without a team, on Treutel-Olson's page. A
    notice right under the head, only for them, with a heading to jump to;
    the private message links to #invitation. It is there when the page
    loads, so no live region and no focus move."""

    page_name = 'team-invited'

    def page(self) -> Node:
        return load(self.page_name)

    def notice(self) -> Node:
        return by_id(self.page(), 'invitation')

    def test_the_notice_comes_right_after_the_head(self):
        main = [c for c in self.page().find('main').children if isinstance(c, Node)]
        self.assertEqual([c.tag for c in main[:3]], ['nav', 'header', 'section'])
        self.assertEqual(main[2].attrs.get('id'), 'invitation')

    def test_it_has_a_heading_of_its_own(self):
        title = by_id(self.notice(), self.notice().attrs['aria-labelledby'])
        self.assertEqual((title.tag, title.text()), ('h2', 'Invitation'))

    def test_nothing_is_announced_on_load(self):
        self.assertIsNone(self.notice().attrs.get('role'))
        self.assertEqual([n for n in self.notice().find_all() if n.attrs.get('role') or n.attrs.get('aria-live')], [])

    def test_who_invited_and_until_when(self):
        self.assertEqual(self.notice().find('p').text(), 'candido.herzog invited you to this team. It expires on Fri 9 Oct, 23:10 UTC+2.')
        self.assertEqual(self.notice().find('p').find('time').attrs['datetime'], '2026-10-09T21:10Z')

    def test_the_date_never_wraps(self):
        # "Thu 1 / Oct" broke at 320 px (the designer review, 2026-11-07).
        self.assertRegex(self.notice().find('p').find(cls='nobr').text(), r'^\w{3} \d Oct, \d\d:\d\d UTC\+2$')

    def test_accept_and_decline_open_their_pages(self):
        buttons = self.notice().find(cls='invitation-actions').find_all('a')
        self.assertEqual([(b.text(), b.attrs['href'], b.attrs.get('aria-label')) for b in buttons], [
            ('Accept', 'team-invitation-accept.html', 'Accept the invitation from Treutel-Olson'),
            ('Decline', 'team-invitation-decline.html', 'Decline the invitation from Treutel-Olson'),
        ])
        self.assertEqual([('btn--primary' in b.classes, 'btn--secondary' in b.classes) for b in buttons],
                         [(True, False), (False, True)])

    def test_the_inviter_is_a_link(self):
        self.assertEqual(links(self.notice().find('p'))[0], ('candido.herzog', 'player-many-matches.html'))

    def test_the_header_shows_the_invited_player(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'blinkfast')

    def test_members_see_no_invitation(self):
        for name in ('team', 'team-captain', 'team-visitor'):
            with self.subTest(page=name):
                self.assertIsNone(by_id(load(name), 'invitation'))

    def test_the_specimen_lists_it(self):
        self.assertIn(f'href="pages/{self.page_name}.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class TeamInvitedOnTeamTest(TeamInvitedTest):
    """Løkke, on Leffler-Stark, invited to Treutel-Olson: instead of Accept
    the way out, once; Decline stays (the user, 2026-10-31, 2026-11-06)."""

    page_name = 'team-invited-on-team'

    def test_who_invited_and_until_when(self):
        self.assertEqual(self.notice().find('p').text(), 'candido.herzog invited you to this team. It expires on Thu 8 Oct, 19:00 UTC+2.')

    def test_the_way_out(self):
        why = self.notice().find_all('p')[1]
        # The team by name: on another team's page "the team" was unclear (the designer; the user, 2026-11-07).
        self.assertEqual(why.text(), 'You are on Leffler-Stark. To accept this invitation, leave Leffler-Stark first.')
        self.assertEqual(links(why), [('Leffler-Stark', '#team'), ('leave Leffler-Stark', '#leave')])

    def test_accept_and_decline_open_their_pages(self):
        buttons = self.notice().find(cls='invitation-actions').find_all('a')
        self.assertEqual([(b.text(), b.attrs['href']) for b in buttons], [('Decline', 'team-invitation-decline.html')])

    def test_the_header_shows_the_invited_player(self):
        self.assertEqual(self.page().find(cls='account__name').text(), 'Løkke')


class WayOutTest(unittest.TestCase):
    """The way-out sentence by role (the user, 2026-10-31): leave; hand the
    captaincy over, then leave; delete the team, or deactivate it once it
    has matches. Without the right, no link that ends on "no access", and
    ask an admin (the user, 2026-11-06). The team stays a link."""

    def test_a_member_leaves(self):
        why = parse(build.way_out('member', 'Treutel-Olson'))
        self.assertEqual(why.text(), 'You are on Treutel-Olson. To accept this invitation, leave Treutel-Olson first.')
        # Leave sits on the player's own team page, not on the inviting team's (the frontend review, 2026-11-07).
        self.assertEqual(links(why), [('Treutel-Olson', 'team.html'), ('leave Treutel-Olson', 'team.html#leave')])

    def test_a_captain_hands_over_first(self):
        why = parse(build.way_out('captain', 'Treutel-Olson'))
        self.assertEqual(why.text(), 'You are the captain of Treutel-Olson. To accept this invitation, '
                                     'hand the captaincy to another member, then leave Treutel-Olson.')
        self.assertEqual(links(why), [('Treutel-Olson', 'team.html'),
                                      ('hand the captaincy to another member', 'team-edit.html#captain-field')])

    def test_a_captain_who_may_not_edit_the_team_asks_an_admin(self):
        why = parse(build.way_out('captain', 'Treutel-Olson', link_allowed=False))
        self.assertEqual(why.text(), 'You are the captain of Treutel-Olson. To accept this invitation, hand the captaincy '
                                     'to another member, then leave Treutel-Olson. Ask an admin to make another member captain.')
        self.assertEqual(links(why), [('Treutel-Olson', 'team.html')])

    def test_the_link_lands_on_the_whole_captain_field(self):
        field = by_id(load('team-edit'), 'captain-field')
        self.assertIn('field', field.classes)
        self.assertEqual(field.find('label').text(), 'Captain')
        self.assertIsNotNone(by_id(field, 'captain'))

    def test_the_only_member_deletes_or_deactivates(self):
        for matches, way, href in ((False, 'delete', '#delete'), (True, 'deactivate', 'team-deactivate.html')):
            with self.subTest(way=way):
                why = parse(build.way_out('alone', 'Quokka Squad', has_matches=matches))
                self.assertEqual(why.text(), f'You are the only member of Quokka Squad. To accept this invitation, {way} Quokka Squad first.')
                self.assertEqual(links(why), [('Quokka Squad', '#team'), (f'{way} Quokka Squad', href)])

    def test_the_only_member_who_may_not_delete_asks_an_admin(self):
        for matches, way in ((False, 'delete'), (True, 'deactivate')):
            with self.subTest(way=way):
                why = parse(build.way_out('alone', 'Quokka Squad', has_matches=matches, link_allowed=False))
                self.assertEqual(why.text(), f'You are the only member of Quokka Squad. To accept this invitation, '
                                             f'{way} Quokka Squad first. Ask an admin to {way} the team.')
                self.assertEqual(links(why), [('Quokka Squad', '#team')])


class TeamInvitationEndedTest(unittest.TestCase):
    """An old link from the message: the same place says why the invitation
    is no longer open, without buttons (the user, 2026-11-06), for 30 days
    after it ended (the user, 2026-11-07)."""

    def notice(self) -> Node:
        return by_id(load('team-invitation-ended'), 'invitation')

    def test_the_heading_says_it_ended(self):
        # The same box, so the heading tells it apart from an open one (the designer; the user, 2026-11-07).
        title = by_id(self.notice(), self.notice().attrs['aria-labelledby'])
        self.assertEqual((title.tag, title.text()), ('h2', 'Invitation ended'))

    def test_it_says_why(self):
        line = self.notice().find('p')
        self.assertEqual(line.text(), 'candido.herzog withdrew this invitation.')
        # Present on load, so a status role would not be read out; the heading finds it (the user, 2026-11-07).
        self.assertIsNone(line.attrs.get('role'))
        self.assertIsNone(self.notice().find(cls='invitation-actions'))

    def test_the_other_reasons(self):
        for reason, text in (('expired', 'This invitation expired on Fri 2 Oct, 23:10 UTC+2.'),
                             ('declined', 'You declined this invitation.')):
            with self.subTest(reason=reason):
                self.assertEqual(parse(build.reader_times(build.invitation_ended(reason, 'candido.herzog', '2026-10-02T21:10Z'))).text(), text)

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/team-invitation-ended.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class TeamInvitationAcceptedTest(unittest.TestCase):
    """After Accept the player lands on the team page: the same place says it
    is done, green, for 30 days (the user, 2026-11-07). It names no team, so
    it never needs one that is gone."""

    def notice(self) -> Node:
        return by_id(load('team-invitation-accepted'), 'invitation')

    def test_it_is_a_success_notice(self):
        self.assertIn('alert--success', self.notice().attrs['class'])
        title = by_id(self.notice(), self.notice().attrs['aria-labelledby'])
        self.assertEqual((title.tag, title.text()), ('h2', 'Invitation accepted'))

    def test_it_says_so_without_buttons(self):
        self.assertEqual(self.notice().find('p').text(), 'You accepted this invitation.')
        self.assertIsNone(self.notice().find(cls='invitation-actions'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/team-invitation-accepted.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class InvitationAcceptTest(unittest.TestCase):
    """Accept asks first, on its own page, as deactivating a team does (the
    user, 2026-11-06): blinkfast joins Treutel-Olson."""

    def page(self) -> Node:
        return load('team-invitation-accept')

    def test_title_and_trail(self):
        # Mirrors the decline page (the user, 2026-11-07).
        self.assertEqual(self.page().find('h1').text(), 'Accept the invitation from Treutel-Olson?')
        crumbs = self.page().find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Teams', 'Treutel-Olson', 'Accept invitation'])
        self.assertEqual([a.attrs['href'] for a in crumbs.find_all('a')], ['teams.html', 'team-invited.html'])

    def test_what_happens(self):
        lines = [li.text() for li in self.page().find('ul', 'confirm__list').find_all('li')]
        self.assertEqual(lines, [
            'You become a member of Treutel-Olson; your name appears in its roster.',
            # Two sentences, the second an instruction (the designer; the user, 2026-11-07).
            'Your invitation from Leffler-Stark stays open. To accept it later, leave Treutel-Olson first.',
            'You can leave the team at any time.',
        ])
        self.assertEqual(links(self.page().find('ul', 'confirm__list')),
                         [('Treutel-Olson', 'team.html'), ('Leffler-Stark', '#team')])

    def test_join_posts_and_cancel_goes_back(self):
        form = self.page().find('main').find('form')
        self.assertEqual(form.attrs.get('method'), 'post')
        button, cancel = form.find('button'), form.find('a')
        self.assertEqual((button.label(), 'btn--primary' in button.classes), ('Accept invitation', True))
        self.assertEqual((cancel.text(), cancel.attrs['href']), ('Cancel', 'team-invited.html'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/team-invitation-accept.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class InvitationDeclineTest(unittest.TestCase):
    """Decline asks first, on its own page, as deleting or deactivating a
    team does (the user, 2026-11-06)."""

    def page(self) -> Node:
        return load('team-invitation-decline')

    def test_title_and_trail(self):
        self.assertEqual(self.page().find('h1').text(), 'Decline the invitation from Treutel-Olson?')
        crumbs = self.page().find('nav', 'breadcrumb')
        self.assertEqual([li.text() for li in crumbs.find_all('li')], ['Teams', 'Treutel-Olson', 'Decline invitation'])

    def test_what_happens(self):
        lines = [li.text() for li in self.page().find('ul', 'confirm__list').find_all('li')]
        self.assertEqual(lines, [
            'The invitation ends; you can no longer accept it.',
            'candido.herzog gets a message that you declined.',
            'To join later, the team has to invite you again.',
        ])

    def test_decline_posts_and_cancel_goes_back(self):
        form = self.page().find('main').find('form')
        self.assertEqual(form.attrs.get('method'), 'post')
        button, cancel = form.find('button'), form.find('a')
        # Red means delete, deactivate, or error only (daylight.md).
        self.assertEqual((button.label(), 'btn--primary' in button.classes), ('Decline invitation', True))
        self.assertEqual((cancel.text(), cancel.attrs['href']), ('Cancel', 'team-invited.html'))

    def test_the_specimen_lists_it(self):
        self.assertIn('href="pages/team-invitation-decline.html"', (build.ROOT / 'daylight' / 'index.html').read_text())


class SmallButtonTest(unittest.TestCase):
    """Small buttons keep the 44 px touch target too (the user, 2026-11-06)."""

    def test_accept_and_decline_keep_a_finger_apart(self):
        # 0.5rem was easy to miss with a thumb (the designer; the user, 2026-11-06).
        css = (build.ROOT / 'daylight' / 'css' / 'system.css').read_text()
        self.assertRegex(css, r'(?m)^\.invitation-actions \{[^}]*gap: 0\.75rem;')

    def test_small_buttons_are_at_least_44_px_high(self):
        css = (build.ROOT / 'daylight' / 'css' / 'system.css').read_text()
        rule = re.search(r'^\.btn--small \{([^}]*)\}', css, re.M).group(1)
        self.assertIn('min-height: 44px', rule)
class FieldErrorSummaryTest(unittest.TestCase):
    """A form refused for its fields: the summary on top names each field and
    repeats its message unchanged, as a link to it, and has the focus, as for a
    form refused as a whole (the user, 2026-12-10, after reviewers and players
    chose the same message 9 of 10 and the focus on the summary 8 of 10)."""

    CASES = (('team-edit-error', 'Name: “Leffler-Stark” is already a team. Choose another name.', '#name'),
             ('match-create', 'Team 2: Choose a team other than team 1.', '#team2'))

    def test_each_link_is_the_label_and_the_fields_own_message(self):
        for name, text, href in self.CASES:
            with self.subTest(page=name):
                page = load(name)
                link = page.find('form').find(cls='alert--error').find('a')
                self.assertEqual((link.text(), link.attrs['href']), (text, href))
                error = by_id(page, href[1:] + '-error')
                self.assertEqual(text.split(': ', 1)[1], error.text())

    def test_the_design_system_shows_the_same(self):
        index = parse((build.ROOT / 'daylight' / 'index.html').read_text())
        link = next(a for a in index.find_all('a') if a.attrs.get('href') == '#dsp8')
        self.assertEqual(link.text(), 'To: Add at least one player or team.')

    def test_the_summary_has_the_focus_and_is_read_once(self):
        for name, _, _ in self.CASES:
            with self.subTest(page=name):
                summary = load(name).find('form').find(cls='alert--error')
                self.assertEqual((summary.attrs.get('tabindex'), 'autofocus' in summary.attrs), ('-1', True))
                self.assertIsNone(summary.attrs.get('role'))
                self.assertEqual(summary.find(cls='alert__body').attrs.get('role'), 'alert')


class FormRefusedTest(unittest.TestCase):
    """A form the website refused as a whole, with no field to blame (the
    user, 2026-10-31): the summary on top says so and has the focus, and
    everything typed stays."""

    PAGES = ('match-create-refused', 'message-compose-refused')
    LINE = 'Nothing was saved: this form had expired. Everything you entered is still here, so send the form again.'

    def summary(self, name: str) -> Node:
        return load(name).find('form').find(cls='alert--error')

    def test_the_summary_says_nothing_was_saved_and_what_to_do(self):
        for name in self.PAGES:
            summary = self.summary(name)
            self.assertEqual(summary.find(cls='alert__title').text(), '1 problem needs your attention', name)
            self.assertEqual(summary.find(cls='alert__body').find_all('p')[1].text(), self.LINE, name)

    def test_the_summary_comes_first_in_the_form(self):
        for name in self.PAGES:
            form = load(name).find('form')
            first = next(c for c in form.children if isinstance(c, Node))
            self.assertIn('alert--error', first.classes, name)

    def test_the_summary_links_to_no_field(self):
        for name in self.PAGES:
            self.assertIsNone(self.summary(name).find('a'), name)

    def test_the_summary_has_the_focus_and_nothing_else(self):
        for name in self.PAGES:
            page = load(name)
            summary = page.find('form').find(cls='alert--error')
            self.assertEqual(summary.attrs.get('tabindex'), '-1', name)
            self.assertEqual([n for n in page.find_all() if 'autofocus' in n.attrs], [summary], name)

    def test_the_announcement_sits_inside_the_focused_summary(self):
        # The focused box itself is no alert, so a screen reader does not say it twice.
        for name in self.PAGES:
            summary = self.summary(name)
            self.assertNotIn('role', summary.attrs, name)
            self.assertEqual(summary.find(cls='alert__body').attrs.get('role'), 'alert', name)

    def test_no_field_is_marked_invalid(self):
        for name in self.PAGES:
            form = load(name).find('form')
            self.assertEqual([n for n in form.find_all() if n.attrs.get('aria-invalid')], [], name)
            self.assertEqual(form.find_all(cls='field__error'), [], name)

    def test_the_match_keeps_what_was_entered(self):
        page = load('match-create-refused')
        self.assertEqual([by_id(page, f'score{n}').attrs.get('value') for n in (1, 2)], ['5', '3'])
        team2 = by_id(page, 'team2')
        self.assertEqual([o.text() for o in team2.find_all('option') if 'selected' in o.attrs], ['Leffler-Stark'])
        chosen = [c.text() for c in page.find('form').find_all(cls='picker__name')]
        self.assertEqual(chosen, ['candido.herzog', 'vhackett', 'player', 'Løkke', 'Mirabelle'])

    def test_the_message_keeps_what_was_typed(self):
        page = load('message-compose-refused')
        self.assertEqual(by_id(page, 'subject').attrs.get('value'), 'Rematch on Saturday?')
        self.assertTrue(by_id(page, 'content').text().startswith('Hi Løkke'))
        self.assertIn('Treutel-Olson', page.find('form').find(cls='ts-control').text())

    def test_a_field_error_keeps_the_summary_without_the_form_line(self):
        # Both at once: only the field errors; the next send carries a fresh form.
        summary = load('match-create').find(cls='alert--error')
        self.assertNotIn(self.LINE, summary.text())
        # The summary has the focus for field errors too (the user, 2026-12-10).
        self.assertIn('autofocus', summary.attrs)

    def test_the_specimen_lists_them(self):
        index = (build.ROOT / 'daylight' / 'index.html').read_text()
        for name in self.PAGES:
            self.assertIn(f'href="pages/{name}.html"', index)


BUSY_WORDS = {'Count separately': 'Saving…', 
    'Search': 'Searching…', 'Send confirmation link': 'Sending…', 'Send the link again': 'Sending…', 'Remove address': 'Removing…',
    'Turn off e-mails': 'Saving…', 'Turn on e-mails': 'Saving…',
    'Deactivate Treutel-Olson': 'Deactivating…', 'Send': 'Sending…', 'Save': 'Saving…',
    'Save result': 'Saving…', 'Save changes': 'Saving…', 'Replace their text': 'Saving…', 'Reactivate': 'Reactivating…', 'Ban player': 'Banning…', 'Lift ban': 'Lifting…', 'Send invitation': 'Inviting…',
    'Revoke': 'Revoking…', 'Accept invitation': 'Accepting…', 'Decline invitation': 'Declining…',
    'Add page': 'Adding…', 'Delete page': 'Deleting…', 'Bring this text back': 'Saving…',
    'Delete match #20': 'Deleting…', 'Delete match #8': 'Deleting…', 'Delete match #390': 'Deleting…',
}
WAITING = 'Still waiting for the website’s answer…'
NO_ANSWER = 'No answer from the website. It may still have worked, so check before you try again.'
KEPT = 'Everything you entered is still here.'


def form_of(node: Node) -> Node:
    while node.tag != 'form':
        node = node.parent
    return node


def inside(node: Node, tag: str) -> bool:
    while node is not None:
        if node.tag == tag:
            return True
        node = node.parent
    return False


def submit_buttons(page: Node) -> list[Node]:
    """Every submit button a script can watch: not the button that only
    stands in for the script (noscript)."""
    return [b for b in page.find_all('button') if b.attrs.get('type') == 'submit' and not inside(b, 'noscript')]


def lines(form: Node, role: str) -> list[Node]:
    return [n for n in form.find_all(cls='send-line') if n.attrs.get('role') == role]


class SubmitButtonTest(unittest.TestCase):
    """Every submit button carries the word it says while its form is on its
    way, and every such form its two empty lines for later words (the user,
    2026-11-14: the word for everyone, the name stays, failures interrupt)."""

    def pages(self) -> list[str]:
        return sorted(p.stem for p in PAGES_DIR.glob('*.html') if 'type="submit"' in p.read_text())

    def test_the_reference_has_submit_buttons(self):
        self.assertIn('team-deactivate', self.pages())
        self.assertIn('message-compose', self.pages())

    def test_each_button_holds_its_label_and_its_busy_word_in_one_cell(self):
        for name in self.pages():
            for button in submit_buttons(load(name)):
                text = button.find('span', 'btn__text')
                self.assertIsNotNone(text, name)
                cells = [c for c in text.children if isinstance(c, Node)]
                self.assertEqual([c.classes[0] for c in cells], ['btn__label', 'btn__busy'], name)
                label, busy = cells
                self.assertEqual(busy.text(), BUSY_WORDS[label.text()], name)

    def test_the_busy_word_and_its_spinner_are_not_read_out(self):
        for name in self.pages():
            for button in submit_buttons(load(name)):
                busy = button.find('span', 'btn__busy')
                self.assertEqual(busy.attrs.get('aria-hidden'), 'true', name)
                spinner = busy.find('span', 'spinner')
                self.assertIsNotNone(spinner, name)
                self.assertEqual(busy.children[0], spinner, name)

    def test_a_button_at_rest_is_neither_busy_nor_disabled(self):
        for name in self.pages():
            if name in BusyStatesTest.BUSY:
                continue
            for button in submit_buttons(load(name)):
                for attr in ('data-busy', 'aria-disabled', 'disabled'):
                    self.assertNotIn(attr, button.attrs, f'{name}: {attr}')

    def test_each_form_has_one_empty_status_and_one_empty_alert(self):
        for name in self.pages():
            if name in BusyStatesTest.ALL:
                continue
            for button in submit_buttons(load(name)):
                form = form_of(button)
                for role in ('status', 'alert'):
                    found = lines(form, role)
                    self.assertEqual(len(found), 1, f'{name}: {role}')
                    self.assertEqual(found[0].text(), '', f'{name}: {role}')


class BusyStatesTest(unittest.TestCase):
    """The deactivate and compose pages while the form is on its way: the word
    at half a second, the line after eight, and the two ways it can fail."""

    BUSY = {'team-deactivate-sending', 'team-deactivate-waiting', 'message-compose-sending'}
    ALL = BUSY | {'team-deactivate-no-answer', 'message-compose-offline'}

    def button(self, name: str) -> Node:
        return submit_buttons(load(name))[0]

    def line(self, name: str, role: str) -> Node:
        found = lines(form_of(self.button(name)), role)
        self.assertEqual(len(found), 1, name)
        return found[0]

    def test_every_state_is_a_page(self):
        for name in self.ALL:
            self.assertTrue((PAGES_DIR / f'{name}.html').exists(), name)

    def test_a_busy_button_stays_focusable_and_keeps_its_name(self):
        for name in self.BUSY:
            button = self.button(name)
            self.assertIn('data-busy', button.attrs, name)
            self.assertEqual(button.attrs.get('aria-disabled'), 'true', name)
            self.assertNotIn('disabled', button.attrs, name)
        self.assertEqual(self.button('team-deactivate-sending').find('span', 'btn__label').text(),
                         'Deactivate Treutel-Olson')

    def test_the_status_says_the_busy_word_once_for_screen_readers(self):
        for name, word in (('team-deactivate-sending', 'Deactivating…'), ('message-compose-sending', 'Sending…')):
            status = self.line(name, 'status')
            self.assertEqual(status.text(), word, name)
            self.assertIsNotNone(status.find('span', 'visually-hidden'), name)
            self.assertEqual(self.line(name, 'alert').text(), '', name)

    def test_after_eight_seconds_a_quiet_line_says_it_still_waits(self):
        status = self.line('team-deactivate-waiting', 'status')
        self.assertEqual(status.text(), WAITING)
        self.assertIsNone(status.find('span', 'visually-hidden'))
        self.assertIsNone(status.find('svg'))
        self.assertEqual(self.line('team-deactivate-waiting', 'alert').text(), '')

    def test_after_thirty_seconds_the_button_is_free_and_the_alert_says_check(self):
        button = self.button('team-deactivate-no-answer')
        self.assertNotIn('data-busy', button.attrs)
        self.assertNotIn('aria-disabled', button.attrs)
        self.assertEqual(self.line('team-deactivate-no-answer', 'alert').text(), NO_ANSWER)
        self.assertEqual(self.line('team-deactivate-no-answer', 'status').text(), '')

    def test_without_a_connection_the_alert_keeps_what_was_typed(self):
        # The same line as without an answer: the page cannot tell no
        # connection from a website out of reach (the user, 2026-11-27).
        button = self.button('message-compose-offline')
        self.assertNotIn('data-busy', button.attrs)
        self.assertEqual(self.line('message-compose-offline', 'alert').text(), f'{NO_ANSWER} {KEPT}')
        typed = by_id(load('message-compose-offline'), 'content').text()
        self.assertEqual(typed, ' '.join(build.COMPOSE_TYPED.split()))

    def test_a_form_without_fields_does_not_speak_of_what_was_entered(self):
        self.assertNotIn(KEPT, self.line('team-deactivate-no-answer', 'alert').text())

    def test_failures_carry_the_amber_warning_symbol(self):
        for name in ('team-deactivate-no-answer', 'message-compose-offline'):
            svg = self.line(name, 'alert').find('svg')
            self.assertIn('send-line__icon', svg.classes, name)
            self.assertEqual(svg.attrs.get('aria-hidden'), 'true', name)


class MatchFormTeamsTest(unittest.TestCase):
    """Teams added and removed in the match form (the user, 2026-12-15): "Add a
    team" below the teams, with no limit unless the league sets one; "Remove
    team N" at the end of each team from three teams on; the official card
    says what a match of this many teams counts toward."""
    TWO = 'Counts toward the team and player ratings.'
    MORE = 'Counts toward the season standings. Matches with more than two teams are not rated.'
    FUN = 'Just for fun — ratings stay untouched.'

    @staticmethod
    def sides(name: str) -> list[Node]:
        return load(name).find('div', 'sides-form').find_all('fieldset', 'side-form')

    @staticmethod
    def cards(name: str) -> list[str]:
        return [c.find('span', 'choice-card__text').text() for c in load(name).find_all('label', 'choice-card')]

    @staticmethod
    def removes(side: Node) -> list[Node]:
        return [b for b in side.find_all('button') if b.text().startswith('Remove')]

    def test_add_a_team_follows_the_teams(self):
        for name in ('match-create', 'match-edit-3'):
            with self.subTest(name=name):
                form = load(name).find('form')
                blocks = [c for c in form.children if isinstance(c, Node)]
                order = [next((k for k in ('sides-form', 'add-team', 'form-actions') if k in b.classes), None) for b in blocks]
                order = [k for k in order if k]
                self.assertEqual(order, ['sides-form', 'add-team', 'form-actions'])
                add = form.find('div', 'add-team')
                self.assertEqual([(b.text(), b.attrs.get('type')) for b in add.find_all('button')], [('Add a team', 'button')])
                self.assertIn('btn--secondary', add.find('button').classes)
                # The official card says what the teams count toward; no second hint here.
                self.assertIsNone(add.find('p'))

    def test_two_teams_have_nothing_to_remove(self):
        sides = self.sides('match-create')
        self.assertEqual(len(sides), 2)
        self.assertEqual([self.removes(s) for s in sides], [[], []])

    def test_from_three_teams_each_ends_with_its_own_remove(self):
        for name, count in (('match-edit-3', 3), ('match-edit-limit', 6)):
            sides = self.sides(name)
            self.assertEqual(len(sides), count, name)
            for number, side in enumerate(sides, start=1):
                with self.subTest(name=name, team=number):
                    self.assertEqual(side.find('legend', 'side-form__legend').text(), f'Team {number}')
                    last = [c for c in side.children if isinstance(c, Node)][-1]
                    self.assertEqual((last.tag, last.text(), last.attrs.get('type')), ('button', f'Remove team {number}', 'button'))
                    self.assertEqual(last.classes, ['btn', 'btn--secondary', 'btn--small'])

    def test_the_official_card_says_what_this_many_teams_count_toward(self):
        self.assertEqual(self.cards('match-create'), [self.TWO, self.FUN])
        self.assertEqual(self.cards('match-edit-3'), [self.MORE, self.FUN])
        self.assertEqual(self.cards('match-edit-limit'), [self.MORE, self.FUN])

    def test_at_the_limit_only_the_line_is_left(self):
        add = load('match-edit-limit').find('div', 'add-team')
        self.assertEqual(add.find_all('button'), [])
        self.assertEqual([p.text() for p in add.find_all('p')], ['A match can have at most 6 teams.'])
        self.assertEqual(add.find('p').classes, ['field__hint'])

    def test_an_edited_match_is_named_and_saved_as_a_change(self):
        for name, number, back in (('match-edit-3', 21, 'match-3.html'), ('match-edit-limit', 8, 'match-6.html')):
            with self.subTest(name=name):
                main = load(name).find('main')
                self.assertEqual(main.find('h1').text(), f'Edit match #{number}')
                self.assertEqual(links(main.find('nav', 'breadcrumb')), [('Matches', 'matches.html'), (f'Match #{number}', back)])
                self.assertEqual(links(main.find('div', 'form-actions')), [('Cancel', back)])
                self.assertEqual(submit_buttons(load(name))[0].find('span', 'btn__label').text(), 'Save changes')

    def test_the_edited_match_keeps_its_teams_scores_and_colours(self):
        def chosen(side):
            team = next(o.text() for o in side.find('select').find_all('option') if 'selected' in o.attrs)
            score = side.find('input', 'input--num').attrs.get('value')
            colour = next((i.attrs['value'] for i in side.find_all('input') if i.attrs.get('type') == 'radio' and 'checked' in i.attrs), None)
            return team, int(score), colour
        when = next(i for i in load('match-edit-3').find_all('input') if i.attrs.get('id') == 'when')
        self.assertEqual(when.attrs.get('value'), '2026-09-27T18:00')
        self.assertEqual([chosen(s) for s in self.sides('match-edit-3')],
                         [(x['team'], x['score'], x['color']) for x in build.d.MATCH3['sides']])


class MapAndRecordingTest(unittest.TestCase):
    """A match names its map and its recording when they are known, and says
    nothing when they are not (the user, 2026-12-27)."""

    def test_the_recording_stands_under_the_entry_line(self):
        for name, file in (('match', '20260926-1930-official-Treutel-Olson-vs-Leffler-Stark.rec'),
                           ('match-3', '20260927-1800-official-Treutel-Olson-vs-Corwin-Ltd-vs-Leffler-Stark.rec')):
            entered, recording = load(name).find('article', 'match').find_all('p', 'footnote')
            self.assertTrue(entered.text().startswith('Entered '))
            self.assertEqual((recording.text(), links(recording)), (f'Recording on Owl CTF: {file}', []))

    def test_a_match_without_them_says_nothing(self):
        for name in ('match-late', 'match-6'):
            match = load(name).find('article', 'match')
            self.assertIsNone(match.find(cls='match__map'))
            self.assertIsNone(match.find(cls='match__server'))
            self.assertEqual(len(match.find_all('p', 'footnote')), 1)

    def test_the_form_offers_the_maps_played_and_another(self):
        for name, chosen in (('match-create', 'hix'), ('match-create-start', 'Not known'), ('match-create-map', 'Another map…')):
            field = by_id(load(name), 'map')
            options = field.find_all('option')
            self.assertEqual([o.text() for o in options], ['Not known', 'hix', 'Pillbox', 'Two Castles', 'Another map…'])
            self.assertEqual([o.text() for o in options if 'selected' in o.attrs], [chosen])

    def test_the_form_asks_for_the_server_before_the_map(self):
        for name, chosen in (('match-create', 'Owl CTF'), ('match-create-start', 'Not known'), ('match-edit-3', 'Owl CTF')):
            page = load(name)
            section = page.find('fieldset', 'form-section')
            self.assertEqual(section.find('legend').text(), 'Time, server, and map')
            self.assertEqual([x.attrs['for'] for x in section.find_all('label')], ['when', 'duration', 'server', 'map', 'map-name'])
            options = by_id(page, 'server').find_all('option')
            self.assertEqual([o.text() for o in options], ['Not known', 'Owl CTF', 'Owl CTF 2', 'Practice'])
            self.assertEqual([o.text() for o in options if 'selected' in o.attrs], [chosen])

    def test_a_forgotten_name_is_asked_for_at_the_field(self):
        page = load('match-create-map')
        message = 'Enter the name of the map, or choose “Not known”.'
        self.assertEqual(links(page.find(cls='alert--error')), [('Name of the map: ' + message, '#map-name')])
        self.assertEqual(page.find('p', 'field__error').text(), message)
        # The error right below its field, then the hint; read in that order too.
        field = by_id(page, 'map-name')
        self.assertEqual(field.attrs['aria-describedby'], 'map-name-error map-name-hint')
        below = [c for c in field.parent.children if isinstance(c, Node)]
        self.assertEqual([c.attrs.get('id') for c in below[-3:]], ['map-name', 'map-name-error', 'map-name-hint'])


class MapsPagesTest(unittest.TestCase):
    """Those who correct matches let one name of a map count as another (the
    user, 2026-12-27)."""

    def test_the_specimen_lists_them(self):
        index = (build.ROOT / 'daylight' / 'index.html').read_text()
        for name in ('maps', 'maps-counted', 'maps-none', 'map-count-as'):
            self.assertIn(f'href="pages/{name}.html"', index)

    def rows(self, name: str) -> list[list[str]]:
        return [[r.find('bdi').text(), r.find(cls='league-pages__state').text() if r.find(cls='league-pages__state') else '',
                 r.find('td').text(), r.find_all('td')[1].find(cls='btn').attrs['aria-label']]
                for r in load(name).find('tbody').find_all('tr')]

    def test_the_list_says_what_counts_as_what(self):
        self.assertEqual(self.rows('maps'), [
            ['hix', '', '96', 'Count as…: hix'], ['hix-2026', '', '12', 'Count as…: hix-2026'],
            ['Pillbox', '', '41', 'Count as…: Pillbox'], ['Two Castles', '', '7', 'Count as…: Two Castles']])
        self.assertEqual(self.rows('maps-counted')[:2], [
            ['hix', 'Includes hix-2026', '108', 'Count as…: hix'], ['hix-2026', 'Counts as hix', '12', 'Count separately: hix-2026']])
        self.assertEqual(load('maps-counted').find(cls='alert--success').text(), 'hix-2026 now counts as hix.')

    def test_the_form_names_the_effect_and_the_way_back(self):
        page = load('map-count-as')
        self.assertEqual(page.find('h1').text(), 'Count hix-2026 as another map')
        self.assertEqual([o.text() for o in by_id(page, 'counts-as').find_all('option')], ['Choose a map', 'hix', 'Pillbox', 'Two Castles'])
        self.assertEqual(by_id(page, 'counts-as-hint').text(), 'Its 12 matches and all new ones will show the map you choose. '
                         'To undo this, choose “Count separately” on the Maps page.')

    def test_without_maps_the_page_says_when_one_comes(self):
        main = load('maps-none').find('main')
        self.assertEqual(main.find('p', 'empty').text(), 'No maps yet. A map appears here once a match names it.')
        self.assertIsNone(main.find('table'))


class SeasonPageTest(unittest.TestCase):
    """The running season (the user, 2026-12-28): head, standings, figures, maps, players, past seasons."""

    def setUp(self):
        self.page = load('seasons').find('main')

    def rows(self, caption: str) -> list[list[str]]:
        table = next(t for t in self.page.find_all('table') if t.find('caption').text() == caption)
        return [[c.text() for c in r.children if isinstance(c, Node)] for r in table.find('tbody').find_all('tr')]

    def test_the_specimen_and_the_menu_lead_there(self):
        self.assertIn('href="pages/seasons.html"', (build.ROOT / 'daylight' / 'index.html').read_text())
        for name in ('home', 'seasons'):
            self.assertIn('seasons.html', [a.attrs.get('href') for a in load(name).find('header', 'site-header').find_all('a')])

    def test_the_sections_in_their_order(self):
        self.assertEqual(self.page.find('h1').text(), 'Summer 2026')
        self.assertEqual([h.text() for h in self.page.find_all('h2')],
                         ['Team standings', 'Season in numbers', 'Most played maps', 'Most active players', 'Past seasons'])

    def test_the_maps_say_how_many_matches_were_official_and_fun(self):
        self.assertEqual(self.rows('Most played maps'), [
            ['1', 'hix 21 official · 4 fun', '21', '4', '25'],
            ['2', 'Pillbox 9 official · 2 fun', '9', '2', '11'],
            ['3', 'Two Castles 3 official · 1 fun', '3', '1', '4'],
        ])

    def test_a_map_leads_to_its_matches_of_the_season(self):
        links = self.page.find('table', 'season-maps').find_all('a')
        self.assertEqual([a.find('bdi').text() for a in links], build.d.MAPS)
        self.assertEqual(links[0].attrs['href'], 'matches-map.html')
        self.assertEqual(by_id(load('matches-map'), 'matches-found-title').text(), 'Matches on hix in Summer 2026')

    def test_the_figures_agree_with_the_lists(self):
        figures = {i.find('dt').text(): int(i.find('dd').text()) for i in self.page.find_all(cls='stats__item')}
        standings = self.rows('Team standings')
        self.assertEqual(figures['Official matches'], sum(int(r[2]) for r in standings) / 2)
        self.assertEqual(figures['Active teams'], len(standings))
        self.assertEqual(figures['Active players'], len(self.rows('Most active players')))
        # Not every match names its map, and no sentence says so.
        maps = self.rows('Most played maps')
        self.assertLess(sum(int(r[2]) for r in maps), figures['Official matches'])
        self.assertLess(sum(int(r[3]) for r in maps), figures['Fun matches'])

    def test_the_standings_add_up(self):
        rows = self.rows('Team standings')
        for r in rows:
            won, drawn, lost = map(int, r[3:6])
            self.assertEqual([int(r[2]), int(r[7])], [won + drawn + lost, 4 * won + 2 * drawn + lost])
        self.assertEqual(sum(int(r[3]) for r in rows), sum(int(r[5]) for r in rows))
        self.assertEqual([r[0] for r in rows], ['1', '2', '3', '4', '5', '6', '7', '7', '9'])


class SideWithoutATeamTest(unittest.TestCase):
    """A side without a league team is named after its colour: a dot and "Red",
    never a link (the user, 2026-12-26)."""
    OFFICIAL = 'Only the players are rated, as one side has no league team. The match does not count in the season standings.'

    def names(self, page: str) -> list[Node]:
        return load(page).find('ol', 'standing').find_all(cls='standing__name')

    def test_the_match_page_shows_the_colour_with_its_dot_and_no_link(self):
        red, team = self.names('match-colour')
        self.assertEqual((red.text(), links(red)), ('Red', []))
        self.assertEqual(red.find(cls='swatch').attrs.get('data-color'), 'red')
        self.assertEqual(red.find(cls='swatch').attrs.get('aria-hidden'), 'true')
        self.assertEqual(links(team), [('Corwin Ltd', '#team')])

    def test_the_colour_is_said_once(self):
        red, team = load('match-colour').find('ol', 'standing').find_all('li', 'standing__row')
        self.assertIsNone(red.find(cls='standing__colour'))
        self.assertEqual(team.find(cls='standing__colour').text(), 'Green')

    def test_headline_and_players_say_only_the_word(self):
        page = load('match-colour')
        self.assertEqual(page.find('h1').text(), 'Red beat Corwin Ltd 8–4')
        self.assertIsNone(page.find('h1').find(cls='swatch'))
        titles = page.find_all('h3', 'lineup__title')
        self.assertEqual([t.text() for t in titles], ['Red', 'Corwin Ltd'])
        self.assertEqual([t.find(cls='swatch') for t in titles], [None, None])

    def test_only_the_players_are_rated(self):
        page = load('match-colour')
        self.assertIn('standing--unrated', page.find('ol', 'standing').classes)
        self.assertEqual(page.find('p', 'standing-note').text(), self.OFFICIAL)
        self.assertEqual(len(page.find_all('span', 'lineup__rating')), 4)

    def test_red_has_no_other_matches(self):
        self.assertIsNone(load('match-colour').find('section', 'more-results'))

    def test_a_fun_match_of_two_colours(self):
        page = load('match-colour-fun')
        self.assertEqual([n.text() for n in self.names('match-colour-fun')], ['Red', 'Green'])
        self.assertIsNone(page.find('p', 'standing-note'))
        self.assertEqual(page.find_all('span', 'lineup__rating'), [])

    def test_a_late_entry_changed_the_ratings_of_the_players(self):
        self.assertIn('changed the ratings of its players in every match they played since 26 Sep.',
                      build.late_entry({**build.d.MATCH_COLOUR, 'entered_datetime': '2026-10-08T20:10Z'})[1])

    def test_not_rated_without_players_on_both_sides(self):
        red, team = build.d.MATCH_COLOUR['sides']
        self.assertEqual(build.result_note({**build.d.MATCH_COLOUR, 'sides': [{**red, 'players': []}, team]}),
                         'Not rated: one side has no league team, and players are not recorded on both sides.')

    def test_the_list_names_the_colour_and_says_who_is_rated(self):
        fun, official, three = load('matches-colours').find('table', 'match-table').find_all('tbody')
        names = [[t.text() for t in g.find_all('td', 'match-table__team')] for g in (fun, official, three)]
        self.assertEqual(names, [['Red, winner', 'Green'], ['Red, winner', 'Corwin Ltd'],
                                 ['Treutel-Olson, winner', 'Leffler-Stark', 'Blue']])
        self.assertEqual([[t.text() for t in g.find_all('span', 'tag')] for g in (fun, official, three)],
                         [['Fun match'], ['Only players rated'], ['Not rated']])
        self.assertEqual(links(official.find('td', 'match-table__team')), [])
        self.assertEqual(official.find(cls='match-table__change').text(), '')

    def test_deleting_it_moves_only_the_ratings_of_players(self):
        effects = build.delete_effects(build.d.MATCH_COLOUR)
        self.assertIn('The ratings of its players, and of all later matches, are recalculated as if it had never been played.', effects)
        self.assertFalse([t for t in effects if 'standings' in t or 'its teams and players, and' in t])

    def test_the_form_offers_no_league_team_right_after_the_empty_choice(self):
        for name in ('match-create', 'match-create-colour', 'match-edit-3'):
            for select in load(name).find('div', 'sides-form').find_all('select'):
                with self.subTest(page=name):
                    first, second = select.find_all('option')[:2]
                    self.assertEqual((first.text(), first.attrs.get('value')), ('Choose a team', ''))
                    self.assertEqual((second.text(), second.attrs.get('value')), ('No league team', 'none'))

    def test_a_new_match_starts_without_teams(self):
        sides = load('match-create-start').find('div', 'sides-form').find_all('fieldset', 'side-form')
        self.assertEqual([next(o.text() for o in s.find_all('option') if 'selected' in o.attrs) for s in sides],
                         ['Choose a team', 'Choose a team'])

    def test_the_form_asks_for_the_colour(self):
        page = load('match-create-colour')
        side = page.find('fieldset', 'side-form')
        group = side.find('fieldset', 'choice-row')
        self.assertEqual(group.find('legend').text(), 'Team color')
        self.assertEqual([p.text() for p in group.find_all('p')],
                         ['Choose a color: this side has no league team.',
                          'Optional for a league team. Without one, the color is the side’s name.'])
        self.assertEqual(links(page.find(cls='alert--error')),
                         [('Team color 1: Choose a color: this side has no league team.', '#color1')])
        self.assertEqual(page.find('span', 'choice-card__text').text(),
                         'Counts only for the ratings of the players you enter, as one side has no league team.')

    def test_what_the_official_card_says(self):
        for sides, colours, text in ((2, 0, 'Counts toward the team and player ratings.'),
                                     (2, 2, 'Needs at least one league team.'), (3, 3, 'Needs at least one league team.'),
                                     (3, 1, 'Does not count toward ratings or the season standings.')):
            with self.subTest(sides=sides, colours=colours):
                self.assertEqual(build.official_text(sides, colours), text)


class DangerActionIconTest(unittest.TestCase):
    """Red does not imply an icon: the bin only for final deletion, so
    Deactivate is text only (the user, 2026-12-17, after a review)."""

    def test_deactivate_is_text_only(self):
        for name in ('team-captain', 'team-admin'):
            with self.subTest(page=name):
                button = next(a for a in load(name).find_all('a', 'btn--danger') if a.text() == 'Deactivate')
                self.assertIsNone(button.find('svg'))


class FunMatchTagTest(unittest.TestCase):
    """The short tag stays beside the date on a phone (the user, 2026-12-24)."""

    def test_a_fun_match_says_only_that(self):
        seen = 0
        for path in sorted(PAGES_DIR.glob('*.html')):
            for tag in load(path.stem).find_all('span', 'tag--fun'):
                seen += 1
                with self.subTest(page=path.stem):
                    self.assertEqual(tag.text(), 'Fun match')
        self.assertGreater(seen, 0)


if __name__ == '__main__':
    unittest.main()

