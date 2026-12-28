"""Demo content shared by all design-system mockups.

Team names and ratings mirror the Foundry fixtures (the same data the theme
shots in var/theme-shots render), so proposals stay comparable with the
current themes. Callsigns, messages and the CMS copy are invented.

The mockups are "seen" on Sun 27 Sep 2026, around 20:00 UTC: relative times
("2 h ago", "yesterday") and dates must agree with that moment. Dates read
day first ("26 Sep", "Sat, 26 Sep 2026"), the same everywhere.
"""

from datetime import datetime, timedelta

LEAGUE = 'Owl League'
DEFAULT_RATING = 1200


class Colour(str):
    """The name of a side without a league team: "Red" (the user, 2026-12-26)."""

# (name, rating, activity, members, has_official_matches)
TEAMS = [
    ('Treutel-Olson', 1260, 7.87, 8, True),
    ('Wilkinson, Swift and Fadel', 1259, 13.13, 4, True),
    ('Leffler-Stark', 1244, 11.27, 9, True),
    ('Corwin Ltd', 1237, 4.33, 2, True),
    ('Win Team A', 1225, 2.00, 16, True),
    ('Draw Team A', 1200, 2.00, 9, True),
    ('Draw Team B', 1200, 2.00, 12, True),
    ('Fun Team A', 1200, 2.00, 8, True),
    ('Fun Team B', 1200, 2.00, 3, True),
    ('Test User Team', 1200, 0.00, 6, False),
    ('TS User Team', 1200, 0.00, 12, False),
    ('Abbott, Dach and Marquardt', 1186, 10.20, 12, True),
    ('Kub-Rempel', 1181, 3.40, 7, True),
    ('Win Team B', 1175, 2.00, 16, True),
    ('Johnston-Hand', 1173, 2.67, 6, True),
    ('Runte-Fadel', 1169, 2.60, 15, True),
    ('Halvorson-Gulgowski', 1158, 5.33, 2, True),
    ('Koelpin-Batz', 1139, 5.20, 10, True),
]

# The last match of each active team, from the data proposal (the Active
# tab's "Last match"); every one lies within the 45 days before NOW_ISO.
LAST_MATCH = {
    'Treutel-Olson': '2026-09-27T18:00Z', 'Wilkinson, Swift and Fadel': '2026-09-24T19:00Z',
    'Leffler-Stark': '2026-09-27T18:00Z', 'Corwin Ltd': '2026-09-27T18:00Z', 'Win Team A': '2026-09-12T19:00Z',
    'Draw Team A': '2026-09-25T19:00Z', 'Draw Team B': '2026-09-25T19:00Z', 'Fun Team A': '2026-09-21T17:00Z',
    'Fun Team B': '2026-09-21T17:00Z', 'Abbott, Dach and Marquardt': '2026-09-23T18:30Z',
    'Kub-Rempel': '2026-09-19T19:00Z', 'Win Team B': '2026-09-14T20:00Z', 'Johnston-Hand': '2026-09-22T19:00Z',
    'Runte-Fadel': '2026-09-18T19:00Z', 'Halvorson-Gulgowski': '2026-09-23T18:30Z', 'Koelpin-Batz': '2026-09-22T19:00Z',
}

# Rating tiers (proposal): thresholds relative to the configured default
# rating, so a league that tunes elo.default_rating keeps sensible badges.
# Tier 0 = no official match yet ("new"), never "worst".
TIERS = [
    (4, 'A', DEFAULT_RATING + 50, 'Tier A'),
    (3, 'B', DEFAULT_RATING + 20, 'Tier B'),
    (2, 'C', DEFAULT_RATING - 20, 'Tier C'),
    (1, 'D', -10**9, 'Tier D'),
]


def tier_of(rating: int, rated: bool) -> tuple[int, str, str]:
    if not rated:
        return 0, 'N', 'New team, no official match yet'
    for level, letter, threshold, label in TIERS:
        if rating >= threshold:
            limit = f'{threshold}+' if threshold > 0 else f'below {DEFAULT_RATING - 20}'
            return level, letter, f'{label}, rating {limit}'
    raise AssertionError


# (callsign, team, country, joined, last seen, online)
PLAYERS = [
    ('candido.herzog', 'Treutel-Olson', 'DE', 'Mar 2019', '2 min ago', True),
    ('vhackett', 'Treutel-Olson', 'US', 'Jan 2021', '5 min ago', True),
    ('Løkke', 'Leffler-Stark', 'DK', 'Jun 2016', '6 min ago', True),
    ('randi.borer', 'Halvorson-Gulgowski', 'CA', 'Oct 2022', '9 min ago', True),
    ('Zoë_K', 'Wilkinson, Swift and Fadel', 'NL', 'Feb 2020', '11 min ago', True),
    ('referee', None, 'DE', 'Sep 2026', '12 min ago', True),
    ('Ştefan.P', 'Corwin Ltd', 'RO', 'Aug 2018', '14 min ago', True),
    ('player', 'Treutel-Olson', 'DE', 'Sep 2026', 'online', True),
    ('player2', 'Halvorson-Gulgowski', 'GB', 'Sep 2026', '1 h ago', False),
    ('Mirabelle', 'Leffler-Stark', 'FR', 'May 2015', '3 h ago', False),
    ('nth_degree', 'Kub-Rempel', 'AU', 'Dec 2012', 'yesterday', False),
    ('blinkfast', None, 'SE', 'Apr 2024', 'yesterday', False),
    ('Kreuzfeuer', 'Abbott, Dach and Marquardt', 'AT', 'Jul 2011', '2 days ago', False),
    ('tankgirl', 'Treutel-Olson', 'IE', 'Nov 2017', '3 days ago', False),
    ('Łukasz.W', 'Runte-Fadel', 'PL', 'Jan 2014', '5 days ago', False),
    ('admin', None, 'DE', 'Sep 2026', '1 week ago', False),
]

# The forum's account numbers, as far as a page shows one (players-search-bzid).
PLAYER_BZIDS = {'Kreuzfeuer': '60452'}

# The player list's Rating column (the data proposal's numbers; the same as in
# the roster and the matches).
PLAYER_RATINGS = {
    'candido.herzog': 1240, 'vhackett': 1209, 'Løkke': 1251, 'randi.borer': 1188,
    'Zoë_K': 1236, 'referee': 1200, 'Ştefan.P': 1219, 'player': 1192, 'player2': 1171,
    'Mirabelle': 1204, 'nth_degree': 1197, 'blinkfast': 1200, 'Kreuzfeuer': 1183,
    'tankgirl': 1228, 'Łukasz.W': 1166, 'admin': 1200,
}

