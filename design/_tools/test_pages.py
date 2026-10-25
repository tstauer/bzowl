#!/usr/bin/env python3
"""Checks pages of the Daylight reference that were taken over from a
proposal, so a later change cannot quietly undo them.

Usage:  python3 design/_tools/test_pages.py
The checks build the reference first.
"""

from __future__ import annotations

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

    def test_a_row_shows_country_rating_and_last_login(self):
        cells = [c.text() for c in self.rows()['vhackett'].find_all('td')]
        self.assertEqual(cells, ['United States', '1209', '48 min ago'])

    def test_a_member_who_never_logged_in_says_never(self):
        self.assertEqual(self.rows()['Quillon'].find_all('td')[-1].text(), 'never')

    def test_phones_get_country_and_last_login_under_the_name(self):
        meta = self.rows()['vhackett'].find(cls='row-meta')
        self.assertEqual(meta.text(), 'United States · 48 min ago')

    def test_heading_counts_the_members(self):
        titles = [h.text() for h in load('team').find('main').find_all('h2')]
        self.assertIn('Roster (8)', titles)

    def test_team_head_counts_the_same_members(self):
        self.assertIn('8 members', load('team').find(cls='page-head__lede').text())


class RelativeTimeTest(unittest.TestCase):
    """Relative times as the proposal writes them (js/live.js relative()),
    counted from the reference time Sun 27 Sep 2026, 20:00 UTC."""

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
        self.assertEqual(titles, ['About the team', 'Statistics', 'Pending invitations', 'Roster (8)'])

    def test_invitations_share_the_column_with_statistics(self):
        side = load('team').find(cls='team-side')
        self.assertEqual([h.text() for h in side.find_all('h2')], ['Statistics', 'Pending invitations'])

    def test_an_invitation_names_the_player(self):
        self.assertEqual([n.text() for n in self.box().find_all(cls='person__name')], ['blinkfast'])

    def test_an_invitation_says_who_invited_and_when_it_expires(self):
        self.assertEqual(self.box().find(cls='person__also').text(), 'invited by candido.herzog 2 days ago; expires in 5 days')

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


if __name__ == '__main__':
    unittest.main()