# The player list's Activity column: match minutes of the last 45 days / 15,
# made up for the demo; "player" has its page's number.
PLAYER_ACTIVITY = {
    'candido.herzog': 6.00, 'vhackett': 4.00, 'Løkke': 8.00, 'randi.borer': 2.00,
    'Zoë_K': 5.33, 'referee': 0.00, 'Ştefan.P': 3.33, 'player': 5.33, 'player2': 2.00,
    'Mirabelle': 6.67, 'nth_degree': 1.33, 'blinkfast': 0.00, 'Kreuzfeuer': 4.00,
    'tankgirl': 2.67, 'Łukasz.W': 3.33, 'admin': 0.00,
}

# The player list's Last seen: when the player's browser last had the site
# open (the presence heartbeat), for everyone; "now" is NOW_ISO.
PLAYER_SEEN = {
    'candido.herzog': '2026-09-27T19:58Z', 'vhackett': '2026-09-27T19:55Z', 'Løkke': '2026-09-27T19:54Z',
    'randi.borer': '2026-09-27T19:51Z', 'Zoë_K': '2026-09-27T19:49Z', 'referee': '2026-09-27T19:48Z',
    'Ştefan.P': '2026-09-27T19:46Z', 'player': '2026-09-27T20:00Z', 'player2': '2026-09-27T19:00Z',
    'Mirabelle': '2026-09-27T17:00Z', 'nth_degree': '2026-09-26T18:00Z', 'blinkfast': '2026-09-26T12:00Z',
    'Kreuzfeuer': '2026-09-25T20:00Z', 'tankgirl': '2026-09-24T19:00Z', 'Łukasz.W': '2026-09-22T20:00Z',
    'admin': '2026-09-20T20:00Z',
}

# Who plays on each game server now (the data proposal's callsigns per server).
SERVERS_ONLINE = [
    ('league.bzflag.example:5154', 'Owl CTF', ['candido.herzog', 'vhackett', 'Løkke']),
    ('league.bzflag.example:5155', 'Owl CTF 2', []),
    ('practice.example.org:5154', 'Practice', ['blinkfast']),
]

# Match detail (match #20)
MATCH = {
    'id': 20,
    'type': 'official',
    'when': 'Sat, 26 Sep 2026',
    'time': '19:30 UTC',
    'datetime': '2026-09-26T19:30Z',
    'duration': 30,
    'server': 'Owl CTF',
    'map': 'hix',
    'recording': '20260926-1930-official-Treutel-Olson-vs-Leffler-Stark.rec',
    'entered_by': 'candido.herzog',
    'entered_at': 'Sat, 26 Sep 2026, 20:31 UTC',
    'edited_by': 'referee',
    'edited_at': 'Sat, 26 Sep 2026, 20:35 UTC',
    'sides': [
        {
            'team': 'Treutel-Olson', 'score': 5, 'color': 'red', 'color_label': 'Red',
            'old': 1246, 'new': 1260,
            'players': [('candido.herzog', 1231, 1240), ('vhackett', 1198, 1209), ('player', 1180, 1192)],
        },
        {
            'team': 'Leffler-Stark', 'score': 3, 'color': 'green', 'color_label': 'Green',
            'old': 1258, 'new': 1244,
            'players': [('Løkke', 1262, 1251), ('Mirabelle', 1214, 1204)],
        },
    ],
}

# The maps of earlier matches, which the match form offers.
MAPS = ['hix', 'Pillbox', 'Two Castles']

# The running season (seasons): each team's wins, draws, and losses. The wins
# add up to the losses, as every match has two teams.
SEASON_STANDINGS = [
    ('Wilkinson, Swift and Fadel', 9, 2, 3), ('Leffler-Stark', 8, 1, 3), ('Treutel-Olson', 7, 2, 3),
    ('Abbott, Dach and Marquardt', 5, 1, 4), ('Corwin Ltd', 3, 1, 2), ('Halvorson-Gulgowski', 2, 1, 3),
    ('Koelpin-Batz', 1, 1, 6), ('Runte-Fadel', 1, 1, 6), ('Johnston-Hand', 0, 0, 6),
]
SEASON_FUN_MATCHES = 9
# Official and fun matches on each map; some matches name none.
SEASON_MAPS = [('hix', 21, 4), ('Pillbox', 9, 2), ('Two Castles', 3, 1)]
# Official and fun matches of each player, 30 minutes each.
SEASON_PLAYERS = [
    ('candido.herzog', 10, 3), ('Løkke', 11, 2), ('Zoë_K', 10, 2), ('tankgirl', 9, 2), ('Mirabelle', 8, 2), ('vhackett', 7, 1),
    ('Kreuzfeuer', 7, 0), ('player', 5, 2), ('Ştefan.P', 4, 1), ('Łukasz.W', 3, 0), ('randi.borer', 2, 1), ('nth_degree', 0, 2),
]
PAST_SEASONS = [
    ('Spring 2026', 'Winner: Leffler-Stark · 41 points · 38 official matches'),
    ('Winter 2026', 'Winners (shared): Treutel-Olson, Wilkinson, Swift and Fadel · 36 points · 35 official matches'),
    ('Fall 2025', 'Winner: Treutel-Olson · 44 points · 40 official matches'),
]

# Big numbers (match-big-numbers): a 45-minute match won 27:25, with
# ratings far from the start, as in the data proposal's overflow state.
MATCH_BIG = {**MATCH, 'duration': 45, 'sides': [
    {**MATCH['sides'][0], 'score': 27, 'old': 1735, 'new': 1751,
     'players': [('candido.herzog', 1712, 1727), ('vhackett', 1698, 1714), ('player', 1680, 1696)]},
    {**MATCH['sides'][1], 'score': 25, 'old': 1571, 'new': 1555,
     'players': [('Løkke', 1580, 1564), ('Mirabelle', 1549, 1533)]},
]}

# The other matches of the match page's teams, by date played (made up; the
# three-team match is MATCH_LIST's #21).
MATCH_BETWEEN = [
    (21, 'Sun 27 Sep, 18:00 UTC', 'official', [('Treutel-Olson', 6), ('Corwin Ltd', 4), ('Leffler-Stark', 1)]),
    (11, 'Sat 12 Sep, 19:30 UTC', 'official', [('Leffler-Stark', 4, 1250, 1262), ('Treutel-Olson', 2, 1244, 1232)]),
    (7, 'Sat 29 Aug, 19:30 UTC', 'official', [('Treutel-Olson', 3, 1238, 1238), ('Leffler-Stark', 3, 1250, 1250)]),
    (3, 'Sat 15 Aug, 19:00 UTC', 'official', [('Treutel-Olson', 6, 1226, 1238), ('Leffler-Stark', 1, 1262, 1250)]),
]

# The other matches between any two of MATCH3's teams, by date played (made up).
MATCH3_BETWEEN = [
    (20, 'Sat 26 Sep, 19:30 UTC', 'official', [('Treutel-Olson', 5, 1246, 1260), ('Leffler-Stark', 3, 1258, 1244)]),
    (11, 'Sat 12 Sep, 19:30 UTC', 'official', [('Leffler-Stark', 4, 1250, 1262), ('Treutel-Olson', 2, 1244, 1232)]),
    (9, 'Sat 5 Sep, 19:00 UTC', 'official', [('Corwin Ltd', 2, 1240, 1234), ('Treutel-Olson', 4, 1238, 1244)]),
]

# News, newest first: (title, date, ISO date, author, body as sanitized HTML,
# the way NewsEntityListener stores Markdown). The home page shows the newest
# entry always and the next ones only while they are at most NEWS_FRESH_DAYS
# old (HomePageService::keepFresh()): on 27 Sep that is the first two; the
# third is 15 days old and only counts in "All N news". The newest is long on
# purpose (a list, a heading, a link), so the shots show a long post on phones.
NOW_ISO = '2026-09-27T20:00:00Z'
# The last update of "Online now" before the connection was lost (players-stale).
ONLINE_LOST_ISO = '2026-09-27T19:52Z'
# The last answer of Owl CTF 2 when it stops answering (players-server-silent).
# A busy league evening (players-crowd): 32 online, 13 on Owl CTF, 9 on Owl CTF 2,
# 2 on Practice and 8 only on this website. The callsigns that are not in
# PLAYERS, with their team (None: no team); Saxifrage is on Treutel-Olson's roster.
CROWD_PLAYERS = [
    ('Saxifrage', 'Treutel-Olson'), ('Vex', 'Runte-Fadel'), ('Fennek', 'Runte-Fadel'), ('hazel', 'Runte-Fadel'),
    ('GoldenRetriever', 'Wilkinson, Swift and Fadel'), ('Thunderclap', 'Corwin Ltd'), ('rook', None),
    ('ShadowOfTheOwl', 'Abbott, Dach and Marquardt'), ('pancake.sorcerer', 'Corwin Ltd'),
    ('M_A_X', 'Halvorson-Gulgowski'), ('Brennnessel', 'Kub-Rempel'), ('Nightjar_77', 'Abbott, Dach and Marquardt'),
    ('jo', None), ('Oskar.L', None), ('tidewater', 'Runte-Fadel'), ('wrenfield', None),
]
# A callsign of 30 characters online on an ordinary evening (players-long-callsign),
# on Treutel-Olson as on the roster of 17.
LONG_CALLSIGN = ('xX_ThunderPyramidTeleporter_Xx', 'Treutel-Olson')
SERVERS_ONLINE_CROWD = [
    ('league.bzflag.example:5154', 'Owl CTF', ['candido.herzog', 'vhackett', 'Løkke', 'tankgirl', 'Mirabelle', 'Kreuzfeuer',
                                              'Łukasz.W', 'Vex', 'Fennek', 'hazel', 'GoldenRetriever', 'Thunderclap', 'rook']),
    ('league.bzflag.example:5155', 'Owl CTF 2', ['randi.borer', 'Zoë_K', 'nth_degree', 'ShadowOfTheOwl', 'pancake.sorcerer',
                                                'M_A_X', 'Brennnessel', 'Nightjar_77', 'jo']),
    ('practice.example.org:5154', 'Practice', ['blinkfast', 'Oskar.L']),
]
ON_SITE_CROWD = {'candido.herzog', 'vhackett', 'Løkke', 'randi.borer', 'Zoë_K', 'referee', 'Ştefan.P', 'player',
                 'player2', 'admin', 'Saxifrage', 'tidewater', 'wrenfield'}

SERVER_LAST_ANSWER = ('Owl CTF 2', '2026-09-27T19:42Z')
# A callsign on Practice that matches no league account (players-guest).
SERVER_GUESTS = {'Practice': ['roadkill']}
NEWS_FRESH_DAYS = 14

NEWS = [
    ('Season 12 starts on 3 October', '27 Sep', '2026-09-27T09:00:00Z', 'admin',
     '<p>The new season starts next week. Registration is open until Friday, 2 October, 20:00 UTC.</p>'
     '<ul><li>Register your team</li><li>Confirm your roster (at least three players)</li><li>Schedule your first match with the other captain</li></ul>'
     '<h2>What changes</h2>'
     '<p>Official matches now count their length: a 45-minute match moves the rating <strong>1.5 times</strong> as much as a 30-minute one. '
     'Fun matches still never touch the rating.</p>'
     '<p>Questions? Read the <a href="#rules">league rules</a> or ask the council by private message.</p>'),
    ('New server: Practice', '18 Sep', '2026-09-18T17:30:00Z', 'Løkke',
     '<p>A practice server is online for warm-ups and try-outs. It does <em>not</em> count towards the rating.</p>'),
    ('Ratings now count match length', '12 Sep', '2026-09-12T16:00:00Z', 'admin',
     '<p>The rule now reads:</p><blockquote><p>A 45-minute match moves the rating 1.5 times as much as a 30-minute one.</p></blockquote>'
     '<p>Short matches count less.</p>'),
]

# The news page lists every entry, the stale ones too.
NEWS_ARCHIVE = NEWS + [
    ('Summer cup results', '30 Aug', '2026-08-30T21:00:00Z', 'Mirabelle',
     '<p>Treutel-Olson won the summer cup ahead of Leffler-Stark. Thanks to everyone who played and refereed!</p>'),
]

# "Your team" on the home page for persona "player" (Treutel-Olson):
# rank among the rated teams, the record over official two-team matches, and
# the last three matches (id, played, sentence, change or None, rating after).
YOUR_TEAM = {
    'team': 'Treutel-Olson', 'rating': 1260, 'rank': 1,
    'won': 9, 'drawn': 2, 'lost': 3,
    'last': [
        (21, 'Sun 27 Sep, 18:00 UTC', '1st of 3 with Corwin Ltd and Leffler-Stark', None, None),
        (20, 'Sat 26 Sep, 19:30 UTC', 'Won 5:3 against Leffler-Stark', 14, 1260),
        (15, 'Sat 19 Sep, 19:00 UTC', 'Won 4:2 against Kub-Rempel', 14, 1246),
    ],
    # The rating line: the rating after each rated match, in played order
    # (9 won, 2 drawn, 3 lost; the 3-team match on 27 Sep is not rated).
    'start': 1200,
    'history': [
        ('2 Aug 2026', 1188), ('5 Aug 2026', 1176), ('9 Aug 2026', 1190), ('12 Aug 2026', 1189),
        ('16 Aug 2026', 1201), ('19 Aug 2026', 1214), ('23 Aug 2026', 1203), ('29 Aug 2026', 1212),
        ('2 Sep 2026', 1220), ('6 Sep 2026', 1219), ('9 Sep 2026', 1226), ('13 Sep 2026', 1232),
        ('19 Sep 2026', 1246), ('26 Sep 2026', 1260),
    ],
}

# Rating line samples for the specimen: (start, history, label)
RATING_LINE_SAMPLES = [
    (1200, [('3 Sep 2026', 1203), ('10 Sep 2026', 1200), ('17 Sep 2026', 1202)],
     'Small changes: the span is at least 100 points'),
    (1200, [('20 Sep 2026', 1188), ('27 Sep 2026', 1171), ('4 Oct 2026', 1159)],
     'Only falls: the last point is the lowest, so no extra label'),
    (1200, [('26 Sep 2026', 1214)], 'One rated match: the sentence alone'),
    (1200, [], 'No rated match yet'),
]

# Team page of Treutel-Olson (templates/pages/team/show.html.twig): the same
# record as "Your team", plus the facts of the About card.
TEAM_PAGE = {
    'captain': 'candido.herzog', 'founded': '12 Mar 2019', 'members': 8,
    'joining': 'Invite only: players join when the captain invites them',
    'activity': 4.20, 'last_match': ('27 Sep', '2026-09-27T18:00Z'),
    'not_counted': '27 Sep, 3 teams',
    # The description as the app stores it after Markdown and the sanitizer
    # (from the data proposal).
    # The description as the captain typed it (TeamEntity::rawDescription),
    # with a picture from another website that saving removes.
    'raw_description': (
        'Capture the flag since 2019, mostly on Owl CTF. **Summer cup winners 2026.**\n\n'
        '# Practice\n\n'
        'Wednesdays from 19:00 UTC on the Practice server. Guests are welcome, no need to ask.\n\n'
        '# Joining\n\n'
        'We play invite only. Write to candido.herzog with:\n\n'
        '- your time zone\n'
        '- the evenings you can play\n\n'
        '![Our crest](https://i.imgur.example/to-crest.png)'
    ),
    'description': (
        '<p>Capture the flag since 2019, mostly on Owl CTF. <strong>Summer cup winners 2026.</strong></p>'
        '<h3>Practice</h3><p>Wednesdays from 19:00 UTC on the Practice server. Guests are welcome, no need to ask.</p>'
        '<h3>Joining</h3><p>We play invite only. Write to candido.herzog with:</p>'
        '<ul><li>your time zone</li><li>the evenings you can play</li></ul>'
    ),
}

# The roster of Treutel-Olson, captain first (from the data proposal, with
# its player1 as this mockup's "player"): country, the member's own
# rating, last seen on this website as in the player list (None: never).
# Two members have uploaded a picture.
TEAM_ROSTER = [
    ('candido.herzog', 'DE', 1240, '2026-09-27T19:58Z'),
    ('vhackett', 'US', 1209, '2026-09-27T19:55Z'),
    ('player', 'DE', 1192, '2026-09-27T20:00Z'),
    ('tankgirl', 'IE', 1228, '2026-09-24T19:00Z'),
    ('Saxifrage', 'GB', 1215, '2026-09-24T14:00Z'),
    ('mo.otto', 'DE', 1188, '2026-09-20T18:00Z'),
    ('Quillon', 'CA', 1200, None),
    ('ripcord', 'SE', 1201, '2026-09-26T21:00Z'),
]
# Nine more members for the roster of 17 (team-roster-17), one with the
# proposal's callsign of 30 characters and no space (31 are allowed).
TEAM_ROSTER_MORE = [
    ('randi.borer', 'CA', 1196, '2026-09-27T19:40Z'), ('Zoë_K', 'NL', 1231, '2026-09-26T20:00Z'),
    ('Ştefan.P', 'RO', 1187, '2026-09-25T19:00Z'), ('player2', 'GB', 1203, '2026-09-23T18:00Z'),
    ('Mirabelle', 'FR', 1219, '2026-09-27T17:00Z'), ('nth_degree', 'AU', 1176, '2026-09-22T09:00Z'),
    ('Kreuzfeuer', 'AT', 1244, '2026-09-21T20:00Z'), ('Łukasz.W', 'PL', 1199, '2026-09-27T16:00Z'),
    ('xX_ThunderPyramidTeleporter_Xx', 'US', 1212, '2026-09-27T19:30Z'),
]
# Pending invitations of Treutel-Olson (from the data proposal), newest
# first as the website lists them: (player, invited by, sent, expires).
# Løkke is on Leffler-Stark: anyone may be invited (the user, 2026-10-31).
# Not Mirabelle, whom team-roster-17 lists on Treutel-Olson.
TEAM_INVITATIONS = [('blinkfast', 'candido.herzog', '2026-09-25T21:10Z', '2026-10-09T21:10Z'),
                    ('Løkke', 'candido.herzog', '2026-09-24T17:00Z', '2026-10-08T17:00Z')]
# The invitations a player received, newest first (TeamInvitationRepository::
# findPendingInvitationsForUser): (team, invited by, sent, expires). blinkfast
# has none, player is a member, candido.herzog the captain of Treutel-Olson,
# quokka the only member of Quokka Squad,
# vhackett a member of Treutel-Olson without an invitation.
RECEIVED_INVITATIONS = {
    'blinkfast': [('Leffler-Stark', 'Løkke', '2026-09-27T19:40Z', '2026-10-11T19:40Z'),
                  ('Treutel-Olson', 'candido.herzog', '2026-09-25T21:10Z', '2026-10-09T21:10Z')],
    'player': [('Leffler-Stark', 'Løkke', '2026-09-26T18:00Z', '2026-10-10T18:00Z'),
               ('Corwin Ltd', 'Ştefan.P', '2026-09-24T12:00Z', '2026-10-08T12:00Z')],
    'candido.herzog': [('Leffler-Stark', 'Løkke', '2026-09-26T18:30Z', '2026-10-10T18:30Z')],
    'quokka': [('Halvorson-Gulgowski', 'randi.borer', '2026-09-27T09:15Z', '2026-10-11T09:15Z')],
    'vhackett': [],
}
# A team of one: its captain founded it two days ago, nobody joined, no match yet.
SOLO_TEAM = {'team': 'Quokka Squad', 'captain': 'quokka', 'has_matches': False}
# An invitation expires after this many days (TeamInvitationEntity).
INVITATION_DAYS = 14
PLAYER_PICTURES = {'candido.herzog': 'candido-herzog.png', 'ripcord': 'ripcord.png', 'player': 'player.png',
                   'Løkke': 'lokke.png', 'Zoë_K': 'zoe-k.png', 'Mirabelle': 'mirabelle.png'}

# The page of "player", from the data proposal: the website's facts, plus
# the local time and the last login (the user, 2026-10-25). Three matches in
# the last 45 days, of 20, 30 and 30 minutes: activity 80 / 15.
PLAYER_PAGE = {
    'name': 'player', 'country': 'DE', 'timezone': 'Europe/Berlin',
    'activity': 5.33, 'matches': 3,
    # Two official matches (won 1, lost 1); the third had 3 teams and does not count.
    'won': 1, 'drawn': 0, 'lost': 1, 'not_counted': '27 Sep, 3 teams',
    # The matches with player in the line-up (Treutel-Olson's #7, #20, #21) and
    # their own rating change: from 1200 to 1180 and on to 1192.
    'team': 'Treutel-Olson', 'changes': {7: -20, 20: 12, 21: None},
    # Admins only (UserEntity::adminComments), from the data proposal.
    'admin_comments': 'Played as “pl4yer” until 12 Sep 2026; renamed on request. Same forum account.',
    'description': ('New to league play, on public servers since 2019. Usually around in the '
                    'evening, UTC+2. Happy to fill in for practice matches.'),
}

# A player with 14 matches (player-many-matches): candido.herzog in all of
# Treutel-Olson's matches but #6, so the list needs a second page. Their own
# rating goes from 1200 to 1240, the roster's, through +9 on the match page.
PLAYER_MANY_MATCHES = {
    'name': 'candido.herzog', 'country': 'DE', 'timezone': 'Europe/Berlin',
    'activity': 6.00, 'matches': 14,
    'won': 8, 'drawn': 2, 'lost': 3, 'not_counted': '27 Sep, 3 teams',
    'team': 'Treutel-Olson',
    'changes': {1: -12, 2: -12, 3: -2, 4: 12, 5: 13, 7: -11, 8: 9, 9: 8, 10: -1, 11: 7, 12: 6, 15: 14, 20: 9, 21: None},
    'admin_comments': '', 'description': '',
}

# A player with nothing filled in yet (the data proposal's blinkfast): no
# team, description, time zone, or match.
PLAYER_NEW = {
    'name': 'blinkfast', 'country': 'SE', 'timezone': None, 'activity': 0.00, 'matches': 0,
    'won': 0, 'drawn': 0, 'lost': 0, 'not_counted': '', 'team': None, 'changes': {},
    'admin_comments': '', 'description': '',
}

# Treutel-Olson's matches in played order, own team first; change and after
# are None for a match that is not rated. They fit "Your team" (9 won,
# 2 drawn, 3 lost; the rating line) and the match list (#15, #20, #21).
# Numbers follow the entry order: #6 was played on 9 Aug and entered
# 12 days later, so it sits above matches played after it. 30 minutes each.
# A deactivated team, from the data proposal: it has matches, so it was
# deactivated, not deleted; deactivating removed its 5 members, the captain
# too. Entered as the proposal enters them: 12 to 52 minutes after the end.
# A new team, founded three days before the mockup's date, before its first
# match (the data proposal's Owlbears). Its members carry their own ratings.
NEW_TEAM = {
    'team': 'Owlbears', 'founded': '24 Sep 2026', 'captain': 'Grimbold',
    'joining': 'Invite only: players join when the captain invites them', 'start': 1200,
}
NEW_TEAM_ROSTER = [
    ('Grimbold', 'DE', 1200, '2026-09-27T19:40Z'),
    ('owlet', 'SE', 1200, '2026-09-26T21:05Z'),
    ('Pía.M', 'FR', 1188, '2026-09-25T18:30Z'),
]

NIGHT_SHIFT = {
    'team': 'Night Shift', 'founded': '2 Apr 2024',
    'deactivated': ('3 Aug', '2026-08-03T20:12Z'), 'by': 'Łukasz.W', 'members_before': 5,
    'start': 1200,
}
NIGHT_SHIFT_HISTORY = [
    {'id': 385, 'played': '2026-04-05T19:00Z', 'entered': '2026-04-05T20:12Z', 'by': 'kbatz',
     'sides': [('Night Shift', 3), ('Koelpin-Batz', 1)], 'change': 14, 'after': 1214},
    {'id': 389, 'played': '2026-04-19T19:00Z', 'entered': '2026-04-19T19:59Z', 'by': 'jhand',
     'sides': [('Night Shift', 1), ('Johnston-Hand', 4)], 'change': -13, 'after': 1201},
    {'id': 392, 'played': '2026-05-03T19:00Z', 'entered': '2026-05-03T20:20Z', 'by': 'Łukasz.W',
     'sides': [('Night Shift', 2), ('Runte-Fadel', 2)], 'change': -1, 'after': 1200},
    {'id': 395, 'played': '2026-05-24T19:00Z', 'entered': '2026-05-24T20:00Z', 'by': 'randi.borer',
     'sides': [('Night Shift', 0), ('Halvorson-Gulgowski', 3)], 'change': -15, 'after': 1185},
    {'id': 399, 'played': '2026-06-14T19:00Z', 'entered': '2026-06-14T19:47Z', 'by': 'referee',
     'sides': [('Night Shift', 4), ('Win Team B', 2)], 'change': 12, 'after': 1197},
    {'id': 404, 'played': '2026-07-12T19:00Z', 'entered': '2026-07-12T20:22Z', 'by': 'Łukasz.W',
     'sides': [('Night Shift', 1), ('Kub-Rempel', 2)], 'change': -10, 'after': 1187},
]

# Teams without a match in the last 45 days, from the data proposal: the
# Inactive tab, most recent match first, never played last. They keep their
# last rating but are not ranked. (team, last rating, last match, founded,
# members, deactivated)
INACTIVE_TEAMS = [
    ('Night Shift', 1187, '2026-07-12T19:00Z', None, 0, '2026-08-03T20:12Z'),
    ('Haag and Sons', 1242, '2025-06-21T19:00Z', None, 6, None),
    ('Bogan Group', 1188, '2024-11-03T19:00Z', None, 2, None),
    ('Mraz-Kuhic', 1311, '2023-02-14T20:00Z', None, 4, None),
    ('Nikolaus-Wehner', 1096, '2021-03-09T19:00Z', None, 1, None),
    ('Test User Team', 1200, None, '16 Oct 2024', 6, None),
    ('TS User Team', 1200, None, '23 Mar 2023', 12, None),
]
INACTIVE_NAMES = {row[0] for row in INACTIVE_TEAMS}

TEAM_HISTORY = [
    {'id': 1, 'played': '2026-08-02T19:00Z', 'entered': '2026-08-02T19:41Z', 'by': 'referee',
     'sides': [('Treutel-Olson', 2), ('Halvorson-Gulgowski', 4)], 'change': -12, 'after': 1188},
    {'id': 2, 'played': '2026-08-05T20:00Z', 'entered': '2026-08-05T20:44Z', 'by': 'referee',
     'sides': [('Treutel-Olson', 1), ('Johnston-Hand', 3)], 'change': -12, 'after': 1176},
    {'id': 6, 'played': '2026-08-09T19:00Z', 'entered': '2026-08-21T20:10Z', 'by': 'nth_degree',
     'sides': [('Treutel-Olson', 5), ('Kub-Rempel', 2)], 'change': 14, 'after': 1190},
    {'id': 3, 'played': '2026-08-12T19:30Z', 'entered': '2026-08-12T20:15Z', 'by': 'referee',
     'sides': [('Treutel-Olson', 3), ('Koelpin-Batz', 3)], 'change': -1, 'after': 1189},
    {'id': 4, 'played': '2026-08-16T18:00Z', 'entered': '2026-08-16T18:47Z', 'by': 'candido.herzog',
     'sides': [('Treutel-Olson', 4), ('Abbott, Dach and Marquardt', 1)], 'change': 12, 'after': 1201},
    {'id': 5, 'played': '2026-08-19T20:00Z', 'entered': '2026-08-19T20:39Z', 'by': 'candido.herzog',
     'sides': [('Treutel-Olson', 3), ('Leffler-Stark', 2)], 'change': 13, 'after': 1214},
    {'id': 7, 'played': '2026-08-23T19:00Z', 'entered': '2026-08-23T19:52Z', 'by': 'Ştefan.P',
     'sides': [('Treutel-Olson', 2), ('Corwin Ltd', 3)], 'change': -11, 'after': 1203},
    {'id': 8, 'played': '2026-08-29T18:30Z', 'entered': '2026-08-29T19:14Z', 'by': 'candido.herzog',
     'sides': [('Treutel-Olson', 6), ('Johnston-Hand', 2)], 'change': 9, 'after': 1212},
    {'id': 9, 'played': '2026-09-02T20:00Z', 'entered': '2026-09-02T20:41Z', 'by': 'referee',
     'sides': [('Treutel-Olson', 4), ('Runte-Fadel', 0)], 'change': 8, 'after': 1220},
    {'id': 10, 'played': '2026-09-06T19:00Z', 'entered': '2026-09-06T19:45Z', 'by': 'referee',
     'sides': [('Treutel-Olson', 2), ('Runte-Fadel', 2)], 'change': -1, 'after': 1219},
    {'id': 11, 'played': '2026-09-09T20:30Z', 'entered': '2026-09-09T21:12Z', 'by': 'candido.herzog',
     'sides': [('Treutel-Olson', 5), ('Koelpin-Batz', 1)], 'change': 7, 'after': 1226},
    {'id': 12, 'played': '2026-09-13T19:00Z', 'entered': '2026-09-13T19:38Z', 'by': 'referee',
     'sides': [('Treutel-Olson', 3), ('Abbott, Dach and Marquardt', 1)], 'change': 6, 'after': 1232},
    {'id': 15, 'played': '2026-09-19T19:00Z', 'entered': '2026-09-19T19:46Z', 'by': 'candido.herzog',
     'sides': [('Treutel-Olson', 4), ('Kub-Rempel', 2)], 'change': 14, 'after': 1246},
    {'id': 20, 'played': '2026-09-26T19:30Z', 'entered': '2026-09-26T20:12Z', 'by': 'referee',
     'sides': [('Treutel-Olson', 5), ('Leffler-Stark', 3)], 'change': 14, 'after': 1260},
    {'id': 21, 'played': '2026-09-27T18:00Z', 'entered': '2026-09-27T18:52Z', 'by': 'referee',
     'sides': [('Treutel-Olson', 6), ('Corwin Ltd', 4), ('Leffler-Stark', 1)], 'change': None, 'after': None},
]


def _many_rated(count: int) -> list[dict]:
    """Treutel-Olson's matches as a long-running team: one every ten days
    from 5 Jan 2025 to 27 Sep 2026 at 18:00 UTC, against the five teams in
    turn, with the changes of the data proposal's overflow state."""
    steps = [14, -9, 11, 16, -12, 8, 13, -15, 9, 12, -7, 15, 10, -11, 17, 6]
    others = ['Leffler-Stark', 'Kub-Rempel', 'Halvorson-Gulgowski', 'Johnston-Hand', 'Corwin Ltd']
    rating, first, matches = DEFAULT_RATING, datetime(2025, 1, 5, 18), []
    for i in range(count):
        change = steps[i % len(steps)] + i % 5 - 2
        rating += change
        played = first + timedelta(days=10 * i)
        matches.append({'id': i + 1, 'played': f'{played:%Y-%m-%dT%H:%M}Z',
                        'entered': f'{played + timedelta(minutes=40):%Y-%m-%dT%H:%M}Z', 'by': 'referee',
                        'sides': [('Treutel-Olson', 5 if change > 0 else 2), (others[i % len(others)], 3 if change > 0 else 4)],
                        'change': change, 'after': rating})
    return matches


def _day(iso: str) -> str:
    """A UTC time as the rating line's steps name the day: "5 Jan 2025"."""
    played = datetime.fromisoformat(iso.removesuffix('Z'))
    return f'{played.day} {played:%b %Y}'


# A long-running team (team-many-rated): 64 rated matches, from 1200 to 1506,
# so the line has no dots and the ledger needs a choice of rows per page.
TEAM_MANY_RATED_HISTORY = _many_rated(64)
TEAM_MANY_RATED = {
    **YOUR_TEAM, 'rating': TEAM_MANY_RATED_HISTORY[-1]['after'],
    'won': sum(1 for m in TEAM_MANY_RATED_HISTORY if m['change'] > 0), 'drawn': 0,
    'lost': sum(1 for m in TEAM_MANY_RATED_HISTORY if m['change'] < 0), 'not_counted': '',
    'history': [(_day(m['played']), m['after']) for m in TEAM_MANY_RATED_HISTORY],
    'matches': TEAM_MANY_RATED_HISTORY,
}

# Record pie samples for the specimen: (won, drawn, lost, label)
RECORD_SAMPLES = [
    (55, 8, 38, 'A long history'),
    (3, 0, 1, 'No draw: the swatch stays, 0%'),
    (1, 0, 0, 'One outcome: a whole circle, no separators'),
    (0, 0, 0, 'Nothing counted: no pie'),
]

# Inbox for persona "player": (from, subject, snippet, when, unread, to_team)
INBOX = [
    ('Løkke', 'Re: Rematch', 'Good game on Saturday! Same map next week, 30 minutes, and we bring…', '2 h ago', True, None),
    ('candido.herzog', 'Roster for season 12', 'I added you to the list. Please check your timezone in…', 'yesterday', True, 'Treutel-Olson'),
    ('referee', 'Match on Saturday?', 'Can both captains confirm 19:30 UTC on Owl CTF? I will…', '25 Sep', False, 'Treutel-Olson'),
    ('admin', 'Welcome to Owl League', 'Nice to have you! Here are a few things to get started…', '20 Sep', False, None),
]

MESSAGE = {
    'subject': 'Match on Saturday?',
    'from': 'referee',
    'to_users': ['Løkke'],
    'to_teams': ['Treutel-Olson'],
    'sent': 'Fri, 25 Sep 2026, 17:48 UTC',
    'body': [
        'Hi both,',
        'can both captains confirm Saturday, 19:30 UTC on Owl CTF? Standard rules, 30 minutes, official match.',
        'If one of you needs a later slot, reply here — I can move it to 20:30 UTC.',
        'The map is in the forum: https://forums.bzflag.org/viewtopic.php?t=4521.',
        'Cheers, referee',
    ],
    'thread': [
        ('Løkke', 'Rematch?', '24 Sep', 'Hey, fancy a rematch this weekend? We are free on Saturday evening.'),
    ],
}

TEAM_MEMBERS = {
    'Treutel-Olson': ['candido.herzog', 'vhackett', 'player', 'tankgirl'],
    'Leffler-Stark': ['Løkke', 'Mirabelle', 'blinkfast'],
}


# ---- Daylight variants ---------------------------------------------------

COUNTRIES = {
    'DE': 'Germany', 'US': 'United States', 'DK': 'Denmark',
    'CA': 'Canada', 'NL': 'Netherlands', 'RO': 'Romania',
    'GB': 'United Kingdom', 'FR': 'France', 'AU': 'Australia',
    'SE': 'Sweden', 'AT': 'Austria', 'IE': 'Ireland', 'PL': 'Poland',
}


# The rank images (assets/images/ranks) are absolute 100-point steps from
# 700 to 1900. The fixtures only span 1139–1260, which would show two icons;
# this spread mirrors an archived league table (1735 … 1060), so the table
# shows ratings far from the start (teams-big-numbers). Same team names.
TEAMS_WIDE = [
    (name, rating, act, members, rated)
    for (name, _, act, members, rated), rating in zip(TEAMS, [
        1735, 1571, 1426, 1413, 1354, 1336, 1322, 1269, 1251, 1200, 1200, 1216, 1164, 1163, 1132, 1109, 1089, 1060,
    ])
]
TEAMS_WIDE.sort(key=lambda t: (-t[1], t[0]))

# A three-team match (the league considers it for the future). Rated
# matches are two-team only today, so it is shown as "not rated". Entered
# once and never edited, so its entry line has no "last edited".
MATCH3 = {
    'id': 21,
    'type': 'official',
    'when': 'Sun, 27 Sep 2026',
    'time': '18:00 UTC',
    'datetime': '2026-09-27T18:00Z',
    'duration': 30,
    'server': 'Owl CTF',
    'map': 'hix',
    'recording': '20260927-1800-official-Treutel-Olson-vs-Corwin-Ltd-vs-Leffler-Stark.rec',
    'entered_by': 'referee',
    'entered_at': 'Sun, 27 Sep 2026, 18:52 UTC',
    'sides': [
        {'team': 'Treutel-Olson', 'score': 6, 'color': 'red', 'color_label': 'Red',
         'players': ['candido.herzog', 'vhackett', 'player']},
        {'team': 'Corwin Ltd', 'score': 4, 'color': 'blue', 'color_label': 'Blue',
         'players': ['Ştefan.P', 'Zoë_K']},
        {'team': 'Leffler-Stark', 'score': 1, 'color': 'green', 'color_label': 'Green',
         'players': ['Løkke', 'Mirabelle']},
    ],
}


# A six-team match, from the data proposal's match-6: two teams share 4th,
# Kub-Rempel has no recorded colour, and no players were recorded. Not rated,
# as matches of more than two teams are not.
MATCH6 = {
    'id': 8,
    'type': 'official',
    'when': 'Sun, 30 Aug 2026',
    'time': '19:00 UTC',
    'datetime': '2026-08-30T19:00Z',
    'duration': 30,
    'entered_by': 'referee',
    'entered_at': 'Sun, 30 Aug 2026, 20:15 UTC',
    'edited_by': 'referee',
    'edited_at': 'Sun, 30 Aug 2026, 20:41 UTC',
    'sides': [
        {'team': 'Treutel-Olson', 'score': 9, 'color': 'red', 'color_label': 'Red', 'players': []},
        {'team': 'Leffler-Stark', 'score': 7, 'color': 'green', 'color_label': 'Green', 'players': []},
        {'team': 'Wilkinson, Swift and Fadel', 'score': 5, 'color': 'blue', 'color_label': 'Blue', 'players': []},
        {'team': 'Corwin Ltd', 'score': 3, 'color': 'purple', 'color_label': 'Purple', 'players': []},
        {'team': 'Abbott, Dach and Marquardt', 'score': 3, 'color': 'rogue', 'color_label': 'Rogue', 'players': []},
        {'team': 'Kub-Rempel', 'score': 0, 'color': '', 'color_label': '', 'players': []},
    ],
}

# The six-team match with long names (match-6-long): the proposal's team name
# of 46 characters, and the league's Halvorson-Gulgowski as the winner.
LONG_TEAM = 'Schmidt-Oberhausen Flag Runners and Associates'
MATCH6_LONG = {**MATCH6, 'sides': [{**MATCH6['sides'][0], 'team': 'Halvorson-Gulgowski'}, MATCH6['sides'][1],
                                   {**MATCH6['sides'][2], 'team': LONG_TEAM, 'score': 7}, *MATCH6['sides'][3:]]}

# An old match without any result (match-delete-no-results): on no list, only
# its own pages show it.
MATCH_NO_RESULTS = {
    'id': 390, 'type': 'official', 'datetime': '2026-04-26T19:00Z', 'sides': [],
    'entered_by': 'referee', 'entered_at': 'Sun, 26 Apr 2026, 20:10 UTC',
}

# The other matches between any two of MATCH6's teams, by date played.
MATCH6_BETWEEN = [
    (20, 'Sat 26 Sep, 19:30 UTC', 'official', [('Treutel-Olson', 5, 1246, 1260), ('Leffler-Stark', 3, 1258, 1244)]),
    (19, 'Thu 24 Sep, 20:00 UTC', 'official', [('Wilkinson, Swift and Fadel', 4, 1262, 1259), ('Corwin Ltd', 4, 1234, 1237)]),
    (15, 'Sat 19 Sep, 19:00 UTC', 'official', [('Kub-Rempel', 2, 1195, 1181), ('Treutel-Olson', 4, 1232, 1246)]),
    (11, 'Sat 12 Sep, 19:30 UTC', 'official', [('Leffler-Stark', 4, 1250, 1262), ('Treutel-Olson', 2, 1244, 1232)]),
]

# The team history's late match (#6): played 9 Aug, entered 12 days later by
# nth_degree, so it changed both teams' ratings in every match since.
MATCH_LATE = {
    'id': 6,
    'type': 'official',
    'when': 'Sun, 9 Aug 2026',
    'time': '19:00 UTC',
    'datetime': '2026-08-09T19:00Z',
    'duration': 30,
    'entered_by': 'nth_degree',
    'entered_at': 'Fri, 21 Aug 2026, 20:10 UTC',
    'entered_datetime': '2026-08-21T20:10Z',
    'sides': [
        {'team': 'Treutel-Olson', 'score': 5, 'color': 'red', 'color_label': 'Red', 'old': 1176, 'new': 1190, 'players': []},
        {'team': 'Kub-Rempel', 'score': 2, 'color': 'green', 'color_label': 'Green', 'old': 1209, 'new': 1195, 'players': []},
    ],
}

# The other matches between MATCH_LATE's teams, by date played.
MATCH_LATE_BETWEEN = [
    (15, 'Sat 19 Sep, 19:00 UTC', 'official', [('Kub-Rempel', 2, 1195, 1181), ('Treutel-Olson', 4, 1232, 1246)]),
]

# A mixed side against a league team (match-colour): only the players are rated.
MATCH_COLOUR = {
    'id': 22,
    'type': 'official',
    'when': 'Sat, 26 Sep 2026',
    'time': '21:00 UTC',
    'datetime': '2026-09-26T21:00Z',
    'duration': 30,
    'server': 'Owl CTF',
    'entered_by': 'referee',
    'entered_at': 'Sun, 27 Sep 2026, 19:10 UTC',
    'sides': [
        {'team': Colour('Red'), 'score': 8, 'color': 'red', 'color_label': 'Red',
         'players': [('Kreuzfeuer', 1150, 1183), ('Łukasz.W', 1132, 1166)]},
        {'team': 'Corwin Ltd', 'score': 4, 'color': 'green', 'color_label': 'Green',
         'players': [('Ştefan.P', 1252, 1219), ('Zoë_K', 1270, 1236)]},
    ],
}

# Colour against colour, as most fun matches are played (match-colour-fun).
MATCH_COLOUR_FUN = {**MATCH_COLOUR, 'id': 23, 'type': 'fun', 'time': '21:40 UTC', 'datetime': '2026-09-26T21:40Z', 'sides': [
    {**MATCH_COLOUR['sides'][0], 'players': ['Kreuzfeuer', 'Łukasz.W']},
    {**MATCH_COLOUR['sides'][1], 'team': Colour('Green'), 'players': ['Ştefan.P', 'Zoë_K']},
]}

# Matches with such sides in the match list (matches-colours).
MATCH_LIST_COLOURS = [
    (23, 'Sat 26 Sep, 21:40 UTC', 'fun', [(Colour('Red'), 8), (Colour('Green'), 4)]),
    (22, 'Sat 26 Sep, 21:00 UTC', 'official', [(Colour('Red'), 8), ('Corwin Ltd', 4)]),
    (12, 'Wed 16 Sep, 19:00 UTC', 'official', [('Treutel-Olson', 6), ('Leffler-Stark', 4), (Colour('Blue'), 1)]),
]

# The match list, newest first: (id, played, type, [(team, score[, old, new]), ...])
# with the teams in the order they were entered. Rated two-team matches carry
# each team's rating before and after (the same numbers as MATCH for #20); the
# others have none. Any number of teams: #21 is MATCH3, #16 an invented
# four-team match (the form allows two teams today). #15 has its winner
# entered second, so the list's rank order shows. #13 is an old match with a
# single recorded result.
# The years the match list's search offers: every year with a match, newest first.
MATCH_YEARS = (2026, 2025, 2024)

MATCH_LIST = [
    (21, 'Sun 27 Sep, 18:00 UTC', 'official', [('Treutel-Olson', 6), ('Corwin Ltd', 4), ('Leffler-Stark', 1)]),
    (20, 'Sat 26 Sep, 19:30 UTC', 'official', [('Treutel-Olson', 5, 1246, 1260), ('Leffler-Stark', 3, 1258, 1244)]),
    (19, 'Thu 24 Sep, 20:00 UTC', 'official', [('Wilkinson, Swift and Fadel', 4, 1262, 1259), ('Corwin Ltd', 4, 1234, 1237)]),
    (18, 'Wed 23 Sep, 19:00 UTC', 'official', [('Abbott, Dach and Marquardt', 3, 1176, 1186), ('Halvorson-Gulgowski', 0, 1168, 1158)]),
    (17, 'Mon 21 Sep, 18:30 UTC', 'fun', [('Fun Team A', 6), ('Fun Team B', 2)]),
    (16, 'Sun 20 Sep, 17:00 UTC', 'official', [('Kub-Rempel', 3), ('Johnston-Hand', 5), ('Runte-Fadel', 5), ('Koelpin-Batz', 1)]),
    (15, 'Sat 19 Sep, 19:00 UTC', 'official', [('Kub-Rempel', 2, 1195, 1181), ('Treutel-Olson', 4, 1232, 1246)]),
    (14, 'Fri 18 Sep, 20:30 UTC', 'official', [('Draw Team A', 5, 1200, 1200), ('Draw Team B', 5, 1200, 1200)]),
    (13, 'Thu 17 Sep, 20:00 UTC', 'official', [('Leffler-Stark', 4)]),
]

# The maps of these matches, by number; the others are not known.
MATCH_LIST_MAPS = {21: 'hix', 20: 'hix', 18: 'Two Castles', 17: 'hix', 15: 'Pillbox', 14: 'hix'}


# ---- Pickers (message compose, match form) ---------------------------------

# Member counts shown as meta line in the team picker.
TEAM_SIZES = {t[0]: t[3] for t in TEAMS}

# Bans from league matches, newest first (player-ban*, player-banned*, bans).
# The first is the one those pages place, show and lift.
BANS = [
    {'player': 'player', 'by': 'admin', 'from': NOW_ISO, 'ends': '2026-10-11T20:00:00Z', 'lifted': None,
     'reason': 'Insulted players of the other team during and after a match.'},
    {'player': 'xX_NightmarePaintballTank_Xx', 'by': 'admin', 'from': '2026-08-12T18:30:00Z', 'ends': None, 'lifted': None,
     'reason': 'Second account to get around an earlier ban.'},
    {'player': 'grimjaw', 'by': 'admin', 'from': '2026-06-03T21:00:00Z', 'ends': '2026-07-03T21:00:00Z',
     'lifted': '2026-06-12T19:00:00Z', 'reason': 'Left two official matches before the end.'},
    {'player': 'dustdevil', 'by': 'admin', 'from': '2026-03-02T20:00:00Z', 'ends': '2026-03-09T20:00:00Z', 'lifted': None,
     'reason': 'Shared the league password in public chat.'},
]
# Taken over from the old website: read-only, title and text as they were.
BAN_ANNOUNCEMENTS = [
    ('Ban: n00bslayer', '2019-06-14T20:00:00Z', '<p>n00bslayer is banned from all league matches until 14 July 2019.</p>'),
]
