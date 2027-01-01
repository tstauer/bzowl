#!/usr/bin/env python3
"""Generates the mockup pages for every design system.

One shared, semantic markup (the proposed Twig structure) is rendered once per
design system; each system only contributes its own `system.json`, stylesheet
and fonts. That mirrors how BZOWL themes work: one markup, `data-theme` decides
the look.

Usage:  python3 design/_tools/build.py [system-id ...]
"""

from __future__ import annotations

import html
import json
import re
from urllib.parse import urlsplit
import shutil
import sys
import unicodedata
from datetime import datetime, timedelta
from zoneinfo import ZoneInfo, available_timezones
from decimal import ROUND_HALF_UP, Decimal
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))

import data as d  # noqa: E402
from contrast import grade, ratio  # noqa: E402

ROOT = Path(__file__).resolve().parent.parent
TOOLS = ROOT / '_tools'
# Only Daylight was adopted; the feature switches below stay so that other
# systems can be rebuilt next to it.
SYSTEMS = ['daylight']

# Feature switches of the system being built (system.json "features"); the
# four original systems have none, so their markup stays unchanged.
FEAT: set[str] = set()


def teams():
    return d.TEAMS_WIDE if 'wide_ratings' in FEAT else d.TEAMS

e = html.escape


# --------------------------------------------------------------------------
# Small helpers
# --------------------------------------------------------------------------

_icon_cache: dict[str, str] = {}


def external_link(href: str, text: str, icon_cls: str = 'link__ext') -> str:
    """A link to another site: the external symbol stuck to its last
    character, "(external, opens in a new tab)" for screen readers, and a new
    tab, in menus as in messages (the user, 2026-11-07)."""
    return (f'<a href="{e(href)}" target="_blank" rel="noopener noreferrer">{e(text[:-1])}'
            f'<span class="nobr">{e(text[-1])}{icon("external-link", icon_cls)}</span>'
            '<span class="visually-hidden"> (external, opens in a new tab)</span></a>')


def icon(name: str, cls: str = 'icon') -> str:
    if name not in _icon_cache:
        raw = (TOOLS / 'icons' / f'{name}.svg').read_text()
        raw = re.sub(r'<!--.*?-->', '', raw, flags=re.S).strip()
        raw = re.sub(r'\s*class="[^"]*"', '', raw)
        raw = re.sub(r'\s*(width|height)="24"', '', raw)
        raw = re.sub(r'\s+', ' ', raw)
        _icon_cache[name] = raw
    return _icon_cache[name].replace('<svg ', f'<svg class="{cls}" aria-hidden="true" focusable="false" ', 1)


# While a form is on its way (the user, 2026-11-14): the button says what is
# happening after half a second, for everyone; a spinner stands before the word
# only when motion is allowed. Both texts share one cell, so the button keeps the
# width of the longer one. The name stays the label; a status line says the word
# once. After eight seconds a quiet line says the website is still being waited
# for; with no answer after thirty, or when the request fails, the button is
# free again and an alert says that no answer came: the page cannot tell no
# connection from a website out of reach (2026-11-27).
SEND_WAITING = 'Still waiting for the website’s answer…'
SEND_NO_ANSWER = 'No answer from the website. It may still have worked, so check before you try again.'
SEND_KEPT = 'Everything you entered is still here.'


def submit_button(label: str, busy: str, variant: str = 'primary', *, cls: str = '', attrs: str = '',
                  state: str | None = None, kind: str = 'submit') -> str:
    """A submit button with its busy word. state 'sending' and 'waiting' draw
    it busy: still focusable (aria-disabled), never disabled. kind 'button' for
    one that sends no form but waits for an answer ("Check again")."""
    extra = f' {cls}' if cls else ''
    busy_attrs = ' data-busy aria-disabled="true"' if state in ('sending', 'waiting') else ''
    return (f'<button class="btn btn--{variant}{extra}" type="{kind}"{attrs}{busy_attrs}><span class="btn__text">'
            f'<span class="btn__label">{label}</span>'
            f'<span class="btn__busy" aria-hidden="true"><span class="spinner"></span>{busy}</span></span></button>')


def send_lines(busy: str, state: str | None = None, *, fields: bool = True) -> str:
    """The two lines under a form's buttons: empty from the start, so screen
    readers hear what is written into them later."""
    status = alert = ''
    if state == 'sending':
        status = f'<span class="visually-hidden">{busy}</span>'
    elif state == 'waiting':
        status = f'<span class="send-line__text">{SEND_WAITING}</span>'
    elif state in ('no-answer', 'offline'):
        text = SEND_NO_ANSWER
        if fields:
            text += f' {SEND_KEPT}'
        alert = f'<span class="send-line__text">{icon("triangle-alert", "send-line__icon")}<span>{text}</span></span>'
    return (f'<div class="send-lines"><p class="send-line" role="status">{status}</p>'
            f'<p class="send-line send-line--failed" role="alert">{alert}</p></div>')


def num(n: int) -> str:
    """Typographic minus for negative numbers."""
    return f'−{abs(n)}' if n < 0 else str(n)


def delta(old: int, new: int) -> str:
    diff = new - old
    if diff > 0:
        return f'<span class="delta delta--up">{icon("arrow-up", "delta__icon")}<span class="visually-hidden">up </span>+{diff}</span>'
    if diff < 0:
        return f'<span class="delta delta--down">{icon("arrow-down", "delta__icon")}<span class="visually-hidden">down </span>−{abs(diff)}</span>'
    return '<span class="delta delta--zero">±0</span>'


def team_initials(name: str) -> str:
    """A team's initials when it has no picture (the user, 2026-11-13):
    letters and digits count, everything else parts the words; the first
    letter of the first two words, or the first two letters of one word."""
    words = re.findall(r'[^\W_]+', name)
    if len(words) >= 2:
        return (words[0][0] + words[1][0]).upper()
    return words[0][:2].upper() if words else ''


def avatar(name: str) -> str:
    initial = name.strip('_.')[0].upper()
    hue = sum(ord(c) for c in name) % 6
    return f'<span class="avatar" data-hue="{hue}" aria-hidden="true">{e(initial)}</span>'


def rank_svg(step: int) -> str:
    """The league's rank image for a step, written into the page: its own file
    (assets/images/ranks) without the title, so no file of its own can fail
    and the theme colours its path (the user, 2026-11-07)."""
    svg = (REPO / 'assets/images/ranks' / f'{step}.svg').read_text().strip()
    return re.sub(r'<title>.*?</title>', '', svg, flags=re.S)


def rank_image(rating: int) -> str:
    """The league's rank image, one step per 100 points. A team without an
    official match has the starting rating and shows its image like any other.
    It only helps scanning; the number beside it carries the value."""
    step = max(700, min(1900, rating // 100 * 100))
    return f'<span class="rank" data-rank="{step}" aria-hidden="true">{rank_svg(step)}</span>'


def large_rating(rating: int) -> str:
    """The rating in a page head, as the data proposal draws it: a 32 px rank
    image and a larger, bold number."""
    step = max(700, min(1900, rating // 100 * 100))
    return (f'<span class="rating rating--large"><span class="rank rank--l" data-rank="{step}" aria-hidden="true">{rank_svg(step)}</span>'
            f'<span class="rating__num num">{rating}</span></span>')


def rating_with_rank(rating: int) -> str:
    """Image and number together, as the app's rating component renders them."""
    return f'<span class="rating">{rank_image(rating)}<span class="rating__num num">{rating}</span></span>'


def tier_badge(rating: int, rated: bool) -> str:
    if 'rank_images' in FEAT:
        return rank_image(rating)
    level, letter, label = d.tier_of(rating, rated)
    pips = ''.join(f'<i class="tier__pip{" is-on" if i < level else ""}"></i>' for i in range(4))
    return (f'<span class="tier" data-tier="{level}" title="{e(label)}">'
            f'<span class="tier__pips" aria-hidden="true">{pips}</span>'
            f'<b class="tier__letter" aria-hidden="true">{letter}</b>'
            f'<span class="visually-hidden">{e(label)}</span></span>')


def swatch(color: str, label: str) -> str:
    return f'<span class="team-color"><i class="swatch" data-color="{color}" aria-hidden="true"></i>{e(label)}</span>'


def side_label(name: str) -> str:
    """A side of a match where its name stands alone: a league team is a link,
    a side without one is its colour with a dot, and leads nowhere (the user,
    2026-12-26). The dot never leaves its word."""
    if isinstance(name, d.Colour):
        return (f'<span class="side-colour"><i class="swatch" data-color="{e(name.lower())}" aria-hidden="true"></i>'
                f'{e(name)}</span>')
    return f'<a href="#team">{team_name(name)}</a>'


def colours_in(sides) -> int:
    """How many sides of a match have no league team."""
    return sum(1 for x in sides if isinstance(x['team'], d.Colour))


def type_tag(kind: str) -> str:
    if kind == 'fun':
        return '<span class="tag tag--fun">Fun match</span>'
    return '<span class="tag tag--official">Official</span>'


# The app's own owl (assets/images/owl-favicon.svg), on a white disc in the band.
BRAND_MARK = '<img class="brand__mark" src="../img/owl-favicon.svg" alt="" width="32" height="32">'


# --------------------------------------------------------------------------
# Layout
# --------------------------------------------------------------------------

NAV = [
    ('news', 'News', 'newspaper', 'news.html', 'latest: 27 Sep'),
    ('teams', 'Teams', 'users', 'teams.html', '18 active'),
    ('matches', 'Matches', 'swords', 'matches.html', 'last: yesterday'),
    ('seasons', 'Seasons', 'calendar', 'seasons.html', None),
    ('players', 'Players', 'user', 'players.html', '8 online'),
    # Signed in only, as in the app (permission to view servers).
    ('servers', 'Server Tracker', 'server', '#server-tracker', None),
]


# The entries the phone tab bar keeps, as the website's menu macro marks them
# primary; the rest open from "Menu".
PRIMARY_NAV = {'news', 'teams', 'matches', 'players'}

# Priority order for the variants: seeing other players and arranging
# matches come first, results second, news last (product brief).
PRIORITY_NAV = ['players', 'matches', 'teams', 'news', 'seasons', 'servers']
LEGACY_ICONS = {'players', 'matches', 'teams', 'news', 'servers', 'more'}


def nav_icon(key: str, lucide: str) -> str:
    if 'legacy_icons' in FEAT and key in LEGACY_ICONS:
        return f'<span class="site-nav__icon legacy-icon legacy-icon--{key}" aria-hidden="true"></span>'
    return icon(lucide, 'site-nav__icon')


def more_panel(persona: str | None) -> str:
    account = (f'<li><a href="#profile">{icon("user", "more-panel__icon")}My profile</a></li>'
               f'<li><a href="#logout">{icon("log-in", "more-panel__icon")}Log out</a></li>') if persona else ''
    return f'''<div class="more-panel" id="more-panel" hidden>
        <div class="more-panel__group more-panel__group--servers"><h2 class="more-panel__title">Play</h2><ul>
          <li><a href="players.html#servers">{icon("server", "more-panel__icon")}Servers <span class="more-panel__meta">4 playing</span></a></li></ul></div>
        <div class="more-panel__group"><h2 class="more-panel__title">League</h2><ul>
          <li><a href="#rules">Rules</a></li><li><a href="#faq">FAQ</a></li><li><a href="bans.html">Bans</a></li></ul></div>
        <div class="more-panel__group"><h2 class="more-panel__title">Community</h2><ul>
          <li><a href="#links">Links</a></li><li><a href="#contact">Contact</a></li>
          <li>{external_link('https://forums.bzflag.org/', 'BZFlag forum', 'more-panel__ext')}</li></ul></div>
        {f'<div class="more-panel__group"><h2 class="more-panel__title">Account</h2><ul>{account}</ul></div>' if account else ''}
      </div>'''


def unread_count(inbox: list | None = None) -> int:
    return sum(1 for m in (d.INBOX if inbox is None else inbox) if m[4])


def account_menu(persona: str, is_open: bool = False) -> str:
    """The avatar opens who is signed in, the own profile, the own team, the
    team invitations, e-mail notifications, for those who correct matches the
    maps, for admins the league's pages, and Log out, on every width (the user, 2026-11-06). A disclosure with a list of
    links, not role="menu": nothing here needs arrow keys."""
    team = next((t for n, t, *_ in d.PLAYERS if n == persona), None)
    profile = 'player-self.html' if persona == d.PLAYER_PAGE['name'] else '#profile'
    # The hidden comma keeps "My team" and the team's name apart when read aloud.
    team_row = (f'<li><a href="{"team.html" if team == d.YOUR_TEAM["team"] else "#team"}">My team'
                f'<span class="visually-hidden">, </span><span class="account-menu__team">{e(team)}</span></a></li>'
                if team else '')
    # Only admins write the league's pages (the user, 2026-12-25).
    maps_row = '<li><a href="maps.html">Maps</a></li>' if persona in ('admin', 'referee') else ''
    pages_row = '<li><a href="pages.html">Pages</a></li>' if persona == 'admin' else ''
    return (
        # A label, not hidden text: the button's flex items would read "player , your account".
        f'<button class="account__user" type="button" aria-expanded="{str(is_open).lower()}" aria-controls="account-menu" '
        f'aria-label="{e(persona)}, your account">'
        f'{avatar(persona)}<span class="account__name">{e(persona)}</span>{icon("chevron-down", "account__chevron")}</button>'
        f'<div class="account-menu" id="account-menu"{"" if is_open else " hidden"}>'
        f'<p class="account-menu__signed">Signed in as {e(persona)}</p>'
        # Team invitations: a fixed entry, also with none open (the user, 2026-11-06).
        f'<ul><li><a href="{profile}">My profile</a></li>{team_row}'
        f'<li><a href="invitations.html">Team invitations</a></li>'
        # Only where the website can send e-mail (the user, 2026-12-13).
        f'<li><a href="email-notifications.html">E-mail notifications</a></li>'
        f'{maps_row}{pages_row}'
        f'<li><a href="#logout">Log out</a></li></ul></div>'
    )


def header(active: str | None, persona: str | None, unread: int | str | None = None,
           account_open: bool = False) -> str:
    """unread: the count, or 'unknown' when the check could not load."""
    unread = unread_count() if unread is None else unread
    items = []
    nav = NAV
    if 'priority_nav' in FEAT:
        nav = sorted(NAV, key=lambda n: PRIORITY_NAV.index(n[0]))
    for key, label, ico, href, meta in nav:
        if key == 'servers' and not persona:
            continue
        current = ' aria-current="page"' if key == active else ''
        primary = ' site-nav__item--primary' if key in PRIMARY_NAV else ''
        items.append(
            f'<li class="site-nav__item{primary}"><a class="site-nav__link" href="{href}"{current}>'
            f'{nav_icon(key, ico)}<span class="site-nav__label">{label}</span></a></li>'
        )
    panel = ''
    if 'priority_nav' in FEAT:
        items.append(
            '<li class="site-nav__item site-nav__item--more"><button class="site-nav__link site-nav__more" type="button" '
            'aria-expanded="false" aria-controls="more-panel">'
            f'{nav_icon("more", "ellipsis")}<span class="site-nav__label">More</span></button></li>')
        panel = more_panel(persona)
    if persona:
        # No number while nothing is unread, as mail apps do (all nine chose so, 2026-10-29).
        # From 100 on the badge says "99+", so it never grows past three
        # characters; the link's name keeps the count (2026-11-05).
        shown = '99+' if isinstance(unread, int) and unread > 99 else unread
        count = (f'<span class="account__count" aria-hidden="true">{shown}</span>') if unread else ''
        label = f'Messages, {unread} unread' if unread else 'Messages'
        if unread == 'unknown':
            # The check failed: a grey "?", so it never reads as nothing new
            # (six of nine chose it, the user, 2026-10-29).
            count = '<span class="account__count account__count--unknown" aria-hidden="true">?</span>'
            label = 'Messages, could not check for new ones'
        account = (
            f'<a class="account__inbox" href="messages.html" aria-label="{label}">'
            f'{icon("mail", "account__icon")}{count}</a>'
            f'{account_menu(persona, account_open)}'
        )
    else:
        # Navigates to the BZBB login (GET), so semantically a link — styled
        # and treated as the page's call to action.
        account = f'<a class="btn btn--cta account__login" href="#login">{icon("log-in", "btn__icon")}<span>Login</span></a>'

    return f'''<a class="skip-link btn btn--primary" href="#main">Skip to content</a>
<header class="site-header">
  <div class="site-header__inner">
    <a class="brand" href="home.html">{BRAND_MARK}<span class="brand__name">BZOWL</span></a>
    <nav class="site-nav" aria-label="Main">
      <button class="site-nav__toggle" type="button" aria-expanded="false" aria-controls="site-nav-list">{icon("menu", "site-nav__toggle-icon")}<span class="site-nav__toggle-label">Menu</span></button>
      <ul class="site-nav__list" id="site-nav-list">
        {"".join(items)}
      </ul>
      {panel}
    </nav>
    <div class="account">{account}</div>
  </div>
  <div class="status-strip">
    <p class="status-strip__inner"><span class="status-strip__item"><span class="live-dot" aria-hidden="true"></span><strong>8</strong> online</span><span class="status-strip__item"><strong>4</strong> playing on 2 servers</span><span class="status-strip__item status-strip__last">Last result: <a href="match.html">Treutel-Olson 5:3 Leffler-Stark</a></span></p>
  </div>
</header>'''


def zone_name(zone: str) -> str:
    """A zone as the time zone field lists it (Symfony's TimezoneType; the user,
    2026-12-16): "America/New_York" is "America / New York"."""
    return zone.replace('/', ' / ').replace('_', ' ')


# The league's own pages (docs/domain/static-pages.md): title, link, has a text.
LEAGUE_PAGES = [('Rules', 'rules.html', True), ('FAQ', '#faq', False), ('Contact', '#contact', True), ('Links', '#links', True)]


READER_ZONE = 'Europe/Berlin'
CLOCK = re.compile(r'(<time[^>]*>)([^<]*?)(\d{1,2} [A-Z][a-z]{2})( \d{4})?, (\d\d:\d\d) UTC(?=</time>)')
DATE_AND_MARK = re.compile(r'(<time[^>]*>(?:[^<]|</?span[^>]*>)*</time>[,.;:!?)]+)')


def reader_times(html: str) -> str:
    """The website's times in the reader's zone, as the app's browser writes
    them (the user, 2026-12-26); the data stay in UTC. What people write is no
    <time> and keeps its zone. A date with a clock is two parts, the date and
    the clock with its zone, with one space between: neither breaks inside
    (.when__part), and a line breaks only between them (the user, 2026-12-28).
    Nor does a line part a date and the comma after it."""
    def local(m: re.Match) -> str:
        tag, lead, day, year, clock = m.groups()
        utc = datetime.strptime(f'{day}{year or parse_iso(d.NOW_ISO).strftime(" %Y")} {clock} +0000', '%d %b %Y %H:%M %z')
        there = utc.astimezone(ZoneInfo(READER_ZONE))
        if there.date() != utc.date():
            raise ValueError(f'{m[0]}: the reader sees another day; choose an earlier time')
        zone = f'UTC{int(there.utcoffset().total_seconds() // 3600):+d}'
        return (f'{tag}<span class="when__part when__part--date">{lead}{day}{year or ""},</span>'
                f' <span class="when__part when__part--clock">{there:%H:%M}\u00a0{zone}</span>')
    return DATE_AND_MARK.sub(r'<span class="nobr">\1</span>', CLOCK.sub(local, html))


# The zone every time on the page is shown in, as the app's footer (the user,
# 2026-12-16); the demo viewer is in Berlin. Who is signed in can change it.
def footer_zone(persona: str | None) -> str:
    hours = int(parse_iso(d.NOW_ISO).astimezone(ZoneInfo(READER_ZONE)).utcoffset().total_seconds() // 3600)
    edit = 'player-edit.html' if persona == d.PLAYER_PAGE['name'] else '#profile'
    change = f' <span class="nobr">· <a href="{edit}">Change</a></span>' if persona else ''
    return f'<p class="footer-meta__zone">Times in {zone_name(READER_ZONE)} (UTC{hours:+d}){change}</p>'


def footer(persona: str | None, system: dict) -> str:
    """The pages the league wrote, "Rules" and "FAQ" first; only admins see the
    ones without a text (the user, 2026-12-25). Below, the zone and the theme."""
    links = ''.join(
        f'<li><a href="{href}">{title}</a>{"" if has_text else """ <span class="site-footer__empty">empty</span>"""}</li>'
        for title, href, has_text in LEAGUE_PAGES if has_text or persona == 'admin')
    return f'''<footer class="site-footer">
  <div class="site-footer__inner">
    <nav aria-label="League pages"><ul class="site-footer__pages">{links}</ul></nav>
    <div class="footer-meta">
      {footer_zone(persona)}
      <label class="theme-picker"><span class="theme-picker__label">Theme</span>
        <select class="select select--small"><option>{e(system["name"])}</option><option>Dark</option><option>Classic 42</option></select>
      </label>
    </div>
  </div>
</footer>'''


# Only where "Online now" has closed groups (a busy evening).
ONLINE_GROUPS_JS = '\n<script src="../js/online-groups.js" defer></script>'


def page(system: dict, filename: str, title: str, body: str, *, active: str | None = None,
         persona: str | None = None, page_class: str = '', unread: int | str | None = None,
         account_open: bool = False) -> tuple[str, str]:
    doc = f'''<!DOCTYPE html>
<html lang="en" data-theme="{system.get("theme_attr", system["id"])}" data-variant="{system["id"]}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{e(title)} · {e(d.LEAGUE)}</title>
<link rel="stylesheet" href="../css/system.css">
<script src="../js/menu.js" defer></script>
<script src="../js/scroll-region.js" defer></script>
<script src="../js/rline-tooltip.js" defer></script>
<script src="../js/description-preview.js" defer></script>{ONLINE_GROUPS_JS if "online-group__toggle" in body else ""}
</head>
<body class="page page--{page_class or filename.removesuffix(".html")}">
{header(active, persona, unread, account_open)}
<main id="main" class="site-main" tabindex="-1">
{body}
</main>
{footer(persona, system)}
</body>
</html>
'''
    return filename, doc


def page_head(title: str, *, kicker: str | None = None, lede: str | None = None, actions: str = '') -> str:
    k = f'<p class="page-head__kicker">{kicker}</p>' if kicker else ''
    l = f'<p class="page-head__lede">{lede}</p>' if lede else ''
    a = f'<div class="page-head__actions">{actions}</div>' if actions else ''
    return f'<header class="page-head">{k}<h1 class="page-head__title">{title}</h1>{l}{a}</header>'


# --------------------------------------------------------------------------
# Pages
# --------------------------------------------------------------------------

def ranked_teams(table: list | None = None):
    """The Active tab: teams with a match in the last 45 days, ranked; table:
    other ratings than the fixtures' (teams-big-numbers)."""
    rows = [t for t in (table or teams()) if t[0] not in d.INACTIVE_NAMES]
    rank, prev = 0, None
    for i, t in enumerate(rows):
        if t[1] != prev:
            rank = i + 1
            prev = t[1]
        yield rank, t


def keep_fresh(entries, now: str, days: int):
    """The newest entry always; the next ones only while they are at most
    `days` old, stopping at the first stale one (HomePageService::keepFresh())."""
    from datetime import datetime, timedelta
    def parse(iso: str):
        return datetime.fromisoformat(iso.replace("Z", "+00:00"))
    cutoff = parse(now) - timedelta(days=days)
    kept = []
    for i, entry in enumerate(entries):
        if i > 0 and parse(entry[2]) < cutoff:
            break
        kept.append(entry)
    return kept


def shift_headings(body: str, title_level: int) -> str:
    """Headings in an entry text start below its title (HomePageService::shiftHeadings())."""
    return re.sub(r'<(/?)h([1-6])(?=[\s>/])', lambda m: f'<{m[1]}h{min(6, int(m[2]) + title_level)}', body)


def wide_table_demo(i: int, label: str) -> str:
    """A wide table in a narrow box (templates/pages/team/show.html.twig,
    "Record against each opponent"), as scroll_region_controller.js leaves it
    at the start: a named tab stop with the shadow at the end."""
    rows = ''.join(
        f'<tr><th scope="row"><a href="#team">{e(n)}</a></th><td class="num">{w}</td><td class="num">{dr}</td><td class="num">{l}</td><td class="num">{c}</td><td>15 Oct, won 6:4</td></tr>'
        for n, w, dr, l, c in WIDE_ROWS)
    focus = ' is-focus-demo' if i == 1 else ''
    return (f'<div class="ds-wide"><p class="ds-type__label">{e(label)}</p>'
            f'<div class="table-wrap is-wide has-more-end{focus}" tabindex="0" role="region" aria-labelledby="ds-wide-{i}">'
            f'<table class="data-table"><caption id="ds-wide-{i}" class="visually-hidden">Record of Active Team1 against each opponent</caption>'
            f'<thead><tr><th scope="col">Opponent</th><th scope="col" class="col-num">W</th><th scope="col" class="col-num">D</th><th scope="col" class="col-num">L</th>'
            f'<th scope="col" class="col-num">Change</th><th scope="col">Last</th></tr></thead><tbody>{rows}</tbody></table></div></div>')


WIDE_ROWS = [('Beatty, Cummings and Herzog', 0, 0, 1, '−32'), ('Dietrich, Braun and Morar', 0, 0, 1, '−19'), ('Gislason, Brown and Graham', 1, 0, 0, '+22'), ('Howell LLC', 1, 0, 0, '+21')]


def record_slices(won: int, drawn: int, lost: int) -> list[dict]:
    """The slices of the record pie, as TeamRecordViewData::slices() builds
    them: on a circle of length 100 (SVG pathLength), won, drawn, lost from
    12 o'clock. Ends come from running totals, so the last one ends at 100."""
    total = won + drawn + lost
    out, cum = [], 0
    for outcome, count in (('won', won), ('drawn', drawn), ('lost', lost)):
        if count == 0:
            continue
        offset = round(100 * cum / total, 2)
        cum += count
        share = round(round(100 * cum / total, 2) - offset, 2)
        out.append({'outcome': outcome, 'offset': offset, 'share': share,
                    'gap': 0 if share >= 100 else 100, 'angle': round(offset * 3.6, 2),
                    'fraction': count / total})
    return out


def record_block(won: int, drawn: int, lost: int, note: str = '', pie: bool = True, *, player: bool = False) -> str:
    """The team record (templates/components/team_record.html.twig): the
    pie, then Won, Drawn, Lost with their share, and Official matches.
    Without the pie (home "Your team"), the numbers alone. Without any
    official two-team match, one sentence instead of four zeros (six people
    chose so, the user, 2026-10-28). A player's record also counts matches
    against a side without a league team."""
    total = won + drawn + lost
    if not total:
        return '<p class="empty">No official two-team match yet.</p>'
    slices = record_slices(won, drawn, lost)
    circles = ''.join(
        f'<circle class="record-pie__slice record-pie__slice--{x["outcome"]}" cx="16" cy="16" r="8" pathLength="100"'
        f' stroke-dasharray="{x["share"]:g} {x["gap"]}" stroke-dashoffset="-{x["offset"]:g}" transform="rotate(-90 16 16)"></circle>'
        for x in slices)
    gaps = '' if len(slices) < 2 else ''.join(
        f'<line class="record-pie__gap" x1="16" y1="16" x2="16" y2="-0.5" transform="rotate({x["angle"]:g} 16 16)"></line>'
        for x in slices)
    pie_svg = (f'<svg class="record-pie" viewBox="0 0 32 32" width="88" height="88" aria-hidden="true" focusable="false">{circles}{gaps}</svg>'
           if total else '')
    share = {x['outcome']: x['fraction'] for x in slices}

    def item(outcome: str, label: str, count: int) -> str:
        if not total or not pie:
            return f'<div class="stats__item"><dt>{label}</dt><dd class="stats__num">{count}</dd></div>'
        return (f'<div class="stats__item" data-outcome="{outcome}"><dt><span class="stats__swatch stats__swatch--{outcome}" aria-hidden="true"></span>'
                f'<span>{label}</span></dt><dd class="stats__num"><span class="stats__count">{count}</span>'
                f'<span class="stats__share">{round(100 * share.get(outcome, 0))}%</span></dd></div>')

    numbers = f'''<dl class="stats">
        {item("won", "Won", won)}
        {item("drawn", "Drawn", drawn)}
        {item("lost", "Lost", lost)}
        <div class="stats__item stats__item--total"><dt>Official matches</dt><dd class="stats__num">{total}</dd></div>
      </dl>'''
    counted = 'with two sides' if player else 'between two league teams'
    foot = f'<p class="stats__note">Official matches {counted}, the ones that move the rating.{(" Not counted: " + e(note) + ".") if note else ""}</p>'
    if not total or not pie:
        return numbers + foot
    return f'<div class="record"><div class="record__layout">{pie_svg}{numbers}</div></div>{foot}'


def php_round(value: float) -> float:
    """PHP 8.4's round() to one decimal: it rounds the shortest decimal form
    of the float, halves away from zero (62.449999999999996 gives 62.4)."""
    return float(Decimal(repr(value)).quantize(Decimal('0.1'), rounding=ROUND_HALF_UP))


# The rating line's label rooms, in units (V3, 2026-10-26): "1200 / start"
# stands left of where the line begins; the right strip holds only "now".
RLINE_LEFT, RLINE_LABEL_ROOM = 44.0, 80.0


def rating_line_geometry(start: int, steps: list[tuple[str, int]], width: int, height: int) -> dict:
    """The geometry of src/Service/RatingLineBuilder.php, with V3's rooms: the
    start label left of the line, so it can never touch it."""
    left, label_room, top, bottom_room, min_span = RLINE_LEFT, RLINE_LABEL_ROOM, 30.0, 28.0, 100
    ratings = [r for _, r in steps]
    lo, hi = float(min(start, *ratings)), float(max(start, *ratings))
    if hi - lo < min_span:
        pad = (min_span - (hi - lo)) / 2
        lo, hi = lo - pad, hi + pad
    right, bottom, count = width - label_room, height - bottom_room, len(steps)

    def x(i: int) -> float:
        return php_round(left + i * (right - left) / count)

    def y(rating: int) -> float:
        return php_round(top + (hi - rating) / (hi - lo) * (bottom - top))

    points = [(x(0), y(start))] + [(x(i + 1), y(r)) for i, r in enumerate(ratings)]
    base_y, last = y(start), ratings[-1]
    now = (x(count), y(last))
    low_index = ratings.index(min(ratings))
    low = (x(low_index + 1), y(ratings[low_index]), ratings[low_index]) \
        if ratings[low_index] < start and low_index != count - 1 else None
    line = ' '.join(f'{px:.1f},{py:.1f}' for px, py in points)
    return {'width': width, 'height': height, 'start': start, 'base_y': base_y, 'left': left, 'right': right,
            'points': points, 'now': now, 'last': last, 'diff': last - start, 'low': low,
            'lowest': int(min(start, *ratings)),
            'label_x': right + 10, 'start_x': left - 6, 'now_y': php_round(now[1] + 6),
            'area': f'M{points[0][0]:.1f},{base_y:.1f} L{line} L{now[0]:.1f},{base_y:.1f} Z'}


def date_tag(day: str) -> str:
    """A date as time_tag(…, 'short') prints it ("2 Aug 2026"), with its datetime."""
    return f'<time datetime="{datetime.strptime(day, "%d %b %Y").date().isoformat()}">{day}</time>'


# RatingLineViewData::MIN_DOT_STEP: dots only while a step is this many units
# wide. A dot of radius 3 with its 1.5 outline is 7.5 units across, so at 8
# they never touch (V3: the plot is narrower, players wanted the dots kept).
MIN_DOT_STEP = 8
DOT_RADIUS = 3
# Dots only up to this many matches: a longer line reads like a price chart,
# and the dots of 64 matches looked like a string of beads; a usual team keeps
# them (the user, 2026-11-05, after nine players were asked twice).
MAX_DOT_MATCHES = 25
# Half the width of the lowest number (four bold digits at 14 units), so it
# never reaches into the left room where "1200 / start" stands.
LOW_LABEL_HALF = 18


def signed(change: int) -> str:
    return f'+{change}' if change > 0 else f'−{abs(change)}' if change < 0 else '±0'


def rating_line_svg(g: dict, uid: str) -> str:
    """One size of the line, as the svg macro in _rating_line.html.twig draws
    it: "1200 / start" left of the line, "now" on the right, no dates (the
    note names the span) and no change: beside the last point it read as the
    last match's (2026-10-26); the sentence above says it."""
    w, h = g['width'], g['height']
    pts = g['points']
    matches = len(pts) - 1
    dots = ''.join(f'<circle class="rline__dot" cx="{px:g}" cy="{py:g}" r="{DOT_RADIUS}"/>' for px, py in pts[1:-1]) \
        if matches <= MAX_DOT_MATCHES and (g['right'] - g['left']) / matches >= MIN_DOT_STEP else ''
    low = ''
    if g['low']:
        lx, ly, lr = g['low']
        if lx - LOW_LABEL_HALF < g['left']:
            lx, anchor = g['left'], 'start'
        else:
            anchor = 'end' if lx > g['right'] - 24 else 'middle'
        low = f'<text class="rline__label rline__label--down rline__num" x="{lx:g}" y="{ly + 20:g}" text-anchor="{anchor}">{lr}</text>'
    return f'''<div class="rline__plot rline__plot--s{w}">
    <svg class="rline__svg" viewBox="0 0 {w} {h}" width="{w}" height="{h}" aria-hidden="true" focusable="false">
      <defs><clipPath id="{uid}-up"><rect x="0" y="0" width="{w}" height="{g["base_y"]:g}"/></clipPath>
        <clipPath id="{uid}-down"><rect x="0" y="{g["base_y"]:g}" width="{w}" height="{h - g["base_y"]:g}"/></clipPath></defs>
      <path class="rline__area rline__area--rise" clip-path="url(#{uid}-up)" d="{g["area"]}"/>
      <path class="rline__area rline__area--fall" clip-path="url(#{uid}-down)" d="{g["area"]}"/>
      <line class="rline__base" x1="{g["left"]:g}" y1="{g["base_y"]:g}" x2="{g["right"] + 4:g}" y2="{g["base_y"]:g}"/>
      <polyline class="rline__line" points="{" ".join(f"{px:g},{py:g}" for px, py in pts)}"/>
      {dots}<circle class="rline__now" cx="{g["now"][0]:g}" cy="{g["now"][1]:g}" r="6"/>
      <text class="rline__label rline__label--start rline__num" x="{g["start_x"]:g}" y="{g["base_y"] + 5:g}" text-anchor="end">{g["start"]}</text>
      <text class="rline__label rline__label--start" x="{g["start_x"]:g}" y="{g["base_y"] + 18:g}" text-anchor="end">start</text>
      <text class="rline__label" x="{g["label_x"]:g}" y="{g["now_y"]:g}"><tspan class="rline__num">{g["last"]}</tspan> now</text>
      {low}
    </svg>
  </div>'''


def tip_result(m: dict, for_team: str | None = None) -> str:
    """The match in plain words for a tooltip: "Won 5:3 against X", "1st of 3"."""
    outcome = team_outcome(m)
    played_for = f' for {for_team}' if for_team else ''
    if outcome == 'place':
        ranked = sorted(m['sides'], key=lambda x: -x[1])
        place = [t for t, _ in ranked].index(m['sides'][0][0]) + 1
        return f'{ORDINAL.get(place, f"{place}th")} of {len(m["sides"])}{played_for}'
    word = {'won': 'Won', 'drawn': 'Drawn', 'lost': 'Lost'}[outcome]
    link = 'with' if outcome == 'drawn' else 'against'
    return f'{word} {m["sides"][0][1]}:{m["sides"][1][1]}{played_for} {link} {m["sides"][1][0]}'


def line_tips(matches: list[dict], change, after, for_team: str | None = None) -> list[str]:
    """One tooltip text per rated match, in played order, as the line's steps:
    "#20 · Won 5:3 against X · +14, now 1260". No dates: written here they
    would show in UTC, not in the viewer's zone."""
    rated = sorted((m for m in matches if change(m) is not None), key=lambda m: (m['played'], m['id']))
    return [f'#{m["id"]} · {tip_result(m, for_team)} · {signed(change(m))}, now {after(m)}' for m in rated]


def match_span(first: str, last: str) -> str:
    """The span of the line's matches for its note, "2 Aug to 26 Sep": time
    tags, this year's dates without the year, as the browser shows them."""
    def tag(day: str) -> str:
        t = datetime.strptime(day, '%d %b %Y')
        shown = f'{t.day} {t:%b}' if t.year == 2026 else day
        return f'<time datetime="{t.date().isoformat()}">{shown}</time>'
    return f'{tag(first)} to {tag(last)}'


def rating_line_block(start: int, steps: list[tuple[str, int]], uid: str, tips: list[str] | None = None) -> str:
    """The team's rating line (templates/pages/home/_rating_line.html.twig):
    the sentence says it in words and is the text alternative; four sizes,
    the box shows the largest that fits, never enlarged."""
    if len(steps) >= 2:
        lowest = min(start, *(r for _, r in steps))
        summary = (f'From {start} at the start to {steps[-1][1]} now ({signed(steps[-1][1] - start)}) '
                   f'over {len(steps)} rated matches; the lowest was {lowest}.')
        plots = ''.join(rating_line_svg(rating_line_geometry(start, steps, w, h), f'{uid}-{w}')
                        for w, h in ((240, 170), (320, 190), (480, 210), (640, 230)))
    elif steps:
        summary = f'One rated match so far: from {start} at the start to {steps[0][1]} now ({signed(steps[0][1] - start)}).'
        plots = ''
    else:
        summary = f'No rated match yet: the team stands at the start rating of {start}.'
        plots = ''
    if tips is not None and len(tips) != len(steps):
        raise ValueError(f'{len(tips)} tooltip texts for {len(steps)} steps')
    data = f' data-tips="{e(json.dumps(tips, ensure_ascii=False))}"' if tips and plots else ''
    return f'''<figure class="rline"{data}>
    <figcaption class="rline__head"><span class="rline__title">Rating after each rated match</span>
      {f'<span class="rline__note">one step per match, in played order, {match_span(steps[0][0], steps[-1][0])}</span>' if plots else ''}</figcaption>
    <p class="rline__summary">{summary}</p>
    {plots}
  </figure>'''


def your_team_more() -> str:
    """The link that ends "Your team", loaded or failed."""
    return f'<p class="your-team__more"><a href="#team">{e(d.YOUR_TEAM["team"])}: team page</a></p>'


def bold_outcome(sentence: str) -> str:
    """The outcome that starts a match's sentence, "Won" or "1st of 3", in bold."""
    return re.sub(r'^(Won|Lost|Drawn|\d+(?:st|nd|rd|th) of \d+)', r'<span class="ledger__outcome">\1</span>', sentence, count=1)


def last_match_line(sentence: str, change: int | None, after: int | None) -> str:
    """The last match in the short "Your team": the outcome without the
    opponents, then the rating change."""
    outcome = re.split(' against | with ', sentence)[0]
    return (f'<p class="your-team__line">Last match: {e(outcome[0].lower() + outcome[1:])}, '
            f'{"not rated" if change is None else delta(after - change, after)}</p>')


def your_team_block(*, deactivated: bool = False) -> str:
    """"Your team" as the lazy frame shows it for persona "player"
    (templates/pages/home/_your_team.html.twig): the record as numbers, the
    pie stays on the team page; then the rating line. Phones and tablets show
    a short summary instead, so "Latest results" stays in place while the
    block loads (the user, 2026-12-26). On a deactivated team
    (chosen 2026-10-25) only a sentence and the way out, and a team that no
    longer plays shows no numbers. Its page stays readable, so the name is a
    link (the user, 2026-11-06)."""
    y = d.YOUR_TEAM
    if deactivated:
        return f'''<div class="your-team your-team--deactivated">
      <p class="your-team__none">{team_link(y["team"])} has been deactivated. It no longer plays in the league. Leave it, then you can join another team or start your own.</p>
      <a class="btn btn--secondary btn--wrap" href="#leave">Leave {e(y["team"])}</a>
    </div>'''
    ranked = sum(1 for t in teams() if t[4])
    rows = ''
    for mid, played, sentence, change, after in y['last']:
        if change is None:
            numbers = '<td class="ledger__change"><span class="ledger__none">Not rated</span></td><td class="ledger__after"></td>'
        else:
            direction = 'up' if change > 0 else 'down' if change < 0 else 'zero'
            numbers = (f'<td class="ledger__change"><span class="rating-cell rating-cell--{direction}">{delta(after - change, after)}</span></td>'
                       f'<td class="ledger__after num">{after}</td>')
        rows += (f'<tr><td class="ledger__date"><a href="match.html"><time>{played}</time></a></td>'
                 f'<th scope="row" class="ledger__match">{bold_outcome(e(sentence))}</th>{numbers}</tr>')
    return f'''<div class="your-team">
      <p class="your-team__head"><a class="your-team__name" href="#team">{e(y["team"])}</a> {rating_with_rank(y["rating"])}
        <span class="your-team__rank">rank {y["rank"]} of {ranked}</span></p>
      <div class="your-team__summary">
        <p class="your-team__line">{y["won"]} won · {y["drawn"]} drawn · {y["lost"]} lost</p>
        {last_match_line(*y["last"][0][2:])}
        <p class="your-team__history"><a href="#team">Rating history and matches</a></p>
      </div>
      <div class="your-team__details">
      {record_block(y["won"], y["drawn"], y["lost"], d.TEAM_PAGE["not_counted"], pie=False)}
      {rating_line_block(y["start"], y["history"], "rline-your-team", line_tips(d.TEAM_HISTORY, lambda m: m['change'], lambda m: m['after']))}
      <div class="your-team__matches">
        <table class="ledger">
          <caption class="ledger__caption">Last {len(y["last"])} matches played</caption>
          <thead><tr><th scope="col" class="ledger__date">Played</th><th scope="col">Match</th>
            <th scope="col" class="ledger__change">Change</th><th scope="col" class="ledger__after">Rating after</th></tr></thead>
          <tbody>{rows}</tbody>
        </table>
      </div>
      {your_team_more()}
      </div>
    </div>'''


# As an old league website might have had it: a longer text with a heading.
HOME_OWN_TEXT = (
    '<p>We play 2v2 and 3v3 matches all year. Read the <a href="#">rules</a>, find a team, and have fun.</p>'
    '<p>New here? Ask on the forum for a team, or start your own with one friend.</p>'
    '<h1>How to play</h1>'
    '<ul><li>Join a team, or create one.</li><li>Find an opponent and agree on a time.</li>'
    '<li>Play on one of the league servers.</li></ul>')


def page_home(s, *, filename: str = 'home.html', deactivated: bool = False, no_news: bool = False,
              loading: bool = False, remembered: bool = False, failed: bool = False,
              unread_failed: bool = False, account_open: bool = False, own_text: bool = False,
              admin: bool = False):
    """The shipped home page (templates/pages/home.html.twig) as persona
    "player": a short welcome, the news, "Your team", and "Latest results".
    With `deactivated`, the player is still on a team that was deactivated.
    With `no_news`, the league has no news yet: the heading and the link stay,
    the strip says it is empty (the user, 2026-10-27). With `loading`, "Your
    team" before it arrives: a spinner and "Loading…" (the heading names the
    part; "your team" is untrue without one, 2026-11-27), as "Online now",
    and no team marked in "Latest results" yet (2026-10-29). With
    `remembered`, the header before the check: the name the browser kept from
    the last visit at once, the unread count only after the check
    (2026-10-29). With `failed`, "Your team" could not load: the quiet line
    of "Online now" with "Try again", then the loaded box's own link; without
    a known team the line alone (2026-10-29). Each "Try again" is named for
    its part, "Try again: your team" (2026-11-27). With `unread_failed`, the
    unread count could not load: a grey "?" on the inbox (2026-10-29). With
    `account_open`, the account menu behind the avatar is open (2026-11-06).
    With `own_text`, a text the league wrote takes the place of the fixed
    sentence (the user, 2026-12-24). With `admin`, "Edit welcome text" in the
    head (the user, 2026-12-25)."""
    news = [] if no_news else keep_fresh(d.NEWS, d.NOW_ISO, d.NEWS_FRESH_DAYS)
    entries = ''.join(
        f'''<li class="news-feed__item"><article class="news-entry" aria-labelledby="news-entry-{i}">
      <h3 class="news-entry__title" id="news-entry-{i}"><a href="news.html">{e(t)}</a></h3>
      <p class="news-entry__meta"><time datetime="{iso}">{date}</time> · {e(author)}</p>
      <div class="news-entry__text user-content">{shift_headings(body, 3)}</div>
    </article></li>'''
        for i, (t, date, iso, author, body) in enumerate(news, 1))
    # A deactivated team sends no id, so no row is marked as the viewer's.
    mine = None if deactivated or loading or failed or admin else d.YOUR_TEAM['team']
    if failed:
        your_team = ('<div class="your-team"><p class="failed-line">Could not load your team. '
                     f'<button class="btn btn--secondary btn--small" type="button" aria-label="Try again: your team">Try again</button></p>{your_team_more()}</div>')
    elif loading:
        your_team = ('<div class="your-team your-team--loading"><p class="loading-line"><span class="spinner" aria-hidden="true"></span>'
                     'Loading…</p></div>')
    elif admin:
        your_team = ('<div class="your-team"><p class="your-team__none">You are not in a team yet.</p>'
                     '<a class="btn btn--secondary" href="teams.html">Find a team</a></div>')
    else:
        your_team = your_team_block(deactivated=deactivated)
    groups = ''.join(match_list_group(*m, mine=mine, played_on=d.MATCH_LIST_MAPS.get(m[0]), numbered=True) for m in d.MATCH_LIST[:4])
    intro = (f'<div class="home-intro__text user-content">{shift_headings(HOME_OWN_TEXT, 1)}</div>' if own_text else
             '<p class="home-intro__text">A league website for BZFlag teams: find a team, arrange your matches, and keep score.</p>')
    title = f'<h1 class="home-intro__title" id="home-intro-title">Welcome to {e(d.LEAGUE)}</h1>'
    if admin:
        title = f'<div class="home-intro__head">{title}<a class="btn btn--secondary" href="home-text-edit.html">Edit welcome text</a></div>'
    body = f'''
<section class="home-intro" aria-labelledby="home-intro-title">
  {title}
  {intro}
  <p class="home-intro__actions"><a class="btn btn--secondary" href="teams.html">Browse teams</a></p>
</section>

<section class="news-strip" aria-labelledby="news-strip-title">
  <header class="section-head">
    <h2 class="section-head__title" id="news-strip-title">News</h2>
    <a class="section-head__more" href="news.html">{"All news" if no_news else f"All {len(d.NEWS_ARCHIVE)} news"}</a>
  </header>
  {'<p class="empty">No news yet.</p>' if no_news else f"""<ol class="news-feed">
    {entries}
  </ol>"""}
</section>

<div class="home-cols home-cols--two">
  <section class="home-your-team" aria-labelledby="home-your-team-title">
    <header class="section-head"><h2 class="section-head__title" id="home-your-team-title">Your team</h2></header>
    <div class="home-your-team__part">{your_team}</div>
  </section>
  <section class="home-results" aria-labelledby="home-results-title">
    <header class="section-head">
      <h2 class="section-head__title" id="home-results-title">Latest results</h2>
      <a class="section-head__more" href="matches.html">All matches</a>
    </header>
    <p class="home-results__help">Newest entry first: a match entered late shows up here too.</p>
    <div class="table-wrap table-wrap--matches">
    <table class="match-table">
      <caption class="visually-hidden">Latest results</caption>
      <colgroup><col><col><col><col class="match-table__col-rating"><col class="match-table__col-change"></colgroup>
      <thead><tr><th scope="col" class="match-table__place"><span aria-hidden="true">#</span><span class="visually-hidden">Place</span></th>
        <th scope="col">Team</th><th scope="col" class="match-table__score">Score</th>
        <th scope="col" class="match-table__rating">Rating after</th><th scope="col" class="match-table__change">Change</th></tr></thead>
      {groups}
    </table>
    </div>
  </section>
</div>'''
    unread = 0 if remembered else 'unknown' if unread_failed else None
    return page(s, filename, 'Home', body, active=None, persona='admin' if admin else 'player', unread=unread, account_open=account_open)


def page_home_team_deactivated(s):
    return page_home(s, filename='home-team-deactivated.html', deactivated=True)


def page_home_loading(s):
    return page_home(s, filename='home-loading.html', loading=True)


def page_home_failed(s):
    return page_home(s, filename='home-failed.html', failed=True)


def page_home_unread_failed(s):
    return page_home(s, filename='home-unread-failed.html', unread_failed=True)


def page_home_account_remembered(s):
    return page_home(s, filename='home-account-remembered.html', remembered=True)


def page_home_account_open(s):
    return page_home(s, filename='home-account-open.html', account_open=True)


def page_home_own_text(s):
    return page_home(s, filename='home-own-text.html', own_text=True)


def page_home_admin(s):
    # An admin without a team, as admin1 of the fixtures.
    return page_home(s, filename='home-admin.html', own_text=True, admin=True)


def page_home_no_news(s):
    return page_home(s, filename='home-no-news.html', no_news=True)


def members_label(count: int) -> str:
    """"1 member", "6 members"."""
    return f'{count} member' if count == 1 else f'{count} members'


def team_tabs(current: str, inactive: int | None = None) -> str:
    """Active and Inactive as Daylight's folder tabs, each with its count."""
    active = sum(1 for _ in ranked_teams())
    inactive = len(inactive_teams()) if inactive is None else inactive
    tabs = [('active', 'Active', 'teams.html', active), ('inactive', 'Inactive', 'teams-inactive.html', inactive)]
    mark = ' aria-current="page"'
    links = ''.join(f'<a class="folder-tab" href="{href}"{mark if key == current else ""}>{label} '
                    f'<span class="count count--neutral">{count}</span></a>' for key, label, href, count in tabs)
    return f'<nav class="folder-tabs team-tabs" aria-label="Which teams">{links}</nav>'


def rank_legend() -> str:
    """What the rank images mean, below either tab, folded."""
    if 'rank_images' in FEAT:
        items = ''.join(f'<li>{tier_badge(r, True)}<span>Rating {r if r > 700 else "below 800"}{"+" if r == 1900 else ("–" + str(r + 99) if r > 700 else "")}</span></li>'
                        for r in range(1900, 600, -100))
        # Folded, as in the data proposal: open, it took half a phone screen.
        return f'<details class="legend"><summary class="legend__summary">What do the rank images mean?</summary><ul class="legend__list">{items}</ul></details>'
    items = ''.join(
        f'<li>{tier_badge(r, True)}<span>{e(lbl)} — rating {thr}+</span></li>' if thr > 0 else
        f'<li>{tier_badge(r, True)}<span>{e(lbl)} — below {d.DEFAULT_RATING - 20}</span></li>'
        for r, (lvl, _, thr, lbl) in zip([1260, 1225, 1190, 1150], d.TIERS))
    items += f'<li>{tier_badge(1200, False)}<span>New — no official match yet</span></li>'
    return f'<details class="legend"><summary class="legend__summary">What do the badges mean?</summary><ul class="legend__list">{items}</ul></details>'


def inactive_teams() -> list[tuple]:
    """No match in the last 45 days and not deactivated."""
    return [t for t in d.INACTIVE_TEAMS if not t[5]]


def deactivated_teams() -> list[tuple]:
    return [t for t in d.INACTIVE_TEAMS if t[5]]


def last_match_cell(last: str | None, founded: str | None) -> str:
    """The last match with its age, or when a team that never played was founded."""
    if last:
        return f'{when(last, "short")} <span class="ago">{ago(last)}</span>'
    return f'<span class="no-value">none</span> <span class="muted">· founded {date_tag(founded)}</span>'


def page_teams_inactive(s, *, filename: str = 'teams-inactive.html', teams: list | None = None,
                        deactivated: list | None = None):
    """The Inactive tab: no match in the last 45 days, most recent first,
    never played last. Not ranked, so no rank column. Deactivated teams have
    their own list behind a link (the user, 2026-10-25), shown only when a
    team is deactivated. Without inactive teams, one sentence instead of the
    table and the rank legend (nine people chose so, the user, 2026-10-28).
    On phones the facts move under the name."""
    teams = inactive_teams() if teams is None else teams
    deactivated = deactivated_teams() if deactivated is None else deactivated
    link = (f'\n<p class="page-foot"><a href="teams-deactivated.html">Deactivated teams ({len(deactivated)})</a></p>'
            if deactivated else '')
    if not teams:
        body = f'''
{page_head("Teams", kicker="League table")}
{team_tabs("inactive", inactive=0)}
<p class="tab-lede">No inactive teams: every team played a match in the last 45 days. A team that goes 45 days without one shows up here.</p>{link}'''
        return page(s, filename, 'Inactive teams', body, active='teams')
    rows = ''
    for name, rating, last, founded, members, _ in teams:
        meta_last = f'last match {when(last, "short")}' if last else 'no match yet'
        rows += f'''<tr>
  <th scope="row" class="col-team"><span class="team-cell"><span class="team-cell__text"><a class="team-cell__name" href="#team">{e(name)}</a><span class="row-meta">{meta_last} · {members_label(members)}</span></span></span></th>
  <td class="col-num col-rating">{rating_with_rank(rating)}</td>
  <td class="col-wide col-date">{last_match_cell(last, founded)}</td>
  <td class="col-num col-wide">{members}</td>
</tr>'''
    body = f'''
{page_head("Teams", kicker="League table")}
{team_tabs("inactive")}
<p class="tab-lede">No match in the last 45 days, most recent first. They keep their pages, their matches and their last rating, but are not ranked; a match makes them active again.</p>
<div class="table-wrap">
<table class="data-table standings standings--inactive">
  <caption class="visually-hidden">Inactive teams, most recent match first</caption>
  <thead><tr><th scope="col" class="col-team">Team</th><th scope="col" class="col-num col-rating">Last rating</th>
    <th scope="col" class="col-wide">Last match</th><th scope="col" class="col-num col-wide">Members</th></tr></thead>
  <tbody>
{rows}
  </tbody>
</table>
</div>
{rank_legend()}{link}'''
    return page(s, filename, 'Inactive teams', body, active='teams')


def page_teams_inactive_none(s):
    """Every team played in the last 45 days and none is deactivated."""
    return page_teams_inactive(s, filename='teams-inactive-none.html', teams=[], deactivated=[])


def page_teams_deactivated(s):
    """Deactivated teams in a list of their own, behind a link under the
    Inactive tab, so a paused team never stands next to them. Each leads to
    its readable page, where an admin can reactivate it."""
    rows = ''
    for name, rating, last, founded, members, gone in deactivated_teams():
        meta_last = f'last match {when(last, "short")}' if last else 'no match yet'
        href = 'team-deactivated.html' if name == d.NIGHT_SHIFT['team'] else '#team'
        rows += f'''<tr>
  <th scope="row" class="col-team"><span class="team-cell"><span class="team-cell__text"><a class="team-cell__name" href="{href}">{e(name)}</a><span class="row-meta">deactivated {when(gone, "short")} · {meta_last}</span></span></span></th>
  <td class="col-num col-rating">{rating_with_rank(rating)}</td>
  <td class="col-wide col-date">{last_match_cell(last, founded)}</td>
  <td class="col-wide">{when(gone, "short")}</td>
</tr>'''
    # "an admin" links to Contact, so players know whom to ask (an admin's idea).
    lede = ('They have no members and are not ranked. Their pages, matches and ratings stay. '
            'Only <a href="#contact">an admin</a> can reactivate a team, from its page, with a new captain.')
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="teams.html">Teams</a></li><li><span aria-current="page">Deactivated teams</span></li></ol></nav>
{page_head("Deactivated teams", lede=lede)}
<div class="table-wrap">
<table class="data-table standings standings--inactive">
  <caption class="visually-hidden">Deactivated teams, most recent match first</caption>
  <thead><tr><th scope="col" class="col-team">Team</th><th scope="col" class="col-num col-rating">Last rating</th>
    <th scope="col" class="col-wide">Last match</th><th scope="col" class="col-wide">Deactivated</th></tr></thead>
  <tbody>
{rows}
  </tbody>
</table>
</div>'''
    return page(s, 'teams-deactivated.html', 'Deactivated teams', body, active='teams')


def page_teams(s, *, filename: str = 'teams.html', table: list | None = None):
    """The Active tab: teams with a match in the last 45 days (or founded in
    them), ranked by rating, with the last match; the others are under
    Inactive. On phones the last match moves under the name. table: other
    ratings (teams-big-numbers)."""
    rows = []
    for rank, (name, rating, act, members, rated) in ranked_teams(table):
        last = d.LAST_MATCH[name]
        rows.append(f'''<tr class="standings__row" data-tier="{d.tier_of(rating, rated)[0]}">
  <td class="col-rank">{rank}</td>
  <th scope="row" class="col-team"><span class="team-cell">{'' if 'rank_images' in FEAT else tier_badge(rating, rated)}<span class="team-cell__text"><a class="team-cell__name" href="#team">{e(name)}</a><span class="row-meta">{members_label(members)} · last match {when(last, "short")}</span></span></span></th>
  <td class="col-num col-rating">{rating_with_rank(rating) if 'rank_images' in FEAT else rating}</td>
  <td class="col-num col-wide">{act:.2f}</td>
  <td class="col-wide col-date">{last_match_cell(last, None)}</td>
  <td class="col-num col-wide">{members}</td>
</tr>''')
    body = f'''
{page_head("Teams", kicker="League table")}
{team_tabs("active")}
<p class="tab-lede">Teams that played in the last 45 days, or were founded in them: {len(rows)} ranked by rating. Teams that stopped playing are under <a href="teams-inactive.html">Inactive</a>, with their matches and last rating.<span class="wide-only"> Activity counts the match minutes of the last 45 days, divided by 15: one <span class="nobr">30-minute</span> match makes 2.00.</span></p>
<div class="table-wrap">
<table class="data-table standings">
  <caption class="visually-hidden">Active teams ranked by rating</caption>
  <thead><tr>
    <th scope="col" class="col-rank"><abbr title="Rank">#</abbr></th>
    <th scope="col" class="col-team">Team</th>
    <th scope="col" class="col-num col-rating">Rating</th>
    <th scope="col" class="col-num col-wide">Activity</th>
    <th scope="col" class="col-wide">Last match</th>
    <th scope="col" class="col-num col-wide">Members</th>
  </tr></thead>
  <tbody>
{"".join(rows)}
  </tbody>
</table>
</div>
{rank_legend()}'''
    return page(s, filename, 'Teams', body, active='teams')


def page_teams_big_numbers(s):
    """The league table with ratings from 1735 down to 1060, each with its
    own rank image (the user, 2026-11-05)."""
    return page_teams(s, filename='teams-big-numbers.html', table=d.TEAMS_WIDE)


def page_seasons(s):
    """The running season, as in the app (templates/pages/season/show.html.twig):
    a match without a map is in the figures but in no row of the maps; a season
    without any map has no such section (the user, 2026-12-28)."""
    wide = 'col-num col-wide'

    def ranked(rows: list, key) -> list:
        return [(1 + sum(key(o) > key(r) for o in rows), r) for r in rows]

    def section(slug: str, title: str, content: str, lede: str = '') -> str:
        text = f'<p class="section-lede">{lede}</p>\n' if lede else ''
        return (f'<section class="season-section" aria-labelledby="season-{slug}-title">\n<header class="section-head">'
                f'<h2 class="section-head__title" id="season-{slug}-title">{title}</h2></header>\n{text}{content}\n</section>\n')

    def table(title: str, cls: str, heads: list, rows: str) -> str:
        cols = ''.join(f'<th scope="col" class="{c}">{h}</th>' for h, c in [('<abbr title="Position">#</abbr>', 'col-rank'), *heads])
        return (f'<div class="table-wrap">\n<table class="data-table standings {cls}">\n  <caption class="visually-hidden">{title}</caption>\n'
                f'  <thead><tr>{cols}</tr></thead>\n  <tbody>{rows}</tbody>\n</table>\n</div>')

    def cells(position: int, name: str, meta: str, numbers: list) -> str:
        nums = ''.join(f'<td class="{c}">{n}</td>' for n, c in numbers)
        return f'<tr><td class="col-rank">{position}</td><th scope="row" class="col-name">{name} <span class="row-meta">{meta}</span></th>{nums}</tr>\n'

    ratings = {t[0]: t[1] for t in d.TEAMS}
    standings = ''
    for position, (name, won, drawn, lost) in ranked(d.SEASON_STANDINGS, lambda t: (4 * t[1] + 2 * t[2] + t[3], t[1], t[2])):
        rating = rating_with_rank(ratings[name])
        standings += cells(position, f'<a class="team-cell__name" href="#team">{e(name)}</a>', f'{won}–{drawn}–{lost} · {rating}',
                           [(won + drawn + lost, 'col-num'), (won, wide), (drawn, wide), (lost, wide), (rating, wide),
                            (4 * won + 2 * drawn + lost, 'col-num col-points')])
    both = lambda official, fun: f'{official} official · {fun} fun'
    maps = ''.join(cells(position, f'<a href="{"matches-map.html" if name == "hix" else "#map"}"><bdi>{e(name)}</bdi></a>', both(official, fun), [(official, wide), (fun, wide), (official + fun, 'col-num col-points')])
                   for position, (name, official, fun) in ranked(d.SEASON_MAPS, lambda m: m[1] + m[2]))
    players = ''.join(cells(position, f'<a class="player-cell__name" href="#u">{callsign(name)}</a>', both(official, fun),
                            [(official, wide), (fun, wide), (f'{2 * (official + fun):.2f}', 'col-num col-points')])
                      for position, (name, official, fun) in ranked(d.SEASON_PLAYERS, lambda p: p[1] + p[2]))
    figures = ''.join(f'<div class="stats__item"><dt>{label}</dt><dd class="stats__num">{n}</dd></div>' for label, n in [
        ('Official matches', sum(w + dr + lo for _, w, dr, lo in d.SEASON_STANDINGS) // 2), ('Fun matches', d.SEASON_FUN_MATCHES),
        ('Active teams', len(d.SEASON_STANDINGS)), ('Active players', len(d.SEASON_PLAYERS))])
    past = ''.join(f'<li><a href="#season">{name}</a><span class="past-seasons__meta">{e(text)}</span></li>' for name, text in d.PAST_SEASONS)
    short = lambda letter, word: (f'<abbr title="{word}">{letter}</abbr>', wide)
    body = f'''
<header class="page-head"><h1 class="page-head__title">Summer 2026</h1>
<p class="season-head__meta"><span class="tag">Running</span> <span>July – September 2026 · league time (UTC)</span></p>
<p class="season-head__rules">Win 4 · Draw 2 · Loss 1 · official matches between league teams count</p></header>
''' + section('standings', 'Team standings', table('Team standings', 'season-standings', [
        ('Team', 'col-name'), ('Played', 'col-num'), short('W', 'Wins'), short('D', 'Draws'), short('L', 'Losses'), ('Rating', wide), ('Points', 'col-num')], standings),
        lede='Rating: each team’s rating today.') \
        + section('stats', 'Season in numbers', f'<div class="card card__body season-stats"><dl class="stats">{figures}</dl></div>') \
        + section('maps', 'Most played maps', table('Most played maps', 'season-maps', [('Map', 'col-name'), ('Official', wide), ('Fun', wide), ('Matches', 'col-num')], maps)) \
        + section('players', 'Most active players', table('Most active players', 'season-players', [
            ('Player', 'col-name'), ('Official', wide), ('Fun', wide), ('Activity', 'col-num')], players),
            lede='Activity: one point per 15 minutes of match time, official and fun matches alike. Only players recorded in a match count.') \
        + '<nav class="season-pager" aria-label="Season pages"><a href="#season" rel="prev">Previous season</a></nav>\n' \
        + section('past', 'Past seasons', f'<ul class="card past-seasons">{past}</ul>')
    return page(s, 'seasons.html', 'Summer 2026', body, active='seasons')


def parse_iso(iso: str) -> datetime:
    return datetime.fromisoformat(iso.replace('Z', '+00:00'))


# MatchViewData::LATE_ENTRY_DAYS
LATE_ENTRY_DAYS = 7
MATCH_MINUTES = 30


def late_days(m: dict) -> int | None:
    """Full days from the end of the match to its entry, when more than
    LATE_ENTRY_DAYS (MatchViewData::lateDays())."""
    end = parse_iso(m['played']) + timedelta(minutes=MATCH_MINUTES)
    days = int((parse_iso(m['entered']) - end).total_seconds() // 86400)
    return days if days > LATE_ENTRY_DAYS else None


def team_outcome(m: dict) -> str:
    """won, drawn, or lost for the team listed first; place for more than two teams."""
    if len(m['sides']) > 2:
        return 'place'
    own, other = m['sides'][0][1], m['sides'][1][1]
    return 'won' if own > other else 'drawn' if own == other else 'lost'


def ago(iso: str) -> str:
    """A relative time as the proposal writes it (js/live.js relative()):
    rounded to the nearest minute, hour, or day, counted from the mockup's
    reference time; ahead of it says "in …"."""
    now = datetime.fromisoformat(d.NOW_ISO.replace('Z', '+00:00'))
    then = datetime.fromisoformat(iso.replace('Z', '+00:00'))
    past = then <= now
    minutes = round(abs((now - then).total_seconds()) / 60)
    if minutes < 1:
        text = 'just now'
    elif minutes < 60:
        text = f'{minutes} min'
    elif minutes < 60 * 24:
        text = f'{round(minutes / 60)} h'
    else:
        days = round(minutes / (60 * 24))
        if days == 1:
            text = 'yesterday' if past else 'tomorrow'
        elif days < 45:
            text = f'{days} days'
        elif days < 365:
            text = f'{round(days / 30.4)} months'
        else:
            years = round(days / 365)
            text = '1 year' if years == 1 else f'{years} years'
    if text not in ('just now', 'yesterday', 'tomorrow'):
        text = f'{text} ago' if past else f'in {text}'
    return f'<time datetime="{iso}">{text}</time>'


def how_long(iso: str) -> str:
    """How long since a moment, for "Not updated for 8 min": the rounding of
    ago() without "ago"; never under a minute, one day is "1 day"."""
    minutes = round((parse_iso(d.NOW_ISO) - parse_iso(iso)).total_seconds() / 60)
    if minutes < 60:
        text = f'{max(minutes, 1)} min'
    elif minutes < 60 * 24:
        text = f'{round(minutes / 60)} h'
    else:
        days = round(minutes / (60 * 24))
        text = '1 day' if days == 1 else f'{days} days'
    return f'<time datetime="{iso}">{text}</time>'


def nation(code: str) -> str:
    """Flag and country name, as the app shows a player's country."""
    return f'<span class="nation"><img class="flag" src="../img/flags/{code.lower()}.svg" alt="" width="20" height="15">{e(d.COUNTRIES[code])}</span>'


def avatar_with_picture(name: str, size: int = 36) -> str:
    """The picture the player uploaded, else the initial. The picture stands
    alone in its round box: when it does not load, the browser shows its own
    sign there (the user, 2026-11-11)."""
    pic = d.PLAYER_PICTURES.get(name)
    if not pic:
        return avatar(name)
    return f'<img class="avatar avatar--img" src="../img/demo/{pic}" alt="" width="{size}" height="{size}">'


def when(iso: str, style: str = 'datetime') -> str:
    """A time as the server writes it (time_tag); reader_times then moves it
    to the reader's zone, as the when controller does:
    'datetime' "Sat 26 Sep, 19:30 UTC", 'short' "26 Sep"; this year's dates
    drop the year. 'full' keeps it: "Sun, 11 Oct 2026, 20:00 UTC"."""
    t = parse_iso(iso)
    year = '' if t.year == 2026 else f' {t.year}'
    text = f'{t:%a} {t.day} {t:%b}{year}, {t:%H:%M} UTC' if style == 'datetime' else f'{t.day} {t:%b}{year}'
    if style == 'full':
        text = f'{t:%a}, {t.day} {t:%b} {t.year}, {t:%H:%M} UTC'
    return f'<time datetime="{iso}">{text}</time>'


TEAM_MATCHES_PER_PAGE = 10  # TeamFormService::MATCHES_PER_PAGE


def match_change(m: dict) -> str:
    """The rating change with arrow, sign, and colour, or "not rated"."""
    return delta(0, m['change']) if m['change'] is not None else '<span class="no-value">not rated</span>'


def match_result(m: dict, for_team: str | None = None) -> str:
    """The match from the team's side: "Won 5:3 against X", "1st of 3 with X and Y".
    On a player's page it says the team they played for: "Won 5:3 for T against X"."""
    outcome = team_outcome(m)
    others = [t for t, _ in m['sides'][1:]]
    played_for = f'for {e(for_team)}' if for_team else ''
    if outcome == 'place':
        ranked = sorted(m['sides'], key=lambda x: -x[1])
        place = [t for t, _ in ranked].index(m['sides'][0][0]) + 1
        names = ', '.join(others[:-1]) + ' and ' + others[-1]
        return (f'<span class="ledger__outcome">{ORDINAL.get(place, f"{place}th")} of {len(m["sides"])}</span> '
                f'<span class="mt__against">{played_for + ", " if played_for else ""}with {e(names)}</span>')
    word = {'won': 'Won', 'drawn': 'Drawn', 'lost': 'Lost'}[outcome]
    link = 'with' if outcome == 'drawn' else 'against'
    return (f'<span class="ledger__outcome">{word}</span> <span class="num">{m["sides"][0][1]}:{m["sides"][1][1]}</span> '
            f'<span class="mt__against">{played_for + " " if played_for else ""}{link} <a href="#team">{team_name(others[0])}</a></span>')


# The line above the list says the order it shows (from the data proposal).
SORT_WORDS = {'no-desc': 'Newest entry first', 'no-asc': 'Oldest entry first',
              'played-desc': 'Most recently played first', 'played-asc': 'Earliest played first'}
SORT_MORE = {'no-desc': ', so a match entered late shows up on top, with the date it was played.',
             'no-asc': ', so a match entered late shows up at the end, with the date it was played.',
             'played-desc': '; sort by number to see what was entered last.',
             'played-asc': '; sort by number to see what was entered last.'}


# Filled by the script once a list is sorted ("Sorted: most recently played
# first."), so screen readers hear the order once (the user, 2026-10-29).
SORT_STATUS = '<p class="visually-hidden" role="status"></p>'


def sorted_matches(sort: str, matches: list[dict] | None = None) -> list[dict]:
    """By number (the entry order) or by date played, ties by number (TeamFormService)."""
    column, direction = sort.split('-')
    key = (lambda m: m['id']) if column == 'no' else (lambda m: (m['played'], m['id']))
    return sorted(d.TEAM_HISTORY if matches is None else matches, key=key, reverse=direction == 'desc')


def sort_head(column: str, label: str, cls: str, sort: str, busy: bool = False, first: str = 'desc') -> str:
    """A sortable heading is a link; the active one says its order with an
    arrow and aria-sort, and a second click turns it round. busy: the list
    in that order is on its way; a small spinner sits beside the arrow.
    first: the order of the first click, "asc" for names."""
    current, direction = sort.split('-')
    active = column == current
    target = f'{column}-{({"desc": "asc", "asc": "desc"}[direction]) if active else first}'
    arrow = icon('arrow-down' if direction == 'desc' else 'arrow-up', 'sort__icon') if active else ''
    spinner = '<span class="spinner" aria-hidden="true"></span>' if active and busy else ''
    aria = f' aria-sort="{"descending" if direction == "desc" else "ascending"}"' if active else ''
    return f'<th scope="col" class="{cls}"{aria}><a class="sort" href="?sort={target}">{label}{arrow}{spinner}</a></th>'


def match_pages(total: int, sort: str) -> str:
    """The page links under a list of matches, 10 per page, the first page
    shown (components/pagination.html.twig). One page needs none."""
    return first_page_links(total, TEAM_MATCHES_PER_PAGE, lambda p: f'?sort={sort}&amp;page={p}', 'Pages of matches')


def page_numbers(page: int, last: int, around: int) -> list:
    """The page numbers to link (None for "…"): the first, the last, and the
    current page with `around` pages on each side. A gap of one page shows
    that page, as "…" would take its room (PaginationViewData::pages())."""
    shown = sorted({1, last, *range(max(1, page - around), min(last, page + around) + 1)})
    out, before = [], 0
    for n in shown:
        if n - before == 2:
            out.append(n - 1)
        elif n - before > 2:
            out.append(None)
        out.append(n)
        before = n
    return out


def pager(page: int, last: int, status: str, label: str, href) -> str:
    """Page links below a list (components/pagination.html.twig): the line in
    words, then Previous, the numbers and Next. Two rows of numbers, one
    shown at a time: phones the first, the current and the last page, wider
    screens also the pages beside the current one (the user, 2026-12-15,
    draft 1). On phones Previous and Next are arrows; their words stay for
    screen readers."""
    def step(word: str, rel: str, target: int, off: bool) -> str:
        arrow = icon('chevron-left' if rel == 'prev' else 'chevron-right', 'pagination__arrow')
        inner = f'{arrow}<span class="pagination__word">{word}</span>' if rel == 'prev' else f'<span class="pagination__word">{word}</span>{arrow}'
        if off:
            return f'<li class="pagination__step pagination__step--off"><span class="pagination__link is-disabled" aria-disabled="true">{inner}</span></li>'
        return f'<li class="pagination__step"><a class="pagination__link" href="{href(target)}" rel="{rel}">{inner}</a></li>'

    def row(where: str, around: int) -> str:
        items = ''
        for n in page_numbers(page, last, around):
            if n is None:
                items += f'<li class="pagination__item pagination__item--{where}"><span class="pagination__gap" aria-hidden="true">…</span></li>'
            else:
                current = ' aria-current="page"' if n == page else ''
                items += f'<li class="pagination__item pagination__item--{where}"><a class="pagination__link" href="{href(n)}" aria-label="Page {n}"{current}>{n}</a></li>'
        return items

    return (f'<nav class="pagination" aria-label="{label}"><p class="pagination__status">{status}</p>'
            f'<ul class="pagination__list">{step("Previous", "prev", page - 1, page == 1)}{row("narrow", 0)}{row("wide", 1)}'
            f'{step("Next", "next", page + 1, page == last)}</ul></nav>')


def first_page_links(total: int, per_page: int, href, label: str) -> str:
    """The page links of a list of matches on its first page. One page needs none."""
    if total <= per_page:
        return ''
    return pager(1, -(-total // per_page), f'Matches 1 to {per_page} of {total}', label, href)


def team_matches_block(sort: str = 'no-desc', matches: list[dict] | None = None,
                       sorting: str | None = None) -> str:
    """Recent matches (templates/pages/team/show.html.twig, from the data
    proposal): newest entry first, or sorted by date played; 10 per page; a
    late entry is tinted and says how late. On phones the date, the change and
    the entry move under the result. Without matches, the section stays (every
    team page has the same parts) and says so; nine people chose so (the
    user, 2026-10-28). sorting: the order just tapped, before its list
    arrives; the heading and the line above the table show it at once, the
    rows stay (the user, 2026-10-29)."""
    matches = d.TEAM_HISTORY if matches is None else matches
    if not matches:
        return '''<section class="team-section" aria-labelledby="team-matches-title">
  <header class="section-head"><h2 class="section-head__title" id="team-matches-title">Recent matches</h2></header>
  <div class="team-panel"><p class="empty">No matches yet. A match shows up here as soon as its result is recorded.</p></div>
</section>'''
    rows = ''
    for m in sorted_matches(sort, matches)[:TEAM_MATCHES_PER_PAGE]:
        days = late_days(m)
        late = (f'<span class="late-tag">{icon("clock", "late-tag__icon")}Entered {days} days after the match</span>'
                if days else '')
        rows += f'''<tr data-match="{m["id"]}"{' class="is-late"' if days else ''}>
  <td class="col-no"><a href="match.html">#{m["id"]}</a></td>
  <td class="col-played">{when(m["played"])}</td>
  <th scope="row" class="mt__match">{match_result(m)}
    <span class="row-meta mt__when">{when(m["played"])}</span>
    <span class="row-meta mt__meta">{match_change(m)} · entered {when(m["entered"], "short")} by {callsign(m["by"])}</span>{late}</th>
  <td class="col-wide col-change">{match_change(m)}</td>
  <td class="col-wide col-entered">{when(m["entered"])} <span class="mt__by">by <a href="#u">{callsign(m["by"])}</a></span></td>
</tr>'''
    total = len(matches)
    pages = match_pages(total, sort)
    head, busy = sorting or sort, sorting is not None
    return f'''<section class="team-section" aria-labelledby="team-matches-title">
  <header class="section-head"><h2 class="section-head__title" id="team-matches-title">Recent matches ({total})</h2></header>
  <div class="table-wrap">
  <table class="data-table matches-table">
    <caption class="matches-table__caption"><strong>{SORT_WORDS[head]}.</strong> Numbers count up as matches are entered{SORT_MORE[head]}</caption>
    <thead><tr>{sort_head("no", "No.", "col-no", head, busy)}{sort_head("played", "Played", "col-played", head, busy)}<th scope="col">Match</th><th scope="col" class="col-wide col-change">Rating</th><th scope="col" class="col-wide col-entered">Entered</th></tr></thead>
    <tbody>{rows}</tbody>
  </table>
  </div>
  {SORT_STATUS}
  {pages}
</section>'''


def player_rating_after(pl: dict | None = None) -> dict[int, int | None]:
    """The player's rating after each of their matches, replayed in played
    order from the start rating; None where the match is not rated."""
    pl = d.PLAYER_PAGE if pl is None else pl
    rating, after = d.DEFAULT_RATING, {}
    for m in sorted((m for m in d.TEAM_HISTORY if m['id'] in pl['changes']), key=lambda m: (m['played'], m['id'])):
        change = pl['changes'][m['id']]
        if change is not None:
            rating += change
        after[m['id']] = rating if change is not None else None
    return after


def player_matches_block(sort: str = 'no-desc', pl: dict | None = None) -> str:
    """A player's recent matches, from the data proposal, built like the team
    page's list: the matches with the player in the line-up, newest entry
    first, the team they played for, and their own rating change; 10 per
    page, as on the team page (the user, 2026-10-31)."""
    pl = d.PLAYER_PAGE if pl is None else pl
    matches = [m for m in d.TEAM_HISTORY if m['id'] in pl['changes']]
    if not matches:
        # As the team page says it (the user, 2026-10-28).
        return '''<section class="team-section player-matches" aria-labelledby="player-matches-title">
  <header class="section-head"><h2 class="section-head__title" id="player-matches-title">Recent matches</h2></header>
  <div class="team-panel"><p class="empty">No matches yet. A match shows up here as soon as its result is recorded.</p></div>
</section>'''
    after = player_rating_after(pl)
    pages = match_pages(len(matches), sort)
    pages = f'\n  {pages}' if pages else ''
    rows = ''
    for m in sorted_matches(sort, matches)[:TEAM_MATCHES_PER_PAGE]:
        change = pl['changes'][m['id']]
        # The change and the rating it led to: "+12 to 1192".
        cell = (f'{delta(0, change)} <span class="rating-after">to <span class="num">{after[m["id"]]}</span></span>'
                if change is not None else '<span class="no-value">not rated</span>')
        days = late_days(m)
        late = (f'<span class="late-tag">{icon("clock", "late-tag__icon")}Entered {days} days after the match</span>'
                if days else '')
        rows += f'''<tr data-match="{m["id"]}"{' class="is-late"' if days else ''}>
  <td class="col-no"><a href="match.html">#{m["id"]}</a></td>
  <td class="col-played">{when(m["played"])}</td>
  <th scope="row" class="mt__match">{match_result(m, pl["team"])}
    <span class="row-meta mt__when">{when(m["played"])}</span>
    <span class="row-meta mt__meta">{cell} · entered {when(m["entered"], "short")} by {callsign(m["by"])}</span>{late}</th>
  <td class="col-wide col-change">{cell}</td>
  <td class="col-wide col-entered">{when(m["entered"])} <span class="mt__by">by <a href="#u">{callsign(m["by"])}</a></span></td>
</tr>'''
    return f'''<section class="team-section player-matches" aria-labelledby="player-matches-title">
  <header class="section-head"><h2 class="section-head__title" id="player-matches-title">Recent matches ({len(matches)})</h2></header>
  <p class="section-lede">Matches with {e(pl["name"])} in the line-up.</p>
  <div class="table-wrap">
  <table class="data-table matches-table">
    <caption class="matches-table__caption"><strong>{SORT_WORDS[sort]}.</strong> Numbers count up as matches are entered{SORT_MORE[sort]}</caption>
    <thead><tr>{sort_head("no", "No.", "col-no", sort)}{sort_head("played", "Played", "col-played", sort)}<th scope="col">Match</th><th scope="col" class="col-wide col-change">Their rating</th><th scope="col" class="col-wide col-entered">Entered</th></tr></thead>
    <tbody>{rows}</tbody>
  </table>
  </div>
  {SORT_STATUS}{pages}
</section>'''


def player_rating_block(pl: dict | None = None) -> str:
    """A player's rating: how it moves (docs/domain/matches.md, "Player
    rating"), then the rating line after each rated match in played order.
    No folded list of every match: "Recent matches" already shows each
    change (the user, after five players weighed in, 2026-10-25)."""
    pl = d.PLAYER_PAGE if pl is None else pl
    after = player_rating_after(pl)
    steps = []
    for m in sorted((m for m in d.TEAM_HISTORY if after.get(m['id'])), key=lambda m: (m['played'], m['id'])):
        t = parse_iso(m['played'])
        steps.append((f'{t.day} {t:%b %Y}', after[m['id']]))
    return f'''<section class="team-section player-rating" aria-labelledby="player-rating-title">
  <header class="section-head"><h2 class="section-head__title" id="player-rating-title">Rating</h2></header>
  <p class="section-lede">A player’s rating moves only in rated matches with them in the line-up, against the other side’s average player rating. It starts at {d.DEFAULT_RATING}, like a team’s.</p>
  <div class="team-panel team-rating">
    {rating_line_block(d.DEFAULT_RATING, steps, "rline-player", line_tips(d.TEAM_HISTORY, lambda m: pl['changes'].get(m['id']), lambda m: after[m['id']], pl['team'])) if steps else
     f'<p class="empty">No rated match yet: {e(pl["name"])} stands at the start rating of {d.DEFAULT_RATING}.</p>'}
  </div>
</section>'''


def ledger_result(m: dict) -> str:
    """The match from the team's side as the ledger says it
    (components/team_match.html.twig outcome): "Won 5:3 against X"."""
    others = [f'<a href="#team">{team_name(t)}</a>' for t, _ in m['sides'][1:]]
    outcome = team_outcome(m)
    if outcome == 'place':
        ranked = sorted(m['sides'], key=lambda x: -x[1])
        place = [t for t, _ in ranked].index(m['sides'][0][0]) + 1
        return bold_outcome(f'{ORDINAL.get(place, f"{place}th")} of {len(m["sides"])} with {", ".join(others[:-1])} and {others[-1]}')
    word = {'won': 'Won', 'drawn': 'Drawn', 'lost': 'Lost'}[outcome]
    return bold_outcome(f'{word} {m["sides"][0][1]}:{m["sides"][1][1]} {"with" if outcome == "drawn" else "against"} {others[0]}')


# The rows per page of the folded ledger the reader can choose; any other
# value in the address gives the default, so a page never holds more than
# 100 (the user, 2026-11-05, as the Symfony review advised).
LEDGER_ROWS = (20, 50, 100)
LEDGER_ROWS_DEFAULT = 100
# Until the list loads again it says nothing; then what shows, in words.
LEDGER_STATUS = '<p class="visually-hidden" role="status"></p>'


def ledger_choice(chosen: int) -> str:
    """"Rows per page" above the ledger: a GET form outside the list it
    reloads, so the focus stays on it; without JavaScript a button sends it."""
    options = ''.join(f'<option{" selected" if n == chosen else ""}>{n}</option>' for n in LEDGER_ROWS)
    return (f'<form class="ledger-size" method="get" action="#team-ledger">'
            f'<label class="ledger-size__label" for="ledger-rows">Rows per page</label>'
            f'<select class="select ledger-size__select" id="ledger-rows" name="ledger_rows" autocomplete="off">{options}</select>'
            f'<noscript><button class="btn btn--secondary" type="submit">Show</button></noscript></form>')


def team_rating_block(team: str | None = None, start: int | None = None,
                      steps: list[tuple[str, int]] | None = None, matches: list[dict] | None = None,
                      rows_chosen: int | None = None) -> str:
    """Rating as the website shows it on the team page: the rating line of
    "Your team", then every match folded under it, most recently played
    first, a late entry marked (components/team_ledger.html.twig). Another
    team passes its name, start rating, line, and matches. Above 20 matches
    the reader chooses the rows per page, 100 by default; a choice or page
    link loads only the list (the user, 2026-11-05). rows_chosen: the
    choice in the address, which opens the fold, even without JavaScript."""
    y = d.YOUR_TEAM
    team = y['team'] if team is None else team
    start = y['start'] if start is None else start
    steps = y['history'] if steps is None else steps
    matches = d.TEAM_HISTORY if matches is None else matches
    if not steps and all(m['change'] is None for m in matches):
        # No rated match yet: where the team starts, and no empty fold (the
        # user, 2026-10-28).
        return f'''<section class="team-section" aria-labelledby="team-rating-title">
  <header class="section-head"><h2 class="section-head__title" id="team-rating-title">Rating</h2></header>
  <div class="team-panel team-rating"><p class="empty">{team_name(team)} stands at the start rating of {start} until its first official two-team match.</p></div>
</section>'''
    chosen = rows_chosen if rows_chosen in LEDGER_ROWS else LEDGER_ROWS_DEFAULT
    rows = ''
    for m in sorted(matches, key=lambda m: (m['played'], m['id']), reverse=True)[:chosen]:
        days = late_days(m)
        late = f'<span class="ledger__late">Entered {days} days after the match</span>' if days else ''
        if m['change'] is None:
            numbers = '<td class="ledger__change"><span class="ledger__none">Not rated</span></td><td class="ledger__after"></td>'
        else:
            direction = 'up' if m['change'] > 0 else 'down' if m['change'] < 0 else 'zero'
            numbers = (f'<td class="ledger__change"><span class="rating-cell rating-cell--{direction}">{delta(m["after"] - m["change"], m["after"])}</span></td>'
                       f'<td class="ledger__after num">{m["after"]}</td>')
        rows += (f'<tr><td class="ledger__date"><a href="match.html">{when(m["played"])}</a></td>'
                 f'<th scope="row" class="ledger__match">{ledger_result(m)}<a class="ledger__when" href="match.html">{when(m["played"])}</a>{late}</th>'
                 f'{numbers}</tr>')
    table = f'''<table class="ledger">
        <caption class="ledger__caption">Every match of {e(team)}, most recently played first</caption>
        <thead><tr><th scope="col" class="ledger__date">Played</th><th scope="col">Match</th>
          <th scope="col" class="ledger__change">Change</th><th scope="col" class="ledger__after">Rating after</th></tr></thead>
        <tbody>{rows}</tbody>
      </table>'''
    if len(matches) > LEDGER_ROWS[0]:
        # The list a choice or a page link loads again (a frame in the app).
        pages = first_page_links(len(matches), chosen, lambda p: f'?ledger_rows={chosen}&amp;ledger_page={p}#team-ledger',
                                 'Pages of the rating changes')
        table = f'''{ledger_choice(chosen)}
      {LEDGER_STATUS}
      <div class="team-ledger" id="team-ledger">
      {table}{f"""
      {pages}""" if pages else ""}
      </div>'''
    return f'''<section class="team-section" aria-labelledby="team-rating-title">
  <header class="section-head"><h2 class="section-head__title" id="team-rating-title">Rating</h2></header>
  <div class="team-panel team-rating">
    {rating_line_block(start, steps, "rline-team", line_tips(matches, lambda m: m['change'], lambda m: m['after']))}
    <details class="team-rating__details"{" open" if rows_chosen else ""}>
      <summary>Every match with its rating change ({len(matches)})</summary>
      {table}
    </details>
  </div>
</section>'''


def team_opponents(matches: list[dict] | None = None) -> tuple[list[dict], dict]:
    """The record against each opponent over the official two-team matches,
    most matches first, then by name (TeamFormService::opponents())."""
    by_team: dict[str, dict] = {}
    for m in sorted(d.TEAM_HISTORY if matches is None else matches, key=lambda m: (m['played'], m['id']), reverse=True):
        if len(m['sides']) != 2 or m['change'] is None:
            continue
        name = m['sides'][1][0]
        entry = by_team.setdefault(name, {'name': name, 'won': 0, 'drawn': 0, 'lost': 0, 'change': 0, 'last': m})
        entry[team_outcome(m)] += 1
        entry['change'] += m['change']
    records = sorted(by_team.values(), key=lambda r: (-(r['won'] + r['drawn'] + r['lost']), r['name'].lower()))
    totals = {k: sum(r[k] for r in records) for k in ('won', 'drawn', 'lost', 'change')}
    return records, totals


def opponents_block(team: str | None = None, matches: list[dict] | None = None) -> str:
    """Record against each opponent as the website shows it; on phones the
    Matches and Last columns go."""
    team = d.YOUR_TEAM['team'] if team is None else team
    records, totals = team_opponents(matches)

    def numbers(r: dict) -> str:
        direction = 'up' if r['change'] > 0 else 'down' if r['change'] < 0 else 'zero'
        return (f'<td class="team-opponents__num num">{r["won"]}</td><td class="team-opponents__num num">{r["drawn"]}</td>'
                f'<td class="team-opponents__num num">{r["lost"]}</td>'
                f'<td class="team-opponents__num team-opponents__wide num">{r["won"] + r["drawn"] + r["lost"]}</td>'
                f'<td class="team-opponents__num"><span class="rating-cell rating-cell--{direction}">{delta(0, r["change"])}</span></td>')

    rows = ''
    for r in records:
        last = r['last']
        result = f'{team_outcome(last)} {last["sides"][0][1]}:{last["sides"][1][1]}'
        rows += (f'<tr><th scope="row"><a href="#team">{team_name(r["name"])}</a></th>{numbers(r)}'
                 f'<td class="team-opponents__wide"><a href="match.html">{when(last["played"], "short")}</a> {result}</td></tr>')
    return f'''<section class="team-section" aria-labelledby="team-opponents-title">
  <header class="section-head"><h2 class="section-head__title" id="team-opponents-title">Record against each opponent</h2></header>
  <p class="team-opponents__lede">Official two-team matches, the same as in the statistics.</p>
  <div class="table-wrap team-opponents__box">
  <table class="data-table team-opponents">
    <caption class="visually-hidden">Record of {e(team)} against each opponent, official two-team matches</caption>
    <thead><tr><th scope="col">Opponent</th><th scope="col" class="team-opponents__num"><abbr title="Won">W</abbr></th>
      <th scope="col" class="team-opponents__num"><abbr title="Drawn">D</abbr></th><th scope="col" class="team-opponents__num"><abbr title="Lost">L</abbr></th>
      <th scope="col" class="team-opponents__num team-opponents__wide">Matches</th><th scope="col" class="team-opponents__num">Change</th>
      <th scope="col" class="team-opponents__wide">Last</th></tr></thead>
    <tbody>{rows}</tbody>
    <tfoot><tr><th scope="row">{len(records)} opponents</th>{numbers(totals)}<td class="team-opponents__wide"></td></tr></tfoot>
  </table>
  </div>
</section>'''


def player_team(name: str) -> str | None:
    """The team a player of the demo is on, as the player list shows it."""
    return next((p[1] for p in d.PLAYERS if p[0] == name), None)


def on_team(player: str) -> str:
    """"on Leffler-Stark" on a line of its own under the invited player's
    name when they are on a team; nothing for a player without one."""
    team = player_team(player)
    return f'<span class="person__also">on {team_name(team)}</span>' if team else ''


def invitations_block(revoke: bool = False, invitations: list | None = None, team: str | None = None,
                      can_invite: bool = True, failed: bool = False) -> str:
    """The pending invitations (_invitations.html.twig): who, invited by whom
    and when, and when it expires; the captain and admins may revoke. With
    none, a sentence says so and, to those who may invite, where to do it
    (all nine players and admins chose so; the user, 2026-10-28). Failed:
    the heading stays and the quiet line of the other failed parts stands in
    the panel (the user, 2026-10-29). Anyone may be invited, so a player on
    another team has that team first in the line (the user, 2026-10-31)."""
    invitations = d.TEAM_INVITATIONS if invitations is None else invitations
    if failed:
        return '''<section aria-labelledby="team-invitations-title">
    <header class="section-head"><h2 class="section-head__title" id="team-invitations-title">Pending invitations</h2></header>
    <div class="team-panel"><p class="failed-line">Could not load the invitations. <button class="btn btn--secondary btn--small" type="button" aria-label="Try again: the invitations">Try again</button></p></div>
  </section>'''
    if not invitations:
        way = (' To invite a player, open their page under <a href="players.html">Players</a>'
               ' and choose “Invite to team”.') if can_invite else ''
        return f'''<section aria-labelledby="team-invitations-title">
    <header class="section-head"><h2 class="section-head__title" id="team-invitations-title">Pending invitations</h2></header>
    <div class="team-panel"><p class="empty">No pending invitations.{way}</p></div>
  </section>'''
    def button(player: str) -> str:
        return (f'<form method="post" action="#revoke">'
                + submit_button('Revoke', 'Revoking…', 'secondary', cls='btn--small',
                                attrs=f' aria-label="Revoke the invitation to {e(player)}"')
                + send_lines('Revoking…', fields=False) + '</form>') if revoke else ''
    items = ''.join(f'''<li class="person person--invitation" data-player="{e(player)}">{avatar(player)}<span class="person__text">
  <span class="person__name"><a href="#u">{e(player)}</a></span>
  {on_team(player)}<span class="person__also">invited by <span class="nobr">{callsign(inviter)}</span> {ago(sent)}; expires {ago(expires)}</span></span>{button(player)}
</li>''' for player, inviter, sent, expires in invitations)
    return f'''<section aria-labelledby="team-invitations-title">
    <header class="section-head"><h2 class="section-head__title" id="team-invitations-title">Pending invitations</h2></header>
    <div class="team-panel"><ul class="people invitations" aria-label="Pending invitations to {e(team or d.YOUR_TEAM["team"])}">{items}</ul></div>
  </section>'''


def roster_block(viewer: str | None, roster: list | None = None,
                 captain: str | None = None, team: str | None = None) -> str:
    """The roster (templates/pages/team/show.html.twig), captain first: the
    captain tagged, the viewer's own row marked "You"; on phones country and
    last seen move under the name. No Remove here: members are removed under
    Edit only, so a stray tap removes nobody (the user, 2026-10-28)."""
    captain = d.TEAM_PAGE['captain'] if captain is None else captain
    roster = d.TEAM_ROSTER if roster is None else roster
    team = d.YOUR_TEAM['team'] if team is None else team
    rows = ''
    for name, code, rating, login in roster:
        cap = '<span class="tag tag--captain">Captain</span>' if name == captain else ''
        you = '<span class="you-tag">You</span>' if name == viewer else ''
        seen = ago(login) if login else '<span class="no-value">never</span>'
        row_cls = ' class="is-you"' if name == viewer else ''
        rows += f'''<tr data-player="{e(name)}"{row_cls}>
  <th scope="row" class="col-player"><span class="player-cell">{avatar_with_picture(name)}<span class="player-cell__text"><span><a class="player-cell__name" href="#u">{callsign(name)}</a>{cap}{you}</span><span class="row-meta">{nation(code)} · {seen}</span></span></span></th>
  <td class="col-wide">{nation(code)}</td>
  <td class="col-rating">{rating_with_rank(rating)}</td>
  <td class="col-wide col-date">{seen}</td>
</tr>'''
    return f'''<section class="team-roster" aria-labelledby="team-roster-title">
  <header class="section-head"><h2 class="section-head__title" id="team-roster-title">Roster ({len(roster)})</h2></header>
  <div class="table-wrap">
  <table class="data-table roster">
    <caption class="visually-hidden">Members of {e(team)}, captain first</caption>
    <thead><tr><th scope="col" class="col-player">Callsign</th><th scope="col" class="col-wide">Country</th><th scope="col" class="col-rating">Rating</th><th scope="col" class="col-wide">Last seen</th></tr></thead>
    <tbody>{rows}</tbody>
  </table>
  </div>
</section>'''


# Who sees what on the team page (TeamController::actions(), TeamVoter): the
# header persona, the head actions, the invitations (and Revoke), whose row
# says "You". Removing members is under Edit.
TEAM_VIEWERS = {
    'member': {'persona': 'player', 'actions': [('secondary', 'Leave team', '#leave'), ('primary', 'Message the team', 'message-compose.html')],
               'invitations': True, 'manage': False},
    'visitor': {'persona': None, 'actions': [], 'invitations': False, 'manage': False},
    # A player invited to the team, who is not on it (the user, 2026-11-06).
    'invited': {'persona': 'blinkfast', 'actions': [], 'invitations': False, 'manage': False},
    'invited-on-team': {'persona': 'Løkke', 'actions': [], 'invitations': False, 'manage': False},
    'captain': {'persona': 'candido.herzog', 'actions': [('primary', 'Edit', 'team-edit.html'), ('secondary', 'Message the team', 'message-compose.html'),
                                                          ('danger', 'Deactivate', 'team-deactivate.html')],
                'invitations': True, 'manage': True},
    # An admin outside the team: the captain's actions; the team only takes
    # invitations, so no "Join team".
    'admin': {'persona': 'admin', 'actions': [('primary', 'Edit', 'team-edit.html'), ('secondary', 'Message the team', 'message-compose.html'),
                                              ('danger', 'Deactivate', 'team-deactivate.html')],
              'invitations': True, 'manage': True},
}


def members_block(roster: list | None = None, captain: str | None = None) -> str:
    """Members under Edit, below the form: each with Remove, which opens the
    website's confirmation page; the captain cannot be removed. Removing lives
    here only, so it takes intent (the user, 2026-10-28)."""
    captain = d.TEAM_PAGE['captain'] if captain is None else captain
    roster = d.TEAM_ROSTER if roster is None else roster
    items = ''
    for name, code, _rating, login in roster:
        seen = ago(login) if login else 'never'
        action = ('<span class="tag tag--captain">Captain</span>' if name == captain else
                  f'<a class="btn btn--secondary btn--small" href="#remove" aria-label="Remove {e(name)} from team">Remove from team</a>')
        items += (f'<li class="person" data-player="{e(name)}">{avatar_with_picture(name)}<span class="person__text">'
                  f'<span class="person__name"><a href="#u">{e(name)}</a></span>'
                  f'<span class="person__also">{e(d.COUNTRIES[code])} · last seen {seen}</span></span>{action}</li>')
    return f'''<section class="form-section members" aria-labelledby="members-title">
  <h2 class="form-section__legend" id="members-title">Members ({len(roster)})</h2>
  <p class="members__note">Removing a member asks you to confirm on the next page.</p>
  <ul class="people">{items}</ul>
</section>'''


def page_team(s, *, filename: str = 'team.html', viewer: str = 'member', sort: str = 'no-desc',
              removed: str | None = None, sorting: str | None = None, actions_failed: bool = False,
              invitations_failed: bool = False, roster: list | None = None,
              form: dict | None = None, rows_chosen: int | None = None, invitation: str | None = None):
    """The team page (templates/pages/team/show.html.twig): head, About the
    team, Statistics with the record pie, pending invitations, the roster,
    recent matches, the rating, and the record against each opponent.
    Seen by the member "player", by a visitor who is not logged in (no
    actions, no invitations, nobody marked "You": the website's lazy frames
    load only for logged-in viewers), by the captain (Edit, Deactivate,
    Remove, Revoke), or by an admin outside the team (the same, no "You").
    removed: the captain is back after removing that member (under Edit,
    then the confirmation page); a notice says it is done, that the player
    was told in the captain's name, and how to undo it (the user, 2026-10-28).
    actions_failed: the head buttons could not load; the quiet line of the
    failed boxes stands in their place, so a missing Edit never reads as
    lost rights (all nine chose it, the user, 2026-10-29). invitations_failed:
    the pending invitations could not load (the same line, 2026-10-29).
    roster: other members than Treutel-Olson's eight. form: the team's
    numbers and matches in place of "Your team" (team-many-rated);
    rows_chosen: the ledger's rows per page from the address."""
    y, t, v = form or d.YOUR_TEAM, d.TEAM_PAGE, TEAM_VIEWERS[viewer]
    members = len(roster) if roster else t['members']
    roster = [r for r in (roster or d.TEAM_ROSTER) if r[0] != removed]
    members = len(roster) if removed else members
    notice = (f'\n<div class="alert alert--success" role="status">{icon("circle-check", "alert__icon")}<div class="alert__body">'
              f'<p class="alert__title">{e(removed)} was removed from {team_name(y["team"])}</p>'
              f'<p>We sent {player_link(removed)} a <a href="message.html">private message</a> in your name. '
              'Removed by mistake? Invite them again.</p></div></div>') if removed else ''

    actions = ('<div class="page-head__actions">'
               + ''.join(f'<a class="btn btn--{kind}" href="{href}">{label}</a>' for kind, label, href in v['actions'])
               + '</div>') if v['actions'] else ''
    if actions_failed:
        actions = ('<div class="page-head__actions"><p class="failed-line">Could not load what you can do here. '
                   '<button class="btn btn--secondary btn--small" type="button" aria-label="Try again: what you can do here">Try again</button></p></div>')
    ranked = sum(1 for x in teams() if x[4])
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="teams.html">Teams</a></li><li><span aria-current="page">{e(y["team"])}</span></li></ol></nav>
<header class="page-head team-head">
  <div class="team-head__id">
    <img class="team-head__avatar" src="../img/demo/treutel-olson.png" alt="" width="64" height="64">
    <div><h1 class="page-head__title">{e(y["team"])}</h1>
      <p class="team-head__meta">{large_rating(y["rating"])} <span>· rank {y["rank"]} of {ranked}</span> <span>· {members} members</span></p></div>
  </div>
  {actions}
</header>{notice}{invitation_notice(v["persona"], invitation) if invitation else ""}
<div class="team-cols">
  <section aria-labelledby="team-about-title">
    <header class="section-head"><h2 class="section-head__title" id="team-about-title">About the team</h2></header>
    <div class="team-panel">
      <dl class="datalist">
        <div class="datalist__item"><dt>Captain</dt><dd><span class="player-cell">{avatar_with_picture(t["captain"])}<a href="#u">{e(t["captain"])}</a></span></dd></div>
        <div class="datalist__item"><dt>Founded</dt><dd>{date_tag(t["founded"])}</dd></div>
        <div class="datalist__item"><dt>Members</dt><dd>{members}</dd></div>
        <div class="datalist__item"><dt>Joining</dt><dd>{e(t["joining"])}</dd></div>
        <div class="datalist__item"><dt>Rating</dt><dd>{rating_with_rank(y["rating"])} <span class="muted">rank {y["rank"]} of {ranked}</span></dd></div>
        <div class="datalist__item"><dt>Activity</dt><dd><span class="num">{t["activity"]:.2f}</span> <span class="muted">match minutes in the last 45 days, divided by 15</span></dd></div>
        <div class="datalist__item"><dt>Last match</dt><dd><time datetime="{t["last_match"][1]}">{t["last_match"][0]}</time> <span class="ago">{ago(t["last_match"][1])}</span></dd></div>
      </dl>
      <div class="user-content description">{t["description"]}</div>
    </div>
  </section>
  <div class="team-side">
  <section aria-labelledby="team-stats-title">
    <header class="section-head"><h2 class="section-head__title" id="team-stats-title">Statistics</h2></header>
    <div class="team-stats">{record_block(y["won"], y["drawn"], y["lost"], y.get("not_counted", t["not_counted"]))}</div>
  </section>
  {invitations_block(revoke=v["manage"], failed=invitations_failed) if v["invitations"] else ""}
  </div>
</div>
{roster_block(v["persona"], roster=roster)}
{team_matches_block(sort, matches=y.get("matches"), sorting=sorting)}
{team_rating_block(y["team"], y["start"], y["history"], y.get("matches"), rows_chosen=rows_chosen)}
{opponents_block(y["team"], y.get("matches"))}'''
    return page(s, filename, y['team'], body, active='teams', persona=v['persona'])


def page_team_new(s):
    """A team founded three days ago, before its first match, seen by its
    captain: the team page's sections as they are without matches. Ranked
    from its founding, at the start rating (the user, 2026-12-11): among the
    list's active teams and itself, which the demo's list leaves out."""
    n, v = d.NEW_TEAM, TEAM_VIEWERS['captain']
    team = n['team']
    active = [t[1] for _, t in ranked_teams()]
    rank = f'rank {1 + sum(1 for rating in active if rating > n["start"])} of {len(active) + 1}'
    actions = ('<div class="page-head__actions">'
               + ''.join(f'<a class="btn btn--{kind}" href="{href}">{label}</a>' for kind, label, href in v['actions'])
               + '</div>')
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="teams.html">Teams</a></li><li><span aria-current="page">{e(team)}</span></li></ol></nav>
<header class="page-head team-head">
  <div class="team-head__id">
    <span class="team-avatar team-avatar--large" aria-hidden="true">{e(team_initials(team))}</span>
    <div><h1 class="page-head__title">{e(team)}</h1>
      <p class="team-head__meta">{large_rating(n["start"])} <span>· {rank}</span> <span>· {members_label(len(d.NEW_TEAM_ROSTER))}</span></p></div>
  </div>
  {actions}
</header>
<div class="team-cols">
  <section aria-labelledby="team-about-title">
    <header class="section-head"><h2 class="section-head__title" id="team-about-title">About the team</h2></header>
    <div class="team-panel">
      <dl class="datalist">
        <div class="datalist__item"><dt>Captain</dt><dd><span class="player-cell">{avatar_with_picture(n["captain"])}<a href="#u">{e(n["captain"])}</a></span></dd></div>
        <div class="datalist__item"><dt>Founded</dt><dd>{date_tag(n["founded"])}</dd></div>
        <div class="datalist__item"><dt>Members</dt><dd>{len(d.NEW_TEAM_ROSTER)}</dd></div>
        <div class="datalist__item"><dt>Joining</dt><dd>{e(n["joining"])}</dd></div>
        <div class="datalist__item"><dt>Rating</dt><dd>{rating_with_rank(n["start"])} <span class="muted">{rank}</span></dd></div>
        <div class="datalist__item"><dt>Activity</dt><dd><span class="num">0.00</span> <span class="muted">match minutes in the last 45 days, divided by 15</span></dd></div>
        <div class="datalist__item"><dt>Last match</dt><dd><span class="no-value">none yet</span></dd></div>
      </dl>
    </div>
  </section>
  <div class="team-side">
  <section aria-labelledby="team-stats-title">
    <header class="section-head"><h2 class="section-head__title" id="team-stats-title">Statistics</h2></header>
    <div class="team-stats">{record_block(0, 0, 0)}</div>
  </section>
  {invitations_block(revoke=True, invitations=[], team=team)}
  </div>
</div>
{roster_block(n["captain"], roster=d.NEW_TEAM_ROSTER, captain=n["captain"], team=team)}
{team_matches_block(matches=[])}
{team_rating_block(team, n["start"], [], [])}
{opponents_block(team, [])}'''
    return page(s, 'team-new.html', team, body, active='teams', persona=n['captain'])


def page_team_edit(s, *, filename: str = 'team-edit.html', error: bool = False, empty: bool = False,
                   preview_failed: bool = False):
    """Editing the team as its captain, as the data proposal draws it: Team,
    Joining, Picture, and Description with a preview rendered by the code
    that saves it, updated as the captain writes and shown only with
    JavaScript; no logo link; pictures stay on this site. With error, the
    name another team has: a summary on top, the message at the field. With
    empty, no description: the preview says the team page shows none. With
    preview_failed, the quiet line of the other failed parts instead of the
    preview and no promise about Save; the next pause in typing loads it
    again (the user, 2026-10-29)."""
    t, y = d.TEAM_PAGE, d.YOUR_TEAM
    name = 'Leffler-Stark' if error else y['team']
    summary = field_error_summary([('name', f'Name: “{name}” is already a team. Choose another name.')]) if error else ''
    name_error = (f'<p class="field__error" id="name-error">{icon("circle-alert", "field__error-icon")}'
                  f'“{e(name)}” is already a team. Choose another name.</p>') if error else ''
    preview = ('<p class="empty">Empty, so the team page shows no description.</p>' if empty else
               f'{t["description"]}<p class="preview-blocked">{icon("triangle-alert", "preview-blocked__icon")}<span><strong>Picture not shown:</strong> “Our crest” from i.imgur.example. Pictures are removed when you save; upload the team picture above instead.</span></p>')
    body = ('<div class="preview__body"><p class="failed-line">Could not load the preview. '
            '<button class="btn btn--secondary btn--small" type="button">Try again</button></p></div>'
            if preview_failed else f'<div class="preview__body user-content description">{preview}</div>')
    captain = t['captain']
    owners = ''.join(f'<option{" selected" if name == captain else ""}>{e(name)}</option>'
                     for name in sorted((r[0] for r in d.TEAM_ROSTER), key=str.lower))
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="teams.html">Teams</a></li><li><a href="team-captain.html">{e(y["team"])}</a></li><li><span aria-current="page">Edit</span></li></ol></nav>
<header class="page-head"><h1 class="page-head__title">Edit {e(y["team"])}</h1></header>
<form class="form team-form" action="#" novalidate>
  {summary}
  <fieldset class="form-section">
    <legend class="form-section__legend">Team</legend>
    <div class="field{" has-error" if error else ""}"><label class="field__label" for="name">Name</label>
      <input class="input" id="name" maxlength="50" required value="{e(name)}"{' aria-invalid="true" aria-describedby="name-error name-hint"' if error else ' aria-describedby="name-hint"'}>{name_error}
      <p class="field__hint" id="name-hint">Up to 50 characters. It appears in the table and in every result.</p></div>
    <div class="field" id="captain-field"><label class="field__label" for="captain">Captain</label>
      <select class="select" id="captain" required aria-describedby="captain-hint">{owners}</select>
      <p class="field__hint" id="captain-hint">Only members can be captain. The previous captain stays on the team as a member; everyone involved gets a message.</p></div>
  </fieldset>
  <fieldset class="form-section">
    <legend class="form-section__legend">Joining</legend>
    <div class="choice-cards">
      <label class="choice-card"><input type="radio" name="joining"><span class="choice-card__title">Public</span><span class="choice-card__text">Any player without a team can join right away.</span></label>
      <label class="choice-card"><input type="radio" name="joining" checked><span class="choice-card__title">Invite only</span><span class="choice-card__text">Players join when you invite them. Invitations expire after {d.INVITATION_DAYS} days.</span></label>
    </div>
  </fieldset>
  <fieldset class="form-section">
    <legend class="form-section__legend">Picture</legend>
    <div class="picture-field"><img class="picture-field__image" src="../img/demo/treutel-olson.png" alt="" width="64" height="64"><p class="field__hint">The current picture. Without one, the team’s initials stand in.</p></div>
    <div class="field"><label class="field__label" for="avatar">Replace the picture <span class="field__optional">optional</span></label>
      <input class="input" id="avatar" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="avatar-hint">
      <p class="field__hint" id="avatar-hint">JPEG, PNG or WEBP, up to 2 MB. Square pictures fit best. Pictures are kept on this site, never loaded from another one.</p></div>
    <label class="check"><input type="checkbox" name="removeAvatar"> Remove the current picture</label>
  </fieldset>
  <fieldset class="form-section form-section--split">
    <legend class="form-section__legend">Description</legend>
    <div class="desc-split">
    <div class="field"><label class="field__label" for="description">About the team <span class="field__optional">optional</span></label>
      <textarea class="input input--area" id="description" name="rawDescription" rows="12" maxlength="5000" aria-describedby="desc-hint">{"" if empty else e(t["raw_description"])}</textarea>
      <p class="field__hint" id="desc-hint">Up to 5,000 characters. Markdown works: **bold**, *italic*, lists, # headings, &gt; quotes, links.</p></div>
    <section class="preview" aria-labelledby="preview-title" hidden>
      <h2 class="preview__title" id="preview-title">Preview</h2>
      <p class="preview__note">As the team page will show it, updated as you write. Nothing is saved until you press Save.</p>
      {body}
    </section>
    </div>
  </fieldset>
  <div class="form-actions">
    {submit_button('Save', 'Saving…')}
    <a class="btn btn--quiet" href="team-captain.html">Cancel</a>
  </div>
  {send_lines('Saving…')}
</form>
{members_block()}'''
    return page(s, filename, f'Edit {y["team"]}', body, active='teams', persona=captain)


def page_team_edit_error(s):
    return page_team_edit(s, filename='team-edit-error.html', error=True)


def page_team_edit_empty(s):
    return page_team_edit(s, filename='team-edit-empty.html', empty=True)


def page_team_edit_preview_failed(s):
    return page_team_edit(s, filename='team-edit-preview-failed.html', preview_failed=True)


def page_team_deactivate(s, *, state: str | None = None, filename: str = 'team-deactivate.html'):
    """Deactivating the team as its captain: the website's table of the team
    (Name, Rating, Members) above the proposal's consequences. No list of
    inactive teams yet; the page stays readable (team-deactivated)."""
    y, t = d.YOUR_TEAM, d.TEAM_PAGE
    team, captain = y['team'], t['captain']
    rating = next(r for n, r, *_ in d.TEAMS if n == team)
    members = [r[0] for r in d.TEAM_ROSTER]
    invited = d.TEAM_INVITATIONS[0][0]
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="teams.html">Teams</a></li><li><a href="team-captain.html">{e(team)}</a></li><li><span aria-current="page">Deactivate</span></li></ol></nav>
<header class="page-head"><h1 class="page-head__title">Deactivate {e(team)}?</h1></header>
<div class="deactivate">
<div class="table-wrap">
<table class="data-table">
  <caption class="visually-hidden">The team you are about to deactivate</caption>
  <thead><tr><th scope="col">Name</th><th scope="col" class="col-num">Rating</th><th scope="col" class="col-num">Members</th></tr></thead>
  <tbody><tr><th scope="row">{e(team)}</th><td class="col-num">{rating_with_rank(rating)}</td><td class="col-num">{len(members)}</td></tr></tbody>
</table>
</div>
<section class="widget confirm" aria-labelledby="what">
  <h2 class="widget__title" id="what">What happens</h2>
  <ul class="confirm__list">
    <li>All {len(members)} members leave the team: {", ".join(player_link(m) for m in members)}. Each can join or found another team.</li>
    <li>{e(captain)} is no longer captain.</li>
    <li>The team disappears from the team list.</li>
    <li>Its {len(d.TEAM_HISTORY)} matches stay in the history, and every rating stays as it is.</li>
    <li>The pending invitation to {player_link(invited)} can no longer be accepted.</li>
    <li>Only an admin can reactivate it, with a new captain.</li>
  </ul>
  <p class="confirm__why">A team with matches is deactivated, not deleted, so that results and ratings stay correct. Its page stays readable for everyone.</p>
  <form action="#" method="post">
    <div class="form-actions">
      {submit_button(f'Deactivate {e(team)}', 'Deactivating…', 'danger', cls='btn--wrap', state=state)}
      <a class="btn btn--quiet" href="team-captain.html">Cancel</a>
    </div>
    {send_lines('Deactivating…', state, fields=False)}
  </form>
</section>
</div>'''
    return page(s, filename, f'Deactivate {team}?', body, active='teams', persona=captain)


def page_team_deactivate_sending(s):
    return page_team_deactivate(s, state='sending', filename='team-deactivate-sending.html')


def page_team_deactivate_waiting(s):
    return page_team_deactivate(s, state='waiting', filename='team-deactivate-waiting.html')


def page_team_deactivate_no_answer(s):
    return page_team_deactivate(s, state='no-answer', filename='team-deactivate-no-answer.html')


def page_team_deactivated(s):
    """The page of a deactivated team, readable for everyone, as the data
    proposal draws it, seen by an admin: the team page's sections without
    members, a notice of what stays, and Reactivate. No "Inactive" level in
    the breadcrumb (the user, 2026-10-25)."""
    n, matches = d.NIGHT_SHIFT, d.NIGHT_SHIFT_HISTORY
    team = n['team']
    by_played = sorted(matches, key=lambda m: (m['played'], m['id']))
    last = by_played[-1]
    won, drawn, lost = (sum(1 for m in matches if team_outcome(m) == o) for o in ('won', 'drawn', 'lost'))
    steps = [(f'{parse_iso(m["played"]).day} {parse_iso(m["played"]):%b %Y}', m['after']) for m in by_played if m['change'] is not None]
    deactivated = '<span class="tag tag--quiet">Deactivated</span>'
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="teams.html">Teams</a></li><li><span aria-current="page">{e(team)}</span></li></ol></nav>
<header class="page-head team-head">
  <div class="team-head__id">
    <span class="team-avatar team-avatar--large" aria-hidden="true">{e(team_initials(team))}</span>
    <div><h1 class="page-head__title">{e(team)}</h1>
      <p class="team-head__meta">{deactivated} {large_rating(last["after"])} <span>· not ranked</span></p></div>
  </div>
  <div class="page-head__actions"><a class="btn btn--primary" href="team-reactivate.html">Reactivate</a></div>
</header>
<div class="alert alert--info">{icon("info", "alert__icon")}<div class="alert__body"><p class="alert__title">This team is deactivated</p><p>Its {len(matches)} matches stay in the history and in other teams’ ratings. It is not ranked and has no members. <a href="#contact">An admin</a> can reactivate it with a new captain.</p></div></div>
<div class="team-cols">
  <section aria-labelledby="team-about-title">
    <header class="section-head"><h2 class="section-head__title" id="team-about-title">About the team</h2></header>
    <div class="team-panel">
      <dl class="datalist">
        <div class="datalist__item"><dt>Status</dt><dd>{deactivated} on <time datetime="{n["deactivated"][1]}">{n["deactivated"][0]}</time>, by <a href="#u">{e(n["by"])}</a>, its captain then</dd></div>
        <div class="datalist__item"><dt>Founded</dt><dd>{date_tag(n["founded"])}</dd></div>
        <div class="datalist__item"><dt>Members</dt><dd><span class="no-value">none</span>: deactivating removed all {n["members_before"]}</dd></div>
        <div class="datalist__item"><dt>Last rating</dt><dd>{rating_with_rank(last["after"])} <span class="muted">not ranked while deactivated</span></dd></div>
        <div class="datalist__item"><dt>Last match</dt><dd>{when(last["played"], "short")} <span class="ago">{ago(last["played"])}</span></dd></div>
      </dl>
    </div>
  </section>
  <div class="team-side">
  <section aria-labelledby="team-stats-title">
    <header class="section-head"><h2 class="section-head__title" id="team-stats-title">Statistics</h2></header>
    <div class="team-stats">{record_block(won, drawn, lost)}</div>
  </section>
  </div>
</div>
<section class="team-roster" aria-labelledby="team-roster-title">
  <header class="section-head"><h2 class="section-head__title" id="team-roster-title">Roster</h2></header>
  <div class="team-panel"><p class="empty">No members. Deactivating a team removes everyone from it, the captain too; they can join or found other teams.</p></div>
</section>
{team_matches_block(matches=matches)}
{team_rating_block(team, n["start"], steps, matches)}
{opponents_block(team, matches)}'''
    return page(s, 'team-deactivated.html', team, body, active='teams', persona='admin')


def page_team_reactivate(s):
    """Reactivating a deactivated team as an admin, as the data proposal
    draws it: the team is the one whose page leads here; the new captain is
    picked from the players without a team (TeamReactivateType), shown with
    "b" typed."""
    team = d.NIGHT_SHIFT['team']
    teamless = [p[0] for p in d.PLAYERS if not p[1]]
    query = 'b'
    captain = picker('captain', 'Captain', kind='player', query=query,
                     groups=[('Players without a team', picker_search(query, among=teamless))],
                     hint=f'Only players without a team: {len(teamless)} right now.')
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="teams.html">Teams</a></li><li><a href="team-deactivated.html">{e(team)}</a></li><li><span aria-current="page">Reactivate</span></li></ol></nav>
{page_head(f"Reactivate {e(team)}", lede="A team needs a captain. Choose a player without a team; they become its first member, the others join or are invited as usual.")}
<form class="form team-form" action="#" novalidate>
  <fieldset class="form-section">
    <legend class="form-section__legend">New captain</legend>
    {captain}
  </fieldset>
  <div class="form-actions">
    {submit_button('Reactivate', 'Reactivating…')}
    <a class="btn btn--quiet" href="team-deactivated.html">Cancel</a>
  </div>
  {send_lines('Reactivating…')}
</form>'''
    return page(s, 'team-reactivate.html', f'Reactivate {team}', body, active='teams', persona='admin')


def local_time(zone: str) -> str:
    """The time where the player is, at the reference time: "22:00 UTC+2"."""
    there = parse_iso(d.NOW_ISO).astimezone(ZoneInfo(zone))
    hours = int(there.utcoffset().total_seconds() // 3600)
    return f'{there:%H:%M}\u00a0UTC{hours:+d}'


# Who sees the player page: another player sends a message; the player
# themself is marked "You" and edits their profile (the data proposal); an
# admin has the website's actions and the admin comments.
PLAYER_VIEWERS = {
    'other': {'persona': 'Løkke', 'you': False, 'admin': False,
              'actions': [('primary', 'Send message', 'message-compose.html')]},
    'self': {'persona': 'player', 'you': True, 'admin': False,
             'actions': [('primary', 'Edit profile', 'player-edit.html')]},
    'admin': {'persona': 'admin', 'you': False, 'admin': True,
              'actions': [('primary', 'Edit', 'player-edit-admin.html'), ('secondary', 'Send message', 'message-compose.html'),
                          ('danger', 'Delete', '#delete')]},
    # The captain of the player's own team: no page of its own, only checked.
    'teammate': {'persona': 'candido.herzog', 'you': False, 'admin': False,
                 'actions': [('primary', 'Send message', 'message-compose.html')]},
}


def page_player(s, *, filename: str = 'player.html', viewer: str = 'other', player: dict | None = None,
                invited: str | None = None, on_its_way: str | None = None, invited_by: str | None = None,
                ban: str | None = None):
    """A player's page: the head in a card with the facts, as on the website
    (templates/pages/user/show.html.twig), plus the local time, when last
    seen, and when joined, as in the player list; below it the statistics,
    the recent matches, and the rating. Seen by Løkke, or by the player
    themself. Any player: without a team "no team" as in the player list,
    without a time zone "not set", without a description no row (the user,
    2026-10-28). Løkke, in a team, may invite a player without one: "Invite
    to team" after "Send message", to a page that asks first (2026-10-29).
    With invited (a team), back after sending: a notice as after removing a
    member, and no second invitation while this one is open. Anyone may be
    invited, also a player on another team, but not by a teammate (the user,
    2026-10-31). With on_its_way ('sending', 'late' or 'refused'), back
    before the invitation exists: it is made in the background (2026-11-14).
    With invited_by, a teammate had invited them a moment earlier: the notice
    names them and links no message, none was sent from you (2026-11-26).
    With ban ('running', 'placed' or 'lifted'), the notice of a ban from
    league matches, and what an admin reads right after (2026-12-23)."""
    v = PLAYER_VIEWERS[viewer]
    pl = d.PLAYER_PAGE if player is None else player
    name, code, team = pl['name'], pl['country'], pl['team']
    own_team = player_team(v['persona'])
    may_invite = (viewer in ('other', 'teammate') and own_team is not None and own_team != team
                  and not invited and not on_its_way)
    invite = ([('secondary', 'Invite to team', 'player-invite.html' if team is None else 'player-invite-on-team.html')]
              if may_invite else [])
    notice = ''
    if invited:
        expires = parse_iso(d.NOW_ISO) + timedelta(days=d.INVITATION_DAYS)
        notice = (f'\n<div class="alert alert--success" role="status">{icon("circle-check", "alert__icon")}<div class="alert__body">'
                  f'<p class="alert__title">{e(name)} was invited to {team_name(invited)}</p>'
                  + (f'<p>{e(invited_by)} invited {e(name)} earlier. ' if invited_by else
                     f'<p>We sent {e(name)} a <a href="message.html">private message</a> from you. ')
                  + 'The invitation expires on '
                  f'{expiry(expires.strftime("%Y-%m-%dT%H:%MZ"))}; '
                  'until then your team sees it under Pending invitations.</p></div></div>')
    if on_its_way:
        notice = '\n' + invite_on_its_way(on_its_way, name, invited or own_team)
    if ban:
        notice = '\n' + ban_notice(ban, name, own=v['you'])
    actions = ''.join(
        f'<a class="btn btn--{kind}" href="{href}">{icon("trash-2", "btn__icon") if kind == "danger" else ""}'
        f'{f"<span>{label}</span>" if kind == "danger" else label}</a>' for kind, label, href in v['actions'] + invite)
    you = ' <span class="you-tag">You</span>' if v['you'] else ''
    country = d.COUNTRIES[code]
    seen = d.PLAYER_SEEN[name]
    joined = next(p[3] for p in d.PLAYERS if p[0] == name)
    rating = d.PLAYER_RATINGS[name]
    team_cell = f'<a href="team.html">{e(team)}</a>' if team else '<span class="no-value">no team</span>'
    zone = (f'<div class="datalist__item"><dt>Time zone</dt><dd>{e(zone_name(pl["timezone"]))} <span class="muted">· '
            f'{local_time(pl["timezone"])} for them now</span></dd></div>') if pl['timezone'] else (
        '<div class="datalist__item"><dt>Time zone</dt><dd><span class="no-value">not set</span></dd></div>')
    about = (f'<div class="datalist__item"><dt>Description</dt><dd class="pre-wrap">{e(pl["description"])}</dd></div>'
             if pl['description'] else '')
    # Private: in a box of its own that says so (and can load apart from the page).
    admin_comments = f'''<section class="admin-note" aria-labelledby="player-admin-title">
  <header class="section-head"><h2 class="section-head__title" id="player-admin-title">Admin comments</h2></header>
  <div class="team-panel"><p class="section-lede">Visible to admins only.</p><p class="pre-wrap">{e(pl["admin_comments"])}</p></div>
</section>
{ban_history(ban)}
''' if v['admin'] else ''
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="players.html">Players</a></li><li><span aria-current="page">{e(name)}</span></li></ol></nav>{notice}
<div class="card player-card">
  <header class="card__header">
    <h1 class="card__title">{avatar_with_picture(name)}<span>{callsign(name)}</span> <img class="flag" src="../img/flags/{code.lower()}.svg" alt="{e(country)}" title="{e(country)}" width="28" height="21">{you}</h1>
    <div class="page-head__actions">{actions}</div>
  </header>
  <div class="card__body">
    <dl class="datalist">
      <div class="datalist__item"><dt>Team</dt><dd>{team_cell}</dd></div>
      <div class="datalist__item"><dt>Rating</dt><dd>{rating_with_rank(rating)}</dd></div>
      <div class="datalist__item"><dt>Activity (last 45 days)</dt><dd class="num">{pl["activity"]:.2f}</dd></div>
      <div class="datalist__item"><dt>Matches played</dt><dd>{pl["matches"]}</dd></div>
      <div class="datalist__item"><dt>Country</dt><dd>{e(country)}</dd></div>
      {zone}
      <div class="datalist__item"><dt>Last seen</dt><dd>{ago(seen)}</dd></div>
      <div class="datalist__item"><dt>Joined</dt><dd><time>{e(joined)}</time></dd></div>
      {about}
    </dl>
  </div>
</div>
{admin_comments}<section class="player-stats" aria-labelledby="player-stats-title">
  <header class="section-head"><h2 class="section-head__title" id="player-stats-title">Statistics</h2></header>
  <div class="team-stats">{record_block(pl["won"], pl["drawn"], pl["lost"], pl["not_counted"], player=True)}</div>
</section>
{player_matches_block(pl=pl)}
{player_rating_block(pl)}'''
    return page(s, filename, name, body, active='players', persona=v['persona'])


def invite_on_its_way(state: str, name: str, team: str) -> str:
    """The notice while the invitation is made in the background (the user,
    2026-11-14): on its way, a spinner in the icon's place (the send icon with
    reduced motion); after 2 minutes, amber with "Check again", still checking
    by itself; refused, red with the reason. A polite status until then, as
    nothing failed; the refusal is an alert, the final answer they wait for
    (the user, as when a press gives up)."""
    if state == 'sending':
        lead = '<span class="spinner alert__spin" aria-hidden="true"></span>' + icon('send', 'alert__icon alert__icon--still')
        return (f'<div class="alert alert--info" role="status">{lead}<div class="alert__body">'
                f'<p class="alert__title">Sending the invitation to {e(name)} for {team_name(team)}…</p>'
                '<p>This usually takes under a minute. This notice changes once it is sent.</p></div></div>')
    if state == 'late':
        return (f'<div class="alert alert--warning" role="status">{icon("triangle-alert", "alert__icon")}<div class="alert__body">'
                '<p class="alert__title">The invitation has not gone out yet</p>'
                '<p>It is taking longer than usual and may still go out. We keep checking; you can also check again yourself.</p>'
                f'<p>{submit_button("Check again", "Checking…", "secondary", cls="btn--small", kind="button")}</p></div></div>')
    return (f'<div class="alert alert--error" role="alert">{icon("circle-alert", "alert__icon")}<div class="alert__body">'
            '<p class="alert__title">The invitation could not be sent</p>'
            f'<p>{e(name)}’s account is no longer active.</p></div></div>')


def page_player_many_matches(s):
    """A player with 14 matches: the list goes on to a second page."""
    return page_player(s, filename='player-many-matches.html', player=d.PLAYER_MANY_MATCHES)


def page_player_new(s):
    return page_player(s, filename='player-new.html', player=d.PLAYER_NEW)


def page_player_invited(s):
    return page_player(s, filename='player-invited.html', player=d.PLAYER_NEW, invited='Leffler-Stark')


def page_player_invited_by_teammate(s):
    return page_player(s, filename='player-invited-by-teammate.html', player=d.PLAYER_NEW, invited='Leffler-Stark',
                       invited_by='Mirabelle')


def page_player_inviting(s):
    return page_player(s, filename='player-inviting.html', player=d.PLAYER_NEW, on_its_way='sending')


def page_player_invite_late(s):
    return page_player(s, filename='player-invite-late.html', player=d.PLAYER_NEW, on_its_way='late')


def page_player_invite_refused(s):
    return page_player(s, filename='player-invite-refused.html', player=d.PLAYER_NEW, on_its_way='refused')


def page_player_invite(s, *, filename: str = 'player-invite.html', pl: dict | None = None,
                       back: str = 'player-new.html'):
    """The page that asks before an invitation goes out, as removing a member
    does: Løkke (Leffler-Stark) invites blinkfast. The lines as the nine
    players and admins changed them, and an optional note in plain text that
    goes with the private message, so no preview (the user, 2026-10-29).
    Joining another team no longer ends the invitation; a player on a team
    can accept only after leaving it, one line for members and captains
    alike (the user, 2026-10-31)."""
    pl = d.PLAYER_NEW if pl is None else pl
    player, on = pl['name'], pl['team']
    viewer = 'Løkke'
    team = next(p[1] for p in d.PLAYERS if p[0] == viewer)
    expires = parse_iso(d.NOW_ISO) + timedelta(days=d.INVITATION_DAYS)
    until = f'<time datetime="{expires.date().isoformat()}">{expires:%a} {expires.day} {expires:%b}</time>'
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="players.html">Players</a></li><li><a href="{back}">{e(player)}</a></li><li><span aria-current="page">Invite</span></li></ol></nav>
<header class="page-head"><h1 class="page-head__title">Invite {e(player)} to {team_name(team)}?</h1></header>
<div class="deactivate">
<section class="widget confirm" aria-labelledby="what">
  <h2 class="widget__title" id="what">What happens</h2>
  <ul class="confirm__list">
    <li>{player_link(player)} gets a private message from you and can accept or decline.</li>
    <li>{f"{e(player)} is on {team_link(on)} and can accept only after leaving it; once they accept, they join {team_link(team)} right away."
         if on else f"If {e(player)} accepts, they join {team_link(team)} right away."}</li>
    <li>The invitation expires after {d.INVITATION_DAYS} days, on {until}.</li>
    <li>Until {e(player)} answers or it expires, your team sees it under Pending invitations, with your name. Only the captain or an admin can revoke it.</li>
  </ul>
  <form action="#" method="post">
    <div class="field"><label class="field__label" for="note">Note to {e(player)} <span class="field__optional">optional</span></label>
      <textarea class="input input--area" id="note" name="note" rows="3" maxlength="500" aria-describedby="note-hint"></textarea>
      <p class="field__hint" id="note-hint">Sent with the invitation, for example when your team plays. Up to 500 characters.</p></div>
    <div class="form-actions">
      {submit_button('Send invitation', 'Inviting…')}
      <a class="btn btn--quiet" href="{back}">Cancel</a>
    </div>
    {send_lines('Inviting…')}
  </form>
</section>
</div>'''
    return page(s, filename, f'Invite {player} to {team}?', body, active='players', persona=viewer)


def page_player_invite_on_team(s):
    """Løkke invites player, who is on Treutel-Olson (the user, 2026-10-31)."""
    return page_player_invite(s, filename='player-invite-on-team.html', pl=d.PLAYER_PAGE, back='player.html')


def page_player_self(s):
    return page_player(s, filename='player-self.html', viewer='self')


def page_player_admin(s):
    return page_player(s, filename='player-admin.html', viewer='admin')


PLAYER_EDITORS = {
    'self': {'file': 'player-edit.html', 'title': 'Edit your profile', 'persona': 'player', 'back': 'player-self.html'},
    'admin': {'file': 'player-edit-admin.html', 'title': 'Edit player', 'persona': 'admin', 'back': 'player-admin.html'},
}


def page_player_edit(s, *, editor: str = 'self'):
    """Editing the own profile: the sections, hints and "optional" of the
    data proposal, and from the website the box that removes the picture
    (the user, 2026-10-26). No username: only an admin renames, to fix an
    inappropriate name. An admin gets the same form with a section of their
    own on top, since renaming, locking out and notes are why they come."""
    ed = PLAYER_EDITORS[editor]
    pl = d.PLAYER_PAGE
    name = pl['name']
    admin = f'''
  <fieldset class="form-section">
    <legend class="form-section__legend">Admin</legend>
    <p class="section-lede">Only admins see and change these fields.</p>
    <div class="field"><label class="field__label" for="username">Username</label>
      <input class="input" id="username" required autocapitalize="none" autocorrect="off" spellcheck="false" value="{e(name)}" aria-describedby="username-hint">
      <p class="field__hint" id="username-hint">Changing this will desync it from BZBB if locked.</p></div>
    <div class="field"><label class="field__label" for="status">Account status</label>
      <select class="select" id="status" aria-describedby="status-hint"><option selected>Active</option><option>Login disabled</option><option>Deleted</option></select>
      <p class="field__hint" id="status-hint">With login disabled, the player cannot log in; their page and results stay.</p></div>
    <div class="field"><label class="field__label" for="admin-comments">Admin comments <span class="field__optional">optional</span></label>
      <textarea class="input input--area" id="admin-comments" rows="3" aria-describedby="admin-comments-hint">{e(pl["admin_comments"])}</textarea>
      <p class="field__hint" id="admin-comments-hint">Notes for other admins, such as earlier names.</p></div>
  </fieldset>''' if editor == 'admin' else ''
    countries = ''.join(f'<option value="{code}"{" selected" if code == pl["country"] else ""}>{e(label)}</option>'
                        for code, label in sorted(d.COUNTRIES.items(), key=lambda c: c[1]))
    zones = ''.join(f'<option value="{e(z)}"{" selected" if z == pl["timezone"] else ""}>{e(zone_name(z))}</option>'
                    for z in sorted(z for z in available_timezones()
                                    if re.match(r'(Africa|America|Asia|Atlantic|Australia|Europe|Indian|Pacific)/', z)))
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="players.html">Players</a></li><li><a href="{ed["back"]}">{e(name)}</a></li><li><span aria-current="page">Edit</span></li></ol></nav>
<header class="page-head"><h1 class="page-head__title">{ed["title"]}</h1></header>
<form class="form profile-form" action="#" novalidate>{admin}
  <fieldset class="form-section">
    <legend class="form-section__legend">Where you are</legend>
    <div class="field"><label class="field__label" for="country">Country <span class="field__optional">optional</span></label>
      <select class="select" id="country" aria-describedby="country-hint"><option value="">Here be dragons</option>{countries}</select>
      <p class="field__hint" id="country-hint">Shown with its flag on your profile, in your team’s roster, and in the player list.</p></div>
    <div class="field"><label class="field__label" for="timezone">Time zone <span class="field__optional">optional</span></label>
      <select class="select" id="timezone" aria-describedby="timezone-hint"><option value=""></option>{zones}</select>
      <p class="field__hint" id="timezone-hint">Others see your local time on your profile, so they know when to write to you.</p></div>
  </fieldset>
  <fieldset class="form-section">
    <legend class="form-section__legend">Picture</legend>
    <div class="picture-field">{avatar_with_picture(name, 64)}<p class="field__hint">The current picture. Without one, your initial stands in.</p></div>
    <div class="field"><label class="field__label" for="avatar">Replace the picture <span class="field__optional">optional</span></label>
      <input class="input" id="avatar" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="avatar-hint">
      <p class="field__hint" id="avatar-hint">JPEG, PNG or WEBP, up to 2 MB. Square pictures fit best.</p></div>
    <label class="check"><input type="checkbox" name="removeAvatar"> Remove the current picture</label>
  </fieldset>
  <fieldset class="form-section">
    <legend class="form-section__legend">About you</legend>
    <div class="field"><label class="field__label" for="description">Profile text <span class="field__optional">optional</span></label>
      <textarea class="input input--area" id="description" rows="6" aria-describedby="description-hint">{e(pl["description"])}</textarea>
      <p class="field__hint" id="description-hint">Plain text, shown as you type it. What you play, when you are around, what you are looking for.</p></div>
  </fieldset>
  <div class="form-actions">
    {submit_button('Save', 'Saving…')}
    <a class="btn btn--quiet" href="{ed["back"]}">Cancel</a>
  </div>
  {send_lines('Saving…')}
</form>'''
    return page(s, ed['file'], ed['title'], body, active='players', persona=ed['persona'])


def page_player_edit_admin(s):
    return page_player_edit(s, editor='admin')


EMAIL_KINDS = [
    ('Messages to you', 'From another player.'),
    ('Messages to your team', 'Sent to everyone in your team.'),
    ('Automatic messages', 'Team invitations, removal from a team, a new captain, problems with a match report.'),
]
EMAIL_STATES = {'on': 'email-notifications', 'start': 'email-notifications-start', 'sent': 'email-notifications-sent', 'off': 'email-notifications-off'}


def page_email_notifications(s, *, state: str = 'on'):
    """E-mail about unread private messages (the user, 2026-12-13): off until
    the player enters an address and opens the link sent there. Each state
    says in words whether it is on. While only the mailbox can help, there is
    no orange button."""
    address = 'player@example.org'
    kinds = ''.join(
        f'<label class="form-option"><input type="checkbox" aria-labelledby="kind-{n}" aria-describedby="kind-{n}-text"{"" if state == "off" and n == 2 else " checked"}>'
        f'<span class="form-option__title" id="kind-{n}">{title}</span><span class="form-option__text" id="kind-{n}-text">{text}</span></label>'
        for n, (title, text) in enumerate(EMAIL_KINDS, 1))
    head = {
        'start': """<p class="form-state"><strong>Off.</strong> Enter your address, then open the link we send you.</p>
    <div class="field"><label class="field__label" for="email">E-mail address</label>
      <input class="input" id="email" type="email" autocomplete="email" required aria-describedby="email-hint">
      <p class="field__hint" id="email-hint">Only used for these e-mails. Other players and admins cannot see it.</p></div>""",
        'on': f'<p class="form-state"><strong>On.</strong> E-mails go to {address}. <a href="#change">Change address</a></p>',
        'off': f'<p class="form-state"><strong>Off.</strong> Your address {address} stays stored until you remove it.</p>',
    }
    actions = {
        'start': submit_button('Send confirmation link', 'Sending…'),
        'on': submit_button('Save', 'Saving…') + submit_button('Turn off e-mails', 'Saving…', 'secondary'),
        'off': submit_button('Turn on e-mails', 'Saving…') + submit_button('Remove address', 'Removing…', 'secondary'),
    }
    if state == 'sent':
        form = f"""
<form class="form profile-form" action="#" method="post">
  <div class="alert alert--info">{icon("send", "alert__icon")}<div class="alert__body" role="status"><p class="alert__title">Not on yet: confirm your address</p>
    <p>Open the link we sent to {address} on {when('2026-09-27T19:30Z')}. It works until {when('2026-10-04T19:30Z')}. No e-mail? Look in your spam folder.</p></div></div>
  <div class="form-actions">{submit_button('Send the link again', 'Sending…', 'secondary')}<a class="btn btn--secondary" href="#change">Change address</a>{submit_button('Remove address', 'Removing…', 'secondary')}</div>
  {send_lines('Sending…')}
</form>"""
    else:
        form = f"""
<form class="form profile-form" action="#" novalidate>
  <div class="form-section">
    {head[state]}
  </div>
  <fieldset class="form-section">
    <legend class="form-section__legend">E-mail me about</legend>
    <div class="form-options">{kinds}</div>
  </fieldset>
  <div class="form-actions">{actions[state]}</div>
  {send_lines('Saving…')}{'<p class="field__hint">Your address stays stored until you remove it. To remove it, turn off e-mails first.</p>' if state == 'on' else ''}
</form>"""
    body = f"""
<header class="page-head"><h1 class="page-head__title">E-mail notifications</h1>
<p class="page-head__lede">Get an e-mail when a private message has been unread for 30 minutes. It shows sender and subject, not the text. Then no more about that conversation until you open it.</p></header>{form}"""
    return page(s, f'{EMAIL_STATES[state]}.html', 'E-mail notifications', body, persona=d.PLAYER_PAGE['name'])


def page_email_notifications_start(s):
    return page_email_notifications(s, state='start')


def page_email_notifications_sent(s):
    return page_email_notifications(s, state='sent')


def page_email_notifications_off(s):
    return page_email_notifications(s, state='off')


def page_team_visitor(s):
    return page_team(s, filename='team-visitor.html', viewer='visitor')


def page_team_captain(s):
    return page_team(s, filename='team-captain.html', viewer='captain')


def page_team_admin(s):
    return page_team(s, filename='team-admin.html', viewer='admin')


def page_team_member_removed(s):
    return page_team(s, filename='team-member-removed.html', viewer='captain', removed='vhackett')


def page_team_actions_failed(s):
    """The captain's page when the head buttons could not load."""
    return page_team(s, filename='team-actions-failed.html', viewer='captain', actions_failed=True)


def page_team_invitations_failed(s):
    """The captain's page when the pending invitations could not load."""
    return page_team(s, filename='team-invitations-failed.html', viewer='captain', invitations_failed=True)


def page_team_roster_17(s):
    """The member's page with a roster of 17, one callsign of 30 characters:
    the callsign breaks at its seams, so every rating stays in view on a
    phone (the user, 2026-10-31)."""
    return page_team(s, filename='team-roster-17.html', roster=d.TEAM_ROSTER + d.TEAM_ROSTER_MORE)


def page_team_many_rated(s):
    """A long-running team with 64 rated matches: the line without dots, the
    ledger folded, 100 rows per page (the user, 2026-11-05)."""
    return page_team(s, filename='team-many-rated.html', form=d.TEAM_MANY_RATED)


def page_team_many_rated_20(s):
    """The same team with 20 rows chosen: the address carries it, so the
    fold is open, the newest 20 show, and page links follow."""
    return page_team(s, filename='team-many-rated-20.html', form=d.TEAM_MANY_RATED, rows_chosen=20)


def page_team_sorted(s):
    """The member's page after a click on "Played"."""
    return page_team(s, filename='team-sorted.html', sort='played-desc')


def page_team_sorting(s):
    """The member's page right after a tap on "Played", before the sorted
    list arrives."""
    return page_team(s, filename='team-sorting.html', sorting='played-desc')


def row_class(own: bool) -> str:
    return ' class="is-you"' if own else ''


def you_tag(own: bool) -> str:
    """The roster's "You"; in the app the browser adds it, so the page stays
    the same for every viewer."""
    return '<span class="you-tag">You</span>' if own else ''


# The team list's sentence: the column shows on wide screens only.
PLAYERS_LEDE = ('112 registered players. See who is around and send them a message to arrange a match.'
                '<span class="wide-only"> Activity counts the match minutes of the last 45 days, divided by 15: '
                'one <span class="nobr">30-minute</span> match makes 2.00.</span> Last seen is the last visit to this website.')


def online_teams() -> dict:
    """The team of every callsign "Online now" can show (None: no team)."""
    return {p[0]: p[1] for p in d.PLAYERS + d.CROWD_PLAYERS + [d.LONG_CALLSIGN]}


def guest_chips(callsigns) -> str:
    """A callsign that matches no league account: a card with a grey "?",
    the name as text (no page to link to), "no league account" (the site
    knows no more: it may be a member under another callsign)."""
    return ''.join(f'<li><span class="player-chip player-chip--guest"><span class="avatar avatar--guest" aria-hidden="true">?</span>'
                   f'<span class="player-chip__text"><span><span class="player-chip__name">{callsign(c)}</span></span>'
                   f'<span class="player-chip__where">no league account</span></span></span></li>' for c in callsigns)


def online_chips(names, viewer: str, *, where: bool = False, on_site: set | None = None) -> str:
    """Name and team (or "no team") on every width; a server player also says
    in words whether they are on the website, which tells who can be written to.
    The viewer's card says "You", teammates' cards "Your team", as the table
    and the match list mark them (in the app the browser adds both)."""
    team = online_teams()
    on_site = {p[0] for p in d.PLAYERS if p[5]} if on_site is None else on_site
    mine = team.get(viewer)

    def chip(n):
        # Only the name is the link, so a screen reader hears just the name;
        # the card stays its target (CSS stretches the link over it).
        name = f'<a class="player-chip__name" href="#u">{callsign(n)}</a>'
        if n == viewer:
            t = f' {you_tag(True)}'
        else:
            mate = ' <span class="your-team-label">Your team</span>' if mine and team[n] == mine else ''
            t = f'<span class="player-chip__team">{e(team[n]) if team[n] else "no team"}</span>{mate}'
        if not where:
            # One text, as in the app: side by side, a long name left the card.
            return f'{avatar(n)}<span class="player-chip__text"><span>{name} {t}</span></span>'
        note = 'also on this website' if n in on_site else 'not on this website'
        return (f'{avatar(n)}<span class="player-chip__text"><span>{name} {t}</span>'
                f'<span class="player-chip__where">{note}</span></span>')
    return ''.join(f'<li><span class="player-chip">{chip(n)}</span></li>' for n in names)


# Up to this many people online every group of "Online now" is open; above it
# every group is closed (the user after the nine, 2026-11-04).
ONLINE_OPEN_UP_TO = 12


def your_part(names, viewer: str | None) -> str:
    """How many of the viewer's team are in a closed group: "3 of your team",
    "you and 1 of your team", "you". In the app the browser adds it, as it
    adds the "Your team" tags, so the cached list is the same for everyone."""
    team = online_teams()
    mine = team.get(viewer) if viewer else None
    mates = sum(1 for n in names if n != viewer and mine and team.get(n) == mine)
    you = viewer in names
    return (f'you and {mates} of your team' if you and mates else f'{mates} of your team' if mates
            else 'you' if you else '')


def group_head(hid: str, label: str, names, viewer: str | None, closed: bool) -> str:
    """A group's heading. Closed: a button inside the heading opens the list
    (a heading inside a summary can lose its role), with the count and the
    viewer's part; the address stays outside, to be copied."""
    if not closed:
        return f'<h3 class="online__subtitle" id="{hid}">{label}</h3>'
    part = your_part(names, viewer)
    part = f'<span class="online-group__yours"><span class="visually-hidden">,</span> {part}</span>' if part else ''
    return (f'<h3 class="online__subtitle" id="{hid}"><button class="online-group__toggle" type="button" aria-expanded="false" '
            f'aria-controls="{hid}-people">{icon("chevron-right", "online-group__chevron")}<span class="online-group__text">'
            f'<span class="online-group__label">{label}</span>{part}</span></button></h3>')


def group_list(hid: str, chips: str, closed: bool) -> str:
    """The cards; closed, hidden until opened or found by a search in the page,
    on a wrapper without a display of its own (the list's flex would show it
    again where "until-found" is unknown)."""
    if not closed:
        return f'<ul class="chip-list">{chips}</ul>'
    return f'<div class="online-group__people" id="{hid}-people" hidden="until-found"><ul class="chip-list">{chips}</ul></div>'


def online_box(viewer: str | None, *, servers: list | None = None, on_site: set | None = None,
               loading: bool = False, failed: bool = False, offline: bool = False,
               stale: bool = False, silent: tuple | None = None,
               guests: dict | None = None) -> str:
    """Who is online, each player once: the game servers first, each with its
    address and its players, then "Only on this website" (seven players chose
    it, the user, 2026-10-26). When nobody is online, a visitor reads one
    sentence and the dot turns grey (nine people chose so, the user,
    2026-10-27). Loading: before the list
    arrives, a spinner and "Loading who is online…", the dot grey; the
    spinner stops on an error and is gone with reduced motion (2026-10-29).
    Failed: one quiet grey line with "Try again", the Server Tracker link
    where the loaded box has it; not announced, and only the button loads
    again (seven of nine chose the quiet line, the user, 2026-10-29).
    Offline: the page opened without a connection; the failed line with the
    reason and without the Server Tracker, which leads nowhere then. Nothing
    loads by itself, so the words promise nothing (the user, 2026-10-30).
    Stale: the connection was lost after the list loaded; the grey dot and
    one quiet line on top say for how long it has not been updated, with
    "Try again", and the list stays (eight of nine, the user, 2026-10-30).
    Silent: (server, last answer) for a game server that does not answer; one
    quiet line like an empty server, "no answer for 18 min", no count, no
    names (four of nine, the user, 2026-10-30). Guests: server → callsigns
    that match no league account; a card after the others with a grey "?",
    the name without a link, "no league account", and counted (five of
    nine, the user, 2026-10-30). Busy: above 12 people every group is
    closed, the count and the viewer's team in its line, on every width
    (five of nine chose closed groups, all nine open ones on a quiet
    evening, the user, 2026-11-04)."""
    if offline:
        return '''<section class="online" id="servers" aria-labelledby="online-title">
  <h2 class="online__title section-title" id="online-title"><span class="live-dot live-dot--off" aria-hidden="true"></span>Online now</h2>
  <p class="failed-line">Could not load who is online: no connection. <button class="btn btn--secondary btn--small" type="button">Try again</button></p>
</section>'''
    if failed:
        return '''<section class="online" id="servers" aria-labelledby="online-title">
  <h2 class="online__title section-title" id="online-title"><span class="live-dot live-dot--off" aria-hidden="true"></span>Online now</h2>
  <p class="failed-line">Could not load who is online. <button class="btn btn--secondary btn--small" type="button">Try again</button></p>
  <p class="online__note"><a href="#servers-all">Server Tracker</a></p>
</section>'''
    if loading:
        return '''<section class="online" id="servers" aria-labelledby="online-title">
  <h2 class="online__title section-title" id="online-title"><span class="live-dot live-dot--off" aria-hidden="true"></span>Online now</h2>
  <p class="loading-line"><span class="spinner" aria-hidden="true"></span>Loading who is online…</p>
</section>'''
    servers = d.SERVERS_ONLINE if servers is None else servers
    on_site = {p[0] for p in d.PLAYERS if p[5]} if on_site is None else on_site
    on_server = {n for *_, names in servers for n in names}
    site_only = [p[0] for p in d.PLAYERS + d.CROWD_PLAYERS if p[0] in on_site and p[0] not in on_server]
    nobody = not on_server and not on_site
    shown = sum(len(names) + len((guests or {}).get(name, [])) for _, name, names in servers
                if not (silent and name == silent[0])) + len(site_only)
    closed = shown > ONLINE_OPEN_UP_TO
    only_you = not on_server and viewer is not None and on_site == {viewer}
    groups = ''
    for i, (host, name, names) in enumerate(servers, 1):
        if silent and name == silent[0]:
            groups += (f'<p class="online-group online-group--empty"><span class="online-group__name">{e(name)}</span> '
                       f'<span class="online-group__host">{e(host)}</span> <span class="ago">no answer for {how_long(silent[1])}</span></p>\n  ')
            continue
        strangers = (guests or {}).get(name, [])
        if not names and not strangers:
            groups += (f'<p class="online-group online-group--empty"><span class="online-group__name">{e(name)}</span> '
                       f'<span class="online-group__host">{e(host)}</span> <span>nobody playing</span></p>\n  ')
            continue
        label = f'{e(name)} <span class="count count--neutral">{len(names) + len(strangers)}</span> <span class="online-group__what">playing</span>'
        groups += f'''<section class="online-group" aria-labelledby="server-{i}">
    {group_head(f"server-{i}", label, names, viewer, closed)}
    <p class="online-group__host">{e(host)}</p>
    {group_list(f"server-{i}", online_chips(names, viewer, where=True, on_site=on_site) + guest_chips(strangers), closed)}
  </section>
  '''
    if nobody:
        # Seen by a visitor: the servers and the tracker are for members (the user, 2026-12-11).
        groups = website = ''
    elif not site_only:
        website = ('<p class="online-group online-group--empty"><span class="online-group__name">Only on this website</span> '
                   '<span>nobody</span></p>\n  ')
    else:
        label = f'Only on this website <span class="count count--neutral">{len(site_only)}</span>'
        website = f'''<section class="online-group" aria-labelledby="site-only">
    {group_head("site-only", label, site_only, viewer, closed)}
    {group_list("site-only", online_chips(site_only, viewer, on_site=on_site), closed)}
  </section>
  '''
    who = 'Nobody' if nobody else 'Nobody else' if only_you else None
    empty = (f'<p class="online__empty">{who} is online right now. The <a href="#all-players">player list below</a> '
             'shows when each player was last seen.</p>\n  ' if who else '')
    lost = (f'<p class="failed-line"><span class="ago">Not updated for {how_long(d.ONLINE_LOST_ISO)}: no connection.</span> '
            '<button class="btn btn--secondary btn--small" type="button">Try again</button></p>\n  ' if stale else '')
    note = '' if stale or nobody else '<p class="online__note">Updated 1 min ago · <a href="#servers-all">Server Tracker</a></p>'
    body = f'{lost}{empty}{groups}{website}{note}'.rstrip()
    return f'''<section class="online" id="servers" aria-labelledby="online-title">
  <h2 class="online__title section-title" id="online-title"><span class="live-dot{" live-dot--off" if nobody or stale else ""}" aria-hidden="true"></span>Online now</h2>
  {body}
</section>'''


def folded(text: str) -> str:
    """Spelling that does not matter in a search: case, accents, ø and ł."""
    plain = unicodedata.normalize('NFD', text.lower().translate({ord('ø'): 'o', ord('ł'): 'l'}))
    return ''.join(c for c in plain if not unicodedata.combining(c))


def search_fold(label: str, form: str, used: bool) -> str:
    """A list's search behind one line, so the list comes first; open once it
    was used (the user, 2026-12-15). The browser's own details: it works
    without scripts, and screen readers hear whether it is open."""
    return (f'<details class="search-fold"{" open" if used else ""}><summary class="search-fold__toggle">'
            f'<span>{label}</span>{icon("chevron-down", "search-fold__chevron")}</summary>\n{form}\n</details>')


def player_search(q: str = '', show: str = 'all') -> str:
    """One field for a callsign, a team or a BZID, and who to show (the user,
    2026-12-14, out of three drafts). The button sends it, so it works
    without JavaScript and screen readers are not surprised."""
    options = ''.join(f'<option value="{value}"{" selected" if value == show != "all" else ""}>{label}</option>' for value, label in (
        ('all', 'All'), ('with', 'On a team'), ('without', 'No team')))
    return f'''<form class="player-search" method="get" action="players.html" role="search">
  <div class="field player-search__text"><label for="player-q">Callsign, team or BZID</label><input class="input" id="player-q" name="q" type="search" value="{e(q)}" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false"></div>
  <div class="field player-search__show"><label for="player-show">Show</label><select class="select" id="player-show" name="show" autocomplete="off">{options}</select></div>
  {submit_button('Search', 'Searching…', 'secondary')}{send_lines('Searching…')}
</form>'''


def players_found(q: str, show: str) -> list:
    """The players of the fixtures a search finds: part of the callsign or the
    team's name, or the whole BZID."""
    def asked(player) -> bool:
        name, team = player[0], player[1]
        if show != 'all' and (team is not None) != (show == 'with'):
            return False
        return not q or folded(q) in folded(name) or folded(q) in folded(team or '') or d.PLAYER_BZIDS.get(name) == q
    return [p for p in d.PLAYERS if asked(p)]


def search_title(q: str, show: str, found: int) -> str:
    group = {'all': '', 'with': ' on a team', 'without': ' without a team'}[show]
    if not found:
        return f'No player{group} matches “{e(q)}”'
    return f'Players{group}' + (f' matching “{e(q)}”' if q else '')


# The way to the list of bans, as "Deactivated teams" under the inactive teams.
BANS_LINK = '<p class="page-foot"><a href="bans.html">Bans</a></p>'


def page_players(s, *, filename: str = 'players.html', nobody: bool = False, only_you: bool = False,
                 loading: bool = False, failed: bool = False, offline: bool = False,
                 stale: bool = False, silent: tuple | None = None, guests: dict | None = None,
                 servers: list | None = None, on_site: set | None = None,
                 search: tuple[str, str] | None = None):
    """The player list with "Online now". search: (text, who to show), the
    page with the players found and nothing else. nobody: the page as a visitor sees
    it when nobody is online, everyone last seen an hour earlier; only_you:
    the signed-in player alone online, everyone else an hour earlier."""
    viewer = None if nobody else 'player'
    earlier = nobody or only_you
    seen = {n: (parse_iso(t) - timedelta(hours=1)).strftime('%Y-%m-%dT%H:%MZ') if earlier and n != viewer else t
            for n, t in d.PLAYER_SEEN.items()}
    listed = players_found(*search) if search else d.PLAYERS

    def bzid(name: str) -> str:
        """The number that was searched for, or nobody sees why the player is here."""
        return f'<span class="player-cell__bzid">BZID {e(search[0])}</span>' if search and d.PLAYER_BZIDS.get(name) == search[0] else ''

    rows = ''.join(f'''<tr{row_class(n == viewer)}>
  <th scope="row" class="col-player"><span class="player-cell">{avatar_with_picture(n)}<span class="player-cell__text"><span><a class="player-cell__name" href="#u">{callsign(n)}</a>{you_tag(n == viewer)}</span>{bzid(n)}<span class="row-meta">{e(t) if t else "No team"} · {e(d.COUNTRIES[c])}</span></span></span></th>
  <td class="col-wide col-team">{f'<a href="#team">{e(t)}</a>' if t else '<span class="no-value">no team</span>'}</td>
  <td class="col-wide col-country">{nation(c)}</td>
  <td class="col-num col-wide col-rating">{rating_with_rank(d.PLAYER_RATINGS[n])}</td>
  <td class="col-wide col-num col-activity">{d.PLAYER_ACTIVITY[n]:.2f}</td>
  <td class="col-wide col-joined"><time>{j}</time></td>
  <td class="col-seen">{ago(seen[n])}</td>
</tr>''' for n, t, c, j, *_ in sorted(sorted(listed, key=lambda p: p[0].lower()), key=lambda p: seen[p[0]], reverse=True))
    heads = ''.join(sort_head(column, label, cls, 'seen-desc', first=first) for column, label, cls, first in (
        ('callsign', 'Callsign', 'col-player', 'asc'), ('team', 'Team', 'col-wide col-team', 'asc'),
        ('country', 'Country', 'col-wide col-country', 'asc'), ('rating', 'Rating', 'col-num col-wide col-rating', 'desc'),
        ('activity', 'Activity', 'col-wide col-activity', 'desc'), ('joined', 'Joined', 'col-wide col-joined', 'desc'),
        ('seen', 'Last seen', 'col-seen', 'desc')))
    title = search_title(*search, len(listed)) if search else 'All players'
    table = f'''<div class="table-wrap">
  <table class="data-table players-table">
    <caption class="visually-hidden">{title}</caption>
    <thead><tr>{heads}</tr></thead>
    <tbody>{rows}</tbody>
  </table>
  </div>
  {SORT_STATUS}'''
    if search:
        count = f'{len(listed)} player{"s" if len(listed) != 1 else ""} found.' if listed else 'Try fewer letters.'
        order = '<p class="section-lede">Most recently seen first; players never seen are at the end.</p>'
        body = f'''
{page_head("Players", kicker="Community")}
{search_fold("Search players", player_search(*search), True)}
<section aria-labelledby="all-players">
  <h2 class="section-title" id="all-players" tabindex="-1" aria-describedby="players-found">{title}</h2>
  <p class="player-search__found" id="players-found">{count} <a href="players.html">Show all players</a></p>
  {order + table if listed else ''}
</section>
{BANS_LINK}'''
        return page(s, filename, html.unescape(title), body, active='players', persona=viewer, page_class='players')
    body = f'''
{page_head("Players", kicker="Community", lede=PLAYERS_LEDE)}
{search_fold("Search players", player_search(), False)}
{online_box(viewer, servers=[(h, n, []) for h, n, _ in d.SERVERS_ONLINE], on_site={viewer} if only_you else set()) if earlier else online_box(viewer, servers=servers, on_site=on_site, loading=loading, failed=failed, offline=offline, stale=stale, silent=silent, guests=guests)}
<section aria-labelledby="all-players">
  <h2 class="section-title" id="all-players">All players</h2>
  <p class="section-lede">Most recently seen first; players never seen are at the end.</p>
  {table}
  {pager(1, 7, 'Players 1 to 16 of 112', 'Player pages', lambda p: f'#p{p}')}
</section>
{BANS_LINK}'''
    return page(s, filename, 'Players', body, active='players', persona=viewer)


def page_players_search(s):
    """A team's name finds its members."""
    return page_players(s, filename='players-search.html', search=('treutel', 'all'))


def page_players_search_bzid(s):
    return page_players(s, filename='players-search-bzid.html', search=(d.PLAYER_BZIDS['Kreuzfeuer'], 'all'))


def page_players_search_none(s):
    return page_players(s, filename='players-search-none.html', search=('kreutz', 'without'))


def page_players_without_team(s):
    return page_players(s, filename='players-without-team.html', search=('', 'without'))


def page_players_loading(s):
    return page_players(s, filename='players-loading.html', loading=True)


def page_players_failed(s):
    return page_players(s, filename='players-failed.html', failed=True)


def page_players_offline(s):
    return page_players(s, filename='players-offline.html', offline=True)


def page_players_stale(s):
    return page_players(s, filename='players-stale.html', stale=True)


def page_players_server_silent(s):
    return page_players(s, filename='players-server-silent.html', silent=d.SERVER_LAST_ANSWER)


def page_players_guest(s):
    return page_players(s, filename='players-guest.html', guests=d.SERVER_GUESTS)


def page_players_long_callsign(s):
    """An ordinary evening with a callsign of 30 characters on Owl CTF: it
    breaks at its seams as in the roster (the user, 2026-11-04)."""
    servers = [(h, n, names + [d.LONG_CALLSIGN[0]] if n == 'Owl CTF' else names) for h, n, names in d.SERVERS_ONLINE]
    return page_players(s, filename='players-long-callsign.html', servers=servers)


def page_players_crowd(s):
    """A busy evening: 32 online, every group closed."""
    return page_players(s, filename='players-crowd.html', servers=d.SERVERS_ONLINE_CROWD, on_site=d.ON_SITE_CROWD)


def page_players_nobody_online(s):
    return page_players(s, filename='players-nobody-online.html', nobody=True)


def page_players_only_you(s):
    return page_players(s, filename='players-only-you.html', only_you=True)


def standing(sides) -> str:
    """The result, one row per team by place, for any number of teams: place,
    team and colour, score, and the rating before and after (the data
    proposal; seven players chose it over a two-sided scoreboard). No
    "Winner" tag: the headline and "1st" say it. Every team on 1st carries
    the winner's bar, unless every team is level; a shared place says
    "shared" under it, for everyone; a team without a recorded colour shows
    only its name (the user, 2026-10-27), and a side without a league team
    only its colour (the user, 2026-12-26). Matches that move no team's
    rating have no rating column."""
    scores = [x['score'] for x in sides]
    rated = all('old' in x for x in sides)
    rows = ''
    for x in sorted(sides, key=lambda x: -x['score']):
        place = 1 + sum(1 for other in scores if other > x['score'])
        win = place == 1 and scores.count(x['score']) < len(scores)
        shared = ' <span class="standing__shared">shared</span>' if scores.count(x['score']) > 1 else ''
        colour = (f'<span class="standing__colour">{swatch(x["color"], x["color_label"])}</span>'
                  if x.get('color') and not isinstance(x['team'], d.Colour) else '')
        rating = (f'<span class="standing__delta">{delta(x["old"], x["new"])}'
                  f'<span class="standing__rating"><span class="num">{x["old"]}</span> → <span class="num">{x["new"]}</span></span></span>'
                  if rated else '')
        rows += f'''<li class="standing__row{" is-winner" if win else ""}">
  <span class="standing__place"><span class="standing__rank">{ORDINAL.get(place, f"{place}th")}</span>{shared}</span>
  <span class="standing__team"><span class="standing__name">{side_label(x["team"])}</span>{colour}</span>
  <span class="standing__score"><span class="standing__num num">{num(x["score"])}</span></span>
  {rating}
</li>'''
    head = ('<li class="standing__header" aria-hidden="true"><span>Place</span><span>Team</span>'
            f'<span>Score</span>{"<span>Rating</span>" if rated else ""}</li>')
    return f'<ol class="standing{"" if rated else " standing--unrated"}">{head}{rows}</ol>'


def lineups(sides) -> str:
    """The players per team, each with their rating after the match and its
    change; unrated matches list the names only. Players are optional: teams
    without them get no box but one sentence, which in a rated match says
    the player ratings stay (nine people chose so, 2026-10-27)."""
    def player(p) -> str:
        if isinstance(p, str):
            return f'<li class="lineup__player"><a href="#u">{callsign(p)}</a></li>'
        n, old, new = p
        return f'<li class="lineup__player"><a href="#u">{callsign(n)}</a><span class="lineup__rating"><span class="num">{new}</span> {delta(old, new)}</span></li>'
    recorded = [x for x in sides if x['players']]
    teams = ''.join(
        f'<div class="lineup"><h3 class="lineup__title">{team_name(x["team"])}</h3><ul class="lineup__list">'
        + ''.join(player(p) for p in x['players'])
        + '</ul></div>' for x in recorded)
    boxes = f'<div class="lineups">{teams}</div>' if recorded else ''
    missing = len(sides) - len(recorded)
    if not missing:
        return boxes
    whom = ('this match' if not recorded else 'the other team' if missing == 1
            else f'the other {missing} teams')
    note = f'Players were not recorded for {whom}.'
    if all('old' in x for x in sides):
        note += ' Recording them is optional; without them, player ratings stay as they were.'
    return f'{boxes}<p class="lineups-note">{note}</p>'


def matches_between(sides, matches) -> str:
    """Below a match: the other matches of its teams, by date played, in the
    match list's table. Seven players chose it over the league's latest
    results; the heading says it all, as screen readers hear it alone. With
    three or more teams it lists the matches between any two of them. "Red" is
    somebody else in every match, so only league teams count: a team against a
    colour has no such list (the user, 2026-12-26)."""
    names = [x['team'] for x in sides if not isinstance(x['team'], d.Colour)]
    if len(names) < 2:
        return ''
    between = ' and '.join(names) if len(names) == 2 else 'two of these teams'
    # One span: the title is a flex box, and each kept name would be an item.
    heading = ' and '.join(team_name(n) for n in names) if len(names) == 2 else between
    return f'''<section class="more-results" aria-labelledby="more">
  <h2 class="section-title" id="more"><span>Other matches between {heading}</span></h2>
{match_table(f'Other matches between {between}, by date played', matches)}
</section>'''


def late_entry(m: dict) -> tuple[str, str]:
    """A match entered late: the lists' tag under the headline, and above the
    entry line a note on what the late entry changed. The note opens with the
    effect, not the person, and ends in a plain question (nine people chose
    so, 2026-10-27). Both empty for a match entered on time."""
    days = late_days({'played': m['datetime'], 'entered': m['entered_datetime']}) if m.get('entered_datetime') else None
    if not days:
        return '', ''
    title = f'Entered {days} days after the match'
    tag = f'\n    <span class="late-tag">{icon("clock", "late-tag__icon")}{title}</span>'
    played, entered = parse_iso(m['datetime']), parse_iso(m['entered_datetime'])
    names = [side_label(x['team']) if isinstance(x['team'], d.Colour) else team_link(x['team']) for x in m['sides']]
    # Where only the players are rated, no team's rating changed.
    teams = 'its players' if colours_in(m['sides']) else ' and '.join([', '.join(names[:-1]), names[-1]])
    effect = (f'Ratings are counted in the order matches were played, so entering it on {entered.day} {entered:%b} '
              f'changed the ratings of {teams} in every match they played since {played.day} {played:%b}. '
              if all('old' in x for x in m['sides']) or rates_players_only(m) else '')
    note = (f'  <div class="alert alert--warning" role="note">{icon("clock", "alert__icon")}<div class="alert__body">'
            f'<p class="alert__title">{title}</p><p>{effect}Questions? '
            f'<a href="message-compose.html">Write to {e(m["entered_by"])}</a>.</p></div></div>\n')
    return tag, note


def entered_line(m: dict) -> str:
    """Who entered a match, and who edited it last if anyone did."""
    edited = (f' · last edited <time>{m["edited_at"]}</time> by <a href="#u">{e(m["edited_by"])}</a>'
              if m.get('edited_by') else '')
    return f'<p class="footnote">Entered <time>{m["entered_at"]}</time> by <a href="#u">{e(m["entered_by"])}</a>{edited}</p>'


def recording_line(m: dict) -> str:
    """The file on the game server, whose operator has it, so its name is no
    link; nothing for a match without one (the user, 2026-12-27)."""
    return (f'\n  <p class="footnote footnote--more">Recording on <bdi>{e(m["server"])}</bdi>: <bdi>{e(m["recording"])}</bdi></p>'
            if m.get('recording') else '')


def rates_players_only(m: dict) -> bool:
    """An official match of two sides, one without a league team, rates the
    players, when both sides have some (the user, 2026-10-10)."""
    return (m['type'] == 'official' and len(m['sides']) == 2 and colours_in(m['sides']) == 1
            and all(x['players'] for x in m['sides']))


def result_note(m: dict) -> str:
    """Under the result: what an official match did to the ratings."""
    sides = m['sides']
    if m['type'] == 'fun':
        return ''
    if all('old' in x for x in sides):
        swing = abs(sides[0]['new'] - sides[0]['old'])
        return f'Rating moved {swing} points for a full {m["duration"]}-minute match: what one team wins, the other loses.'
    if rates_players_only(m):
        return 'Only the players are rated, as one side has no league team. The match does not count in the season standings.'
    if len(sides) == 2:
        return 'Not rated: one side has no league team, and players are not recorded on both sides.'
    return f'Not rated: the league rates matches between two teams only. It decides later how matches with {len(sides)} teams count.'


def page_match(s, *, m: dict | None = None, between: list | None = None, filename: str = 'match.html',
               persona: str | None = None, head_actions: str = '', unread: int | None = None):
    """Match detail as the data proposal draws it (the user, 2026-10-27): the
    head with type, time, length, server and map; the result by place; the players
    per team; who entered and who edited it. head_actions holds management
    actions (edit, delete) for those allowed to use them; guests see none.
    Three or more teams use the same page: "3 teams" in the head, no ratings,
    and "not rated" said once, under the result."""
    m = m or d.MATCH
    between = d.MATCH_BETWEEN if between is None else between
    teams = len(m['sides'])
    note = result_note(m)
    count = f' <span class="tag">{teams} teams</span>' if teams > 2 else ''
    server_name = f' <span class="match__server">Server: <bdi>{e(m["server"])}</bdi></span>' if m.get('server') else ''
    map_name = f' <span class="match__map">Map: <bdi>{e(m["map"])}</bdi></span>' if m.get('map') else ''
    late_tag, late_note = late_entry(m)
    head_mod = ' match__head--with-actions' if head_actions else ''
    actions = f'\n    <div class="match__actions">{head_actions}</div>' if head_actions else ''
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="matches.html">Matches</a></li><li><span aria-current="page">Match #{m["id"]}</span></li></ol></nav>
<article class="match">
  <header class="match__head{head_mod}">
    <p class="match__meta">{type_tag(m["type"])}{count} <time datetime="{m["datetime"]}">{m["when"]}, {m["time"]}</time> <span class="match__duration">{m["duration"]} min</span>{server_name}{map_name}</p>
    <h1 class="match__headline">{headline(m["sides"])}</h1>{late_tag}{actions}
  </header>
  <section class="widget" aria-labelledby="standing-title">
    <h2 class="widget__title" id="standing-title">Result</h2>
    {standing(m["sides"])}
    {f'<p class="standing-note">{note}</p>' if note else ''}
  </section>
  <section class="widget" aria-labelledby="lineup-title">
    <h2 class="widget__title" id="lineup-title">Players</h2>
    {lineups(m["sides"])}
  </section>
{late_note}  {entered_line(m)}{recording_line(m)}
</article>
{matches_between(m["sides"], between)}'''
    return page(s, filename, html.unescape(re.sub('<[^>]+>', '', headline(m['sides']))), body, active='matches', persona=persona,
                page_class='match', unread=unread)


def page_match_referee(s):
    """Match detail as a referee sees it: editing is the page's main action
    (Mandarine, text only). Referees may not delete matches."""
    return page_match(s, filename='match-referee.html', persona='referee', head_actions=(
        '<a class="btn btn--primary" href="match-create.html">Edit</a>'))


def page_match_admin(s):
    """Match detail as an admin sees it: Edit stays the main action; delete is a
    danger button with its warning icon, kept at a distance."""
    return page_match(s, filename='match-admin.html', persona='admin', head_actions=(
        '<a class="btn btn--primary" href="match-create.html">Edit</a>'
        f'<a class="btn btn--danger" href="match-delete.html">{icon("trash-2", "btn__icon")}<span>Delete</span></a>'))


def is_rated(m: dict) -> bool:
    """Only a match of two teams that carry their ratings was rated."""
    return len(m['sides']) == 2 and all('old' in x for x in m['sides'])


def delete_effects(m: dict) -> list[str]:
    """What deleting this match does, and nothing it does not do."""
    sides = m['sides']
    return [text for applies, text in (
        (sides, 'The match disappears from the match list and from the pages of its teams and players.'),
        (is_rated(m), 'The ratings of its teams and players, and of all later matches, are recalculated as if it had never been played.'),
        (rates_players_only(m), 'The ratings of its players, and of all later matches, are recalculated as if it had never been played.'),
        (m['type'] == 'official' and len(sides) > 1 and not colours_in(sides), 'The standings of its season are counted again without it.'),
        (True, '<strong>The match cannot be restored.</strong>')) if applies]


def page_match_delete(s, *, m: dict | None = None, filename: str = 'match-delete.html'):
    """The page that asks before an admin deletes a match, as deactivating a
    team does: the match as the match list shows it and who entered it, then
    only what deleting this one does (the user, 2026-12-14). A match without
    results is on no list and changes no rating or standings, so only the last
    line is left."""
    m = m or d.MATCH
    sides, number = m['sides'], f'#{m["id"]}'
    played = when(m['datetime'].replace('Z', ':00Z'))
    if sides:
        rows = [(x['team'], x['score'], x['old'], x['new']) if is_rated(m) else (x['team'], x['score']) for x in sides]
        about = match_table('The match you are about to delete', [(m['id'], re.sub('<[^>]+>', '', played), m['type'], rows)])
    else:
        about = f'  <p>Played on <span class="nobr">{played}</span>. No results recorded for this match.</p>'
    items = ''.join(f'\n    <li>{text}</li>' for text in delete_effects(m))
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="matches.html">Matches</a></li><li><a href="match-admin.html">Match {number}</a></li><li><span aria-current="page">Delete</span></li></ol></nav>
<header class="page-head"><h1 class="page-head__title">Delete match {number}?</h1></header>
<div class="deactivate">
<div class="confirm__about">
{about}
  {entered_line(m)}
</div>
<section class="widget confirm" aria-labelledby="what">
  <h2 class="widget__title" id="what">What happens</h2>
  <ul class="confirm__list">{items}
  </ul>
  <p class="confirm__why">Only a detail wrong? <a href="match-create.html">Edit the match</a> instead.</p>
  <form action="#" method="post">
    <div class="form-actions">
      {submit_button(f'Delete match {number}', 'Deleting…', 'danger')}
      <a class="btn btn--quiet" href="match-admin.html">Cancel</a>
    </div>
    {send_lines('Deleting…', fields=False)}
  </form>
</section>
</div>'''
    return page(s, filename, f'Delete match {number}?', body, active='matches', persona='admin')


def page_match_delete6(s):
    return page_match_delete(s, m=d.MATCH6, filename='match-delete-6.html')


def page_match_delete_no_results(s):
    return page_match_delete(s, m=d.MATCH_NO_RESULTS, filename='match-delete-no-results.html')


def add_team_row(count: int, limit: int | None = None) -> str:
    """"Add a team" below the teams (the user, 2026-12-15): no limit unless the
    league sets one. At the limit only the line is left, no button, not even a
    disabled one: the line says why. The official card says what the teams
    count toward, so no hint stands here."""
    if limit is not None and count >= limit:
        return f'<div class="add-team"><p class="field__hint">A match can have at most {limit} teams.</p></div>'
    return '<div class="add-team"><button class="btn btn--secondary" type="button">Add a team</button></div>'


def official_text(sides: int, colours: int) -> str:
    """What an official match counts toward, by its sides and those of them
    without a league team (the user, 2026-12-15 and 2026-12-26)."""
    if colours == sides:
        return 'Needs at least one league team.'
    if colours:
        return ('Counts only for the ratings of the players you enter, as one side has no league team.' if sides == 2
                else 'Does not count toward ratings or the season standings.')
    return ('Counts toward the team and player ratings.' if sides == 2
            else 'Counts toward the season standings. Matches with more than two teams are not rated.')


FORM_REFUSED = ('Nothing was saved: this form had expired. Everything you entered is still here, '
                'so send the form again.')


def form_refused_summary() -> str:
    """The summary when the website refused the whole form and no field (the
    user, 2026-10-31). It takes the focus, so a screen reader reads it at once;
    the alert sits inside it, to keep it from being read twice. One text for
    every form."""
    return (f'<div class="alert alert--error" tabindex="-1" autofocus>{icon("circle-alert", "alert__icon")}'
            '<div class="alert__body" role="alert"><p class="alert__title">1 problem needs your attention</p>'
            f'<p>{FORM_REFUSED}</p></div></div>')


def field_error_summary(entries: list[tuple[str, str]], focus: bool = True) -> str:
    """The summary of a form refused for its fields: each field's label, then
    its own message unchanged, as a link to it. It has the focus, as when the
    whole form was refused; the alert sits inside it, to keep it from being
    read twice (the user, 2026-12-10). `entries` are (field id, "Label: message");
    without `focus` for the design system's sample, which must not take it."""
    count = f'{len(entries)} problem needs your attention' if len(entries) == 1 else f'{len(entries)} problems need your attention'
    links = ''.join(f'<p><a href="#{e(field)}">{e(text)}</a></p>' for field, text in entries)
    attrs = ' tabindex="-1" autofocus' if focus else ''
    return (f'<div class="alert alert--error"{attrs}>{icon("circle-alert", "alert__icon")}'
            f'<div class="alert__body" role="alert"><p class="alert__title">{count}</p>{links}</div></div>')


NO_TEAM = 'none'


def page_match_create(s, *, refused: bool = False, edit: dict | None = None, limit: int | None = None,
                      filename: str | None = None, back: str = 'match.html',
                      start: bool = False, colour: bool = False, new_map: bool = False):
    """Entering a result with a field error: team 2 is team 1 again. With
    refused, the website refused the whole form instead (it had expired): the
    form comes back as entered, with the summary on top. With edit, the form
    of a stored match, its teams as they were saved; limit is the league's
    most teams per match, None for no limit. start is the empty form: no
    team is chosen, so a forgotten field is noticed. With colour, side 1 has no
    league team and its colour was forgotten (the user, 2026-12-26). With
    new_map, "Another map…" is chosen and its name was forgotten (the user,
    2026-12-27)."""
    teams = [t[0] for t in d.TEAMS]

    def team_options(sel):
        choices = [('', 'Choose a team'), (NO_TEAM, 'No league team')] + [(t, t) for t in teams]
        return ''.join(f'<option value="{e(v)}"{" selected" if v == sel else ""}>{e(t)}</option>' for v, t in choices)

    colors = [('red', 'Red'), ('green', 'Green'), ('blue', 'Blue'), ('purple', 'Purple'), ('rogue', 'Rogue')]

    def color_radios(n, sel):
        return ''.join(
            f'<label class="color-choice"><input type="radio" name="color{n}" value="{c}"{" checked" if c == sel else ""}>'
            f'<i class="swatch" data-color="{c}" aria-hidden="true"></i><span>{lbl}</span></label>' for c, lbl in colors)

    def players(n, team, chosen, query=None):
        """The player picker: with the field open, members of the chosen team
        come first; everyone else is found by typing."""
        if query is None:
            return picker(f'players{n}', 'Players', chosen, hint='Only needed for player ratings and disputes.',
                          optional=True)
        members = d.TEAM_MEMBERS.get(team, [])
        hits = picker_search(query, exclude=chosen)
        groups = [(f'Members of {team}', [h for h in hits if h in members]),
                  ('Other players', [h for h in hits if h not in members][:4])]
        return picker(f'players{n}', 'Players', chosen, query=query, groups=groups,
                      hint='Only needed for player ratings and disputes.', optional=True)

    def side_form(n, team, score, color, checked, error=None, query=None, count=2, color_error=None):
        err_cls = ' has-error' if error else ''
        err = (f'<p class="field__error" id="team{n}-error">{icon("circle-alert", "field__error-icon")}{error}</p>' if error else '')
        described = f' aria-describedby="team{n}-error" aria-invalid="true"' if error else ''
        color_err = (f'<p class="field__error">{icon("circle-alert", "field__error-icon")}{color_error}</p>' if color_error else '')
        return f'''<fieldset class="side-form">
  <legend class="side-form__legend">Team {n}</legend>
  <div class="side-form__row">
    <div class="field field--grow{err_cls}"><label class="field__label" for="team{n}">Team</label>
      <select class="select" id="team{n}" required{described}>{team_options(team)}</select>{err}</div>
    <div class="field field--score"><label class="field__label" for="score{n}">Score</label>
      <input class="input input--num" id="score{n}" type="number" required inputmode="numeric" value="{score}"></div>
  </div>
  <fieldset class="field choice-row{' has-error' if color_error else ''}" id="color{n}"><legend class="field__label">Team color</legend><div class="color-choices">{color_radios(n, color)}</div>{color_err}
    <p class="field__hint">Optional for a league team. Without one, the color is the side’s name.</p></fieldset>
  {players(n, team, checked, query)}
  {f'<button class="btn btn--secondary btn--small" type="button">Remove team {n}</button>' if count > 2 else ''}
</fieldset>'''

    no_map_name = 'Enter the name of the map, or choose “Not known”.'
    chosen_map = '/' if new_map else edit.get('map', '') if edit else '' if start or colour else 'hix'
    map_options = ''.join(f'<option value="{e(v)}"{" selected" if v == chosen_map else ""}>{e(t)}</option>'
                          for v, t in [('', 'Not known')] + [(m, m) for m in d.MAPS] + [('/', 'Another map…')])
    chosen_server = edit.get('server', '') if edit else '' if start or colour else 'Owl CTF'
    server_options = ''.join(f'<option value="{e(v)}"{" selected" if v == chosen_server else ""}>{e(t)}</option>'
                             for v, t in [('', 'Not known')] + [(n, n) for _, n, _ in d.SERVERS_ONLINE])
    map_error = (f'<p class="field__error" id="map-name-error">{icon("circle-alert", "field__error-icon")}{no_map_name}</p>' if new_map else '')
    map_described = 'map-name-error map-name-hint" aria-invalid="true' if new_map else 'map-name-hint'

    no_color = 'Choose a color: this side has no league team.'
    summary = ('' if edit or start else field_error_summary([('map-name', f'Name of the map: {no_map_name}')]) if new_map else
               field_error_summary([('color1', f'Team color 1: {no_color}')]) if colour else form_refused_summary() if refused else
               field_error_summary([('team2', 'Team 2: Choose a team other than team 1.')]))
    if edit:
        count = len(edit['sides'])
        sides = ''.join(side_form(n, x['team'], x['score'], x['color'], list(x['players']), count=count)
                        for n, x in enumerate(edit['sides'], start=1))
    elif refused or new_map:
        sides = (side_form(1, "Treutel-Olson", 5, "red", ["candido.herzog", "vhackett", "player"]) +
                 side_form(2, "Leffler-Stark", 3, "green", ["Løkke", "Mirabelle"]))
    elif start:
        sides = side_form(1, '', '', None, []) + side_form(2, '', '', None, [])
    elif colour:
        sides = (side_form(1, NO_TEAM, 8, None, ['Kreuzfeuer', 'Łukasz.W'], color_error=no_color) +
                 side_form(2, 'Corwin Ltd', 4, 'green', ['Ştefan.P', 'Zoë_K']))
    else:
        sides = (side_form(1, "Treutel-Olson", 5, "red", ["candido.herzog", "vhackett", "player"], query="t") +
                 side_form(2, "Treutel-Olson", 3, "green", [], error="Choose a team other than team 1."))
    if not edit:
        count = 2
    # The stored moment as the field takes it: "2026-09-27T18:00Z" -> "2026-09-27T18:00".
    played = edit['datetime'].rstrip('Z') if edit else '2026-09-26T19:30'
    if edit:
        number = edit['id']
        heading = f'Edit match #{number}'
        trail = ('<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="matches.html">Matches</a></li>'
                 f'<li><a href="{back}">Match #{number}</a></li><li><span aria-current="page">Edit</span></li></ol></nav>')
        save = 'Save changes'
    else:
        heading = 'Enter a match result'
        trail = ('<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="matches.html">Matches</a></li>'
                 '<li><span aria-current="page">New match</span></li></ol></nav>')
        save = 'Save result'
    body = f'''
{trail}
{page_head(heading)}
<form class="form" action="#" novalidate>
  {summary}
  <fieldset class="form-section">
    <legend class="form-section__legend">Time, server, and map</legend>
    <div class="form-row">
      <div class="field field--grow"><label class="field__label" for="when">Date and time <span class="field__unit">UTC</span></label>
        <input class="input" id="when" type="datetime-local" required value="{played}"></div>
      <div class="field"><label class="field__label" for="duration">Duration</label>
        <select class="select" id="duration" required><option>15 minutes</option><option>20 minutes</option><option selected>30 minutes</option><option>45 minutes</option></select></div>
    </div>
    <div class="field server-choice"><label class="field__label" for="server">Server <span class="field__optional">optional</span></label>
      <select class="select" id="server">{server_options}</select></div>
    <div class="map-choice">
      <div class="field"><label class="field__label" for="map">Map <span class="field__optional">optional</span></label>
        <select class="select" id="map">{map_options}</select></div>
      <div class="field map-choice__name{' has-error' if new_map else ''}"><label class="field__label" for="map-name">Name of the map</label>
        <input class="input" id="map-name" type="text" required autocapitalize="none" autocorrect="off" spellcheck="false" aria-describedby="{map_described}">
        {map_error}<p class="field__hint" id="map-name-hint">As the game server names it, such as “hix”.</p></div>
    </div>
  </fieldset>
  <fieldset class="form-section">
    <legend class="form-section__legend">Type</legend>
    <div class="choice-cards">
      <label class="choice-card"><input type="radio" name="type" checked><span class="choice-card__title">Official match</span><span class="choice-card__text">{official_text(count, 1 if colour else 0)}</span></label>
      <label class="choice-card"><input type="radio" name="type"><span class="choice-card__title">Fun match</span><span class="choice-card__text">Just for fun — ratings stay untouched.</span></label>
    </div>
    <p class="field__hint">Changing the type of an existing match recalculates all later ratings.</p>
  </fieldset>
  <div class="sides-form" role="group" aria-label="Teams and scores">
    {sides}
  </div>
  {add_team_row(count, limit)}
  <div class="form-actions">
    {submit_button(save, 'Saving…')}
    <a class="btn btn--quiet" href="{back}">Cancel</a>
  </div>
  {send_lines('Saving…')}
</form>'''
    name = filename or ('match-create-refused.html' if refused else 'match-create-start.html' if start
                        else 'match-create-colour.html' if colour else 'match-create-map.html' if new_map else 'match-create.html')
    return page(s, name, heading, body, active='matches', persona='referee')


def page_match_create_refused(s):
    return page_match_create(s, refused=True)


def page_match_create_start(s):
    return page_match_create(s, start=True)


def page_match_create_colour(s):
    return page_match_create(s, colour=True)


def page_match_create_map(s):
    return page_match_create(s, new_map=True)


def page_match_edit3(s):
    """A match of three teams being corrected: each team ends with its own
    "Remove team N", and the official card says what the match counts toward."""
    return page_match_create(s, edit=d.MATCH3, filename='match-edit-3.html', back='match-3.html')


def page_match_edit_limit(s):
    """The six-team match in a league that allows six teams at most: "Add a
    team" is gone, the line says why."""
    return page_match_create(s, edit=d.MATCH6, limit=6, filename='match-edit-limit.html', back='match-6.html')


def page_messages(s, *, filename: str = 'messages.html', inbox: list | None = None):
    """The inbox; the Inbox tab counts the unread messages, and says nothing
    while every message is read (the user, 2026-10-29)."""
    inbox = d.INBOX if inbox is None else inbox
    unread_n = unread_count(inbox)
    items = ''.join(f'''<li class="message-item{" is-unread" if unread else ""}">
  <a class="message-item__link" href="message.html">
    {avatar_with_picture(frm)}
    <span class="message-item__main">
      <span class="message-item__top"><span class="message-item__from">{e(frm)}</span>{f'<span class="message-item__to">to team {e(team)}</span>' if team else ''}<time class="message-item__time">{when}</time></span>
      <span class="message-item__subject">{'<span class="visually-hidden">Unread: </span>' if unread else ''}{e(subj)}{'<span class="unread-dot" aria-hidden="true"></span>' if unread else ''}</span>
      <span class="message-item__snippet">{e(snip)}</span>
    </span>
  </a>
</li>''' for frm, subj, snip, when, unread, team in inbox)
    count = f' <span class="count">{unread_n}<span class="visually-hidden"> unread</span></span>' if unread_n else ''
    body = f'''
{page_head("Messages", actions='<a class="btn btn--primary" href="message-compose.html">New message</a>')}
<nav class="folder-tabs" aria-label="Folders">
  <a class="folder-tab" href="messages.html" aria-current="page">{icon("inbox", "folder-tab__icon")}Inbox{count}</a>
  <a class="folder-tab" href="#sent">{icon("send", "folder-tab__icon")}Sent</a>
</nav>
<ul class="message-list">{items}</ul>'''
    return page(s, filename, 'Messages', body, active=None, persona='player', unread=unread_n)


def page_messages_all_read(s):
    read = [(f, subj, snip, when, False, team) for f, subj, snip, when, _, team in d.INBOX]
    return page_messages(s, filename='messages-all-read.html', inbox=read)


# The website's own host: links to it open here (the user, 2026-11-07).
SITE = 'https://owl-league.example'
_SITE_HOST = 'owl-league.example'
# Typographic quotes, angle brackets and direction marks end an address as a space does.
_WEB_ADDRESS = re.compile(r'https?://[^\s<>"\u201c\u201d\u2018\u2019\u00ab\u00bb\u200e\u200f\u202a-\u202e\u2066-\u2069]+')
_TRAILING = '.,;:!?\'\u2026'


def _address_end(url: str) -> str:
    """Punctuation right after an address is not part of it; a closing
    bracket is, when the address opened it (as GitHub's extended autolinks:
    https://github.github.com/gfm/#extended-autolink-path-validation)."""
    while url:
        last = url[-1]
        if last in _TRAILING or (last == ')' and url.count(')') > url.count('(')) \
                or (last == ']' and url.count(']') > url.count('[')):
            url = url[:-1]
        else:
            break
    return url


def _is_this_site(url: str) -> bool:
    """This website by its exact host, with http or https; "www." is another
    host (the user, 2026-11-07). The address itself stays as written."""
    return (urlsplit(url).hostname or '').lower() == _SITE_HOST


def user_text(text: str) -> str:
    """Text a person wrote, escaped, with its web addresses as links (the
    user, 2026-11-07). An address of this website opens here; one of another
    site carries the external symbol, says so to screen readers, and opens a
    new tab. Only http(s): no javascript:, mailto: or bare www. The symbol
    sticks to the address's last character, so it never starts a line."""
    out, last = [], 0
    for match in _WEB_ADDRESS.finditer(text):
        url = _address_end(match.group(0))
        out.append(e(text[last:match.start()]))
        if _is_this_site(url):
            out.append(f'<a href="{e(url)}">{e(url)}</a>')
        else:
            out.append(external_link(url, url))
        last = match.start() + len(url)
    out.append(e(text[last:]))
    return ''.join(out)


def page_message(s, *, filename: str = 'message.html', m: dict | None = None, persona: str = 'player'):
    """A message. One from the league (m['league']) has the owl and no
    person as sender, a body that may link, no Reply, and says so (all nine
    players and admins, the user, 2026-10-29)."""
    m = d.MESSAGE if m is None else m
    league = m.get('league', False)
    to = ''.join(f'<li><a class="recipient" href="#u">{avatar(u)}{callsign(u)}</a></li>' for u in m['to_users'])
    to += ''.join(f'<li><a class="recipient recipient--team" href="#team">{icon("users", "recipient__icon")}<span>{e(t)} <span class="recipient__kind">team</span></span></a></li>' for t in m['to_teams'])
    thread = ''.join(f'''<li class="thread-item"><a class="thread-item__link" href="#m">
      <span class="thread-item__from">{avatar(f)}{e(f)}</span><span class="thread-item__subject">{e(subj)}</span><time class="thread-item__time">{when}</time>
      <span class="thread-item__snippet">{e(txt)}</span></a></li>''' for f, subj, when, txt in m['thread'])
    paras = ''.join('<p>' + (p if league else user_text(p).replace('\n', '<br>')) + '</p>' for p in m['body'])
    sender = (f'<span class="recipient"><img class="avatar avatar--img" src="../img/owl-favicon.svg" alt="" width="36" height="36">{e(m["from"])}</span>'
              if league else f'<a class="recipient" href="#u">{avatar(m["from"])}{callsign(m["from"])}</a>')
    replies = '' if league else '<a class="btn btn--primary" href="message-reply.html">Reply</a>\n    '
    # Only when someone else took part (the user, 2026-12-12).
    if not league and (m['to_teams'] or len(m['to_users']) > 1):
        replies += '<a class="btn btn--secondary" href="message-reply.html">Reply to all</a>\n    '
    automatic = ('<p class="message__automatic muted">An automatic message from the league; replies are not possible.</p>\n  '
                 if league else '')
    thread_section = f'''
<section class="thread" aria-labelledby="thread-title">
  <h2 class="section-title" id="thread-title">Earlier in this conversation</h2>
  <ol class="thread__list">{thread}</ol>
</section>''' if m['thread'] else ''
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="messages.html">Messages</a></li><li><a href="messages.html">Inbox</a></li><li><span aria-current="page">Message</span></li></ol></nav>
<article class="message">
  <header class="message__head">
    <h1 class="message__subject">{e(m["subject"])}</h1>
    <dl class="message__meta">
      <div><dt>From</dt><dd>{sender}</dd></div>
      <div><dt>To</dt><dd><ul class="recipient-list">{to}</ul></dd></div>
      <div><dt>Sent</dt><dd><time>{m["sent"]}</time></dd></div>
    </dl>
  </header>
  <div class="message__body user-content">{paras}</div>
  {automatic}<div class="message__actions">
    {replies}<a class="btn btn--danger" href="#delete">{icon("trash-2", "btn__icon")}<span>Delete</span></a>
  </div>
</article>{thread_section}'''
    return page(s, filename, m['subject'], body, active=None, persona=persona)


def page_message_invitation(s):
    """The private message a new invitation sends, from the inviter (the
    user, 2026-11-06): its address of this website is a link that opens
    here (the user, 2026-11-07)."""
    m = {'subject': 'candido.herzog invited you to Treutel-Olson', 'from': 'candido.herzog',
         'to_users': ['blinkfast'], 'to_teams': [], 'sent': 'Fri, 25 Sep 2026, 21:10 UTC', 'thread': [],
         'body': ['candido.herzog invited you to Treutel-Olson. The invitation expires on Fri, 9 Oct 2026, 23:10 UTC+2.',
                  f'To accept or decline, open the team page:\n{SITE}/teams/12/show#invitation']}
    return page_message(s, filename='message-invitation.html', m=m, persona='blinkfast')


def page_message_invitation_ended(s):
    """The league tells Løkke that the invitation expired without an answer;
    the captain gets the message too when someone else invited. The subject
    says what happened (the user, 2026-11-05). A declined invitation comes
    from the player who declined, so the inviter can answer them (the user,
    2026-12-12)."""
    m = {'league': True, 'subject': 'Your invitation to blinkfast expired', 'from': d.LEAGUE,
         'to_users': ['Løkke'], 'to_teams': [], 'sent': 'Sun, 27 Sep 2026, 20:00 UTC', 'thread': [],
         'body': [f'Your invitation to {player_link("blinkfast")} for {team_link("Leffler-Stark")} expired after {d.INVITATION_DAYS} days '
                  'without an answer. You can invite them again from their page.']}
    return page_message(s, filename='message-invitation-ended.html', m=m, persona='Løkke')


# --------------------------------------------------------------------------
# Picker: choose players or teams (message recipients, match participants)
# --------------------------------------------------------------------------
# The markup uses the DOM classes of Tom Select (symfony/ux-autocomplete), so the
# CSS can move to the app unchanged: .ts-wrapper > .ts-control (chips + input)
# and .ts-dropdown > .ts-dropdown-content (listbox). picker__* classes style
# what goes inside a chip or an option.

PLAYER_TEAM = {p[0]: p[1] for p in d.PLAYERS}
PLAYER_HINT = 'Type a callsign. You can add several players.'
TO_HINT = 'Type a callsign or a team name. Every member of a chosen team gets their own copy.'


def team_search(query: str, exclude=()) -> list:
    q = query.casefold()
    hits = [t[0] for t in d.TEAMS if q in t[0].casefold() and t[0] not in exclude]
    return sorted(hits, key=lambda n: (n.casefold() != q, not n.casefold().startswith(q), n.casefold()))


def to_groups(query: str, chosen=()) -> list:
    """Suggestions of the "To" picker: players first, then teams."""
    return [('Players', picker_search(query, exclude=chosen)[:4], 'player'),
            ('Teams', team_search(query, exclude=chosen)[:3], 'team')]


def _highlight(name: str, query: str) -> str:
    i = name.casefold().find(query.casefold()) if query else -1
    if i < 0:
        return e(name)
    end = i + len(query)
    return f'{e(name[:i])}<span class="highlight">{e(name[i:end])}</span>{e(name[end:])}'


def picker_search(query: str, exclude=(), among=None) -> list:
    """Players matching the query: the exact callsign first, then those starting
    with it, then those containing it; alphabetical within each step."""
    q = query.casefold()
    names = [p[0] for p in d.PLAYERS] if among is None else list(among)
    hits = [n for n in names if q in n.casefold() and n not in exclude]
    return sorted(hits, key=lambda n: (n.casefold() != q, not n.casefold().startswith(q), n.casefold()))


def picker_chip(name: str, kind: str = 'player') -> str:
    lead = avatar(name) if kind == 'player' else icon('users', 'picker__team-icon')
    extra = '<span class="picker__kind">team</span>' if kind == 'team' else ''
    remove = f'<button class="remove" type="button" tabindex="-1" aria-label="Remove {e(name)}">{icon("x", "remove__icon")}</button>'
    return f'<div class="item" data-ts-item>{lead}<span class="picker__name">{e(name)}</span>{extra}{remove}</div>'


def picker_option(name: str, query: str, pid: str, *, kind: str = 'player', active: bool = False) -> str:
    if kind == 'player':
        lead, meta = avatar(name), e(PLAYER_TEAM.get(name) or 'no team')
    else:
        lead, meta = icon('users', 'picker__team-icon'), f'{d.TEAM_SIZES.get(name, 0)} members'
    cls = 'option active' if active else 'option'
    selected = 'true' if active else 'false'
    return (f'<div class="{cls}" role="option" id="{pid}" aria-selected="{selected}" data-selectable>'
            f'{lead}<span class="picker__text"><span class="picker__name">{_highlight(name, query)}</span>'
            f'<span class="picker__meta">{meta}</span></span></div>')


def picker(fid: str, label: str, chips=(), *, kind: str = 'player', query: str = '', groups=None,
           status: str = '', hint: str = '', error: str = '', optional: bool = False, focused: bool = False) -> str:
    """One picker field. `groups` is a list of (header or None, [names]); passing
    it opens the listbox. `status` adds a line below the options, such as
    "Searching…" or "No player matches …"."""
    is_open = groups is not None or bool(status)
    wrap = ['ts-wrapper', 'multi', 'plugin-remove_button']
    if chips:
        wrap.append('has-items')
    if focused or is_open:
        wrap += ['focus', 'input-active']
    if is_open:
        wrap.append('dropdown-active')

    active_id = ''
    dropdown = ''
    if is_open:
        body = ''
        n = 0
        for group in groups or []:
            header, names = group[0], group[1]
            group_kind = group[2] if len(group) > 2 else kind
            opts = ''
            for name in names:
                pid = f'{fid}-opt-{n}'
                active_id = active_id or pid
                opts += picker_option(name, query, pid, kind=group_kind, active=pid == active_id)
                n += 1
            if header:
                gid = f'{fid}-grp-{n}'
                body += (f'<div class="optgroup" role="group" aria-labelledby="{gid}">'
                         f'<div class="optgroup-header" id="{gid}">{e(header)}</div>{opts}</div>')
            else:
                body += opts
        if status:
            cls = 'no-results' if status.startswith('No ') else 'loading'
            body += f'<div class="{cls}" role="status">{e(status)}</div>'
        dropdown = (f'<div class="ts-dropdown multi plugin-remove_button">'
                    f'<div class="ts-dropdown-content" role="listbox" id="{fid}-listbox" '
                    f'aria-labelledby="{fid}-label">{body}</div></div>')

    attrs = [f'aria-expanded="{"true" if is_open else "false"}"', f'aria-controls="{fid}-listbox"',
             f'aria-labelledby="{fid}-label"']
    if active_id:
        attrs.append(f'aria-activedescendant="{active_id}"')
    described = ' '.join(x for x in (f'{fid}-error' if error else '', f'{fid}-hint' if hint else '') if x)
    if described:
        attrs.append(f'aria-describedby="{described}"')
    if not optional:
        attrs.append('aria-required="true"')
    if error:
        attrs.append('aria-invalid="true"')
    combo = (f'<input class="ts-input" id="{fid}" type="text" autocomplete="off" enterkeyhint="done" autocapitalize="none" autocorrect="off" spellcheck="false" '
             f'role="combobox" aria-haspopup="listbox" {" ".join(attrs)} value="{e(query)}">')
    items = ''.join(picker_chip(*c) if isinstance(c, tuple) else picker_chip(c, kind) for c in chips)
    opt = ' <span class="field__optional">optional</span>' if optional else ''
    err = f'<p class="field__error" id="{fid}-error">{icon("circle-alert", "field__error-icon")}{error}</p>' if error else ''
    h = f'<p class="field__hint" id="{fid}-hint">{hint}</p>' if hint else ''
    return (f'<div class="field picker{" has-error" if error else ""}">'
            f'<label class="field__label" id="{fid}-label" for="{fid}">{label}{opt}</label>'
            f'<div class="{" ".join(wrap)}"><div class="ts-control">{items}{combo}</div>{dropdown}</div>'
            f'{err}{h}</div>')


def page_message_compose(s, *, reply: bool = False, refused: bool = False, state: str | None = None,
                         filename: str | None = None):
    """New message, or a reply with its recipients filled in. One "To" field
    takes players and teams; suggestions come in two groups. With refused, the
    website refused the whole new message (it had expired): it comes back as
    typed, with the summary on top."""
    m = d.MESSAGE
    if reply:
        viewer = 'player'
        chosen = [p for p in [m['from'], *m['to_users']] if p != viewer] + [(t, 'team') for t in m['to_teams']]
        to_field = picker('to', 'To', chosen, hint=TO_HINT)
        subject = f'Re: {m["subject"]}'
        crumbs = ('<li><a href="messages.html">Messages</a></li><li><a href="messages.html">Inbox</a></li>'
                  '<li><a href="message.html">Message</a></li><li><span aria-current="page">Reply</span></li>')
        title = 'Reply'
        paras = ''.join(f'<p>{e(p)}</p>' for p in m['body'])
        quoted = f'''<details class="quoted">
  <summary class="quoted__summary"><span class="quoted__label">Replying to</span><span class="quoted__from">{avatar(m["from"])}{e(m["from"])}</span><span class="quoted__subject">{e(m["subject"])}</span>{icon("chevron-down", "quoted__toggle")}</summary>
  <div class="quoted__body"><p class="quoted__meta"><time>{m["sent"]}</time></p><div class="user-content">{paras}</div></div>
</details>'''
        cancel = 'message.html'
    else:
        query = 'k'
        chosen = ['Løkke']
        to_field = (picker('to', 'To', ['Løkke', ('Treutel-Olson', 'team')], hint=TO_HINT) if refused else
                    picker('to', 'To', chosen, query=query, groups=to_groups(query, chosen), hint=TO_HINT))
        subject = 'Rematch on Saturday?'
        crumbs = '<li><a href="messages.html">Messages</a></li><li><span aria-current="page">New message</span></li>'
        title = 'New message'
        quoted = ''
        cancel = 'messages.html'
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol>{crumbs}</ol></nav>
{page_head(title)}
{quoted}
<form class="form compose" action="#" novalidate>
  {form_refused_summary() if refused else ''}
  <div class="form-section">
    {to_field}
    <div class="field"><label class="field__label" for="subject">Subject</label>
      <input class="input" id="subject" maxlength="255" required value="{e(subject)}"></div>
    <div class="field"><label class="field__label" for="content">Text</label>
      <textarea class="input input--area" id="content" rows="10" required>{e(COMPOSE_TYPED) if refused or state else ''}</textarea></div>
  </div>
  <div class="form-actions">
    {submit_button('Send', 'Sending…', state=state)}
    <a class="btn btn--quiet" href="{cancel}">Cancel</a>
  </div>
  {send_lines('Sending…', state)}
</form>'''
    name = filename or ('message-reply.html' if reply else 'message-compose-refused.html' if refused else 'message-compose.html')
    return page(s, name, title, body, active=None, persona='player', page_class='message-compose')


# What "player" typed before the website refused the form.
COMPOSE_TYPED = '''Hi Løkke, hi team,

we would like a rematch on Saturday, 19:30 UTC on Owl CTF. Standard rules, 30 minutes, official match.

Does that work for you? If not, name a time on Sunday.

Cheers, player'''


def page_message_compose_sending(s):
    return page_message_compose(s, state='sending', filename='message-compose-sending.html')


def page_message_compose_offline(s):
    return page_message_compose(s, state='offline', filename='message-compose-offline.html')


def page_message_reply(s):
    return page_message_compose(s, reply=True)


def page_message_compose_refused(s):
    return page_message_compose(s, refused=True)


def page_news(s):
    items = ''.join(f'''<article class="news-item">
  <header><h2 class="news-item__title"><a href="#n">{e(t)}</a></h2><p class="news-item__meta"><time datetime="{iso}">{date} 2026</time> · by {e(a)}</p></header>
  <div class="user-content">{shift_headings(body, 2)}</div>
</article>''' for t, date, iso, a, body in d.NEWS_ARCHIVE)
    body = f'''{page_head("News")}<div class="news-list">{items}</div>'''
    return page(s, 'news.html', 'News', body, active='news')


ORDINAL = {1: '1st', 2: '2nd', 3: '3rd'}


def callsign(name: str) -> str:
    """A callsign that may break at its own seams: after "." or "_", and before
    a capital that follows a small letter, with three letters or more on each
    side. <wbr> adds no sign, so a copied callsign stays exact. Six of nine
    wanted every rating in view, all nine the seams first (the user, 2026-10-31)."""
    cuts = sorted({i + 1 for i, ch in enumerate(name[:-1]) if ch in '._'}
                  | {i for i in range(1, len(name)) if name[i].isupper() and name[i - 1].islower()})
    letters = lambda s: sum(ch.isalnum() for ch in s)
    out, start = [], 0
    for cut in cuts:
        if letters(name[start:cut]) >= 3 and letters(name[cut:]) >= 3:
            out.append(name[start:cut])
            start = cut
    return '<wbr>'.join(e(p) for p in out + [name[start:]])


def team_name(name: str) -> str:
    """A team name for running text: never breaks at its own hyphen ("Leffler-/Stark")."""
    return ' '.join(f'<span class="nobr">{e(w)}</span>' if '-' in w else e(w) for w in name.split(' '))


def team_link(name: str) -> str:
    """A team name in running text: a link on its first mention, so it reads
    as a name whatever it says (the user, 2026-11-06)."""
    href = 'team.html' if name == d.YOUR_TEAM['team'] else '#team'
    return f'<a href="{href}">{team_name(name)}</a>'


def player_link(name: str) -> str:
    """A callsign in running text, a link on its first mention, as team_link."""
    href = {d.PLAYER_NEW['name']: 'player-new.html', d.PLAYER_PAGE['name']: 'player.html',
            d.PLAYER_MANY_MATCHES['name']: 'player-many-matches.html'}.get(name, '#u')
    return f'<a href="{href}">{e(name)}</a>'


def headline(sides) -> str:
    """The result as a sentence, for any number of teams. Two and three teams
    name every team. From four teams on a list of every team blurred names
    with commas and "and", so a team is named only where it holds its place
    alone, or where two share the win; otherwise the teams are counted (nine
    people chose so, 2026-10-27). The score never breaks across lines."""
    ranked = sorted(sides, key=lambda x: -x['score'])
    scores = [x['score'] for x in ranked]
    names = [team_name(x['team']) for x in ranked]
    teams, top = len(ranked), scores.count(scores[0])

    def score(*points, brackets=False) -> str:
        text = '–'.join(num(n) for n in points)
        return f'<span class="nobr">{f"({text})" if brackets else text}</span>'

    if teams > 3:
        if top == teams:
            return f'All {teams} teams drew, {num(scores[0])} each'
        behind = teams - top
        rest = names[top] if behind == 1 else f'{behind} other teams'
        if top == 2:
            return f'{names[0]} and {names[1]} shared the win {score(scores[0], scores[1])} ahead of {rest}'
        if top > 2:
            return f'{top} teams shared the win {score(scores[0], scores[top])} ahead of {rest}'
        if scores.count(scores[1]) == 1:
            return f'{names[0]} won {score(scores[0], scores[1])} ahead of {names[1]} and {teams - 2} other teams'
        return f'{names[0]} won {score(scores[0], scores[1])} ahead of {teams - 1} other teams'
    if top == teams:
        return f'{" and ".join(names)} drew {score(*scores)}'
    if top > 1:
        return f'{" and ".join(names[:top])} shared the win {score(*scores, brackets=True)}'
    if teams == 2:
        return f'{names[0]} beat {names[1]} {score(*scores)}'
    return f'{names[0]} won ahead of {", ".join(names[1:-1])} and {names[-1]} {score(*scores, brackets=True)}'


def page_match3(s):
    """A match of three teams on the match page (the user, 2026-10-27; nine
    players and admins chose it over the proposal's page)."""
    return page_match(s, m=d.MATCH3, between=d.MATCH3_BETWEEN, filename='match-3.html')


def page_match6(s):
    """A match of six teams from the data proposal, with the decisions of
    2026-10-27: a shared 4th, a team without a colour, no players recorded."""
    return page_match(s, m=d.MATCH6, between=d.MATCH6_BETWEEN, filename='match-6.html')


def page_match_big_numbers(s):
    """Big numbers on a match page: a 45-minute match won 27:25, ratings far
    from the start, seen by "player" with 120 unread, so the inbox says
    "99+" (the user, 2026-11-05)."""
    return page_match(s, m=d.MATCH_BIG, between=[], filename='match-big-numbers.html', persona='player', unread=120)


def page_match6_long(s):
    """The six-team match with long team names: a name keeps its own hyphen
    while it fits its line, else it breaks after it, and anywhere as a last
    resort (all nine chose it, the user, 2026-10-31)."""
    return page_match(s, m=d.MATCH6_LONG, between=[], filename='match-6-long.html')


def page_match_late(s):
    """A match entered 12 days after it was played (the demo data's #6)."""
    return page_match(s, m=d.MATCH_LATE, between=d.MATCH_LATE_BETWEEN, filename='match-late.html')


def page_match_colour(s):
    """An official match of a side without a league team against a team."""
    return page_match(s, m=d.MATCH_COLOUR, between=[], filename='match-colour.html')


def page_match_colour_fun(s):
    """Colour against colour: a fun match with no league team at all."""
    return page_match(s, m=d.MATCH_COLOUR_FUN, between=[], filename='match-colour-fun.html')


def match_list_group(mid: int, played: str, kind: str, sides, *, mine: str | None = None, played_on: str | None = None,
                     numbered: bool = False) -> str:
    """One match of the match list as a row group of one table: a date row
    that spans every column (date link, labels, a note), then one row per team
    by place (the same order and place numbers as the match page), so two
    teams and any larger number read alike. The winner is bold with its score
    on a tangerine tile; a draw marks nothing; screen readers hear ", winner".
    The numbers stand at the right edge, each in its own column: score, rating
    after the match, and its change (rated two-team matches only). The
    viewer's team (`mine`, home page) gets the "Your team" label and edge;
    the home page also names the map (`played_on`), where it is known, and its
    date row starts with the match's number (`numbered`): a match entered late
    shows up there too, so the order is the numbers', not the dates'."""
    scores = [side[1] for side in sides]
    single = len(sides) < 2
    draw = not single and len(set(scores)) == 1
    rated = kind == 'official' and len(sides) == 2 and len(sides[0]) == 4
    labels = type_tag(kind) + ' ' if kind == 'fun' else ''
    if draw:
        labels += '<span class="tag">Draw</span> '
    if kind == 'official' and len(sides) > 2:
        labels += '<span class="tag">Not rated</span> '
    elif kind == 'official' and any(isinstance(side[0], d.Colour) for side in sides):
        labels += '<span class="tag">Only players rated</span> '
    if single:
        labels += '<span class="match-table__note">Only one result recorded</span>'
    rows = ''
    for side in sorted(sides, key=lambda side: -side[1]):
        team, score = side[0], side[1]
        place = 1 + sum(1 for other in scores if other > score)
        win = not draw and not single and place == 1
        mark = '<span class="visually-hidden">, winner</span>' if win else ''
        rating = change = ''
        if rated:
            old, new = side[2], side[3]
            direction = 'up' if new > old else 'down' if new < old else 'zero'
            rating = f'<span class="rating-cell rating-cell--{direction}">{rating_with_rank(new)}</span>'
            change = f'<span class="rating-cell rating-cell--{direction}">{delta(old, new)}</span>'
        classes = ' '.join(c for c, on in (('is-winner', win), ('is-your-team', team == mine)) if on)
        cls = f' class="{classes}"' if classes else ''
        label = ' <span class="your-team-label">Your team</span>' if team == mine else ''
        rows += (f'<tr{cls}><td class="match-table__place num">{"" if single else place}</td>'
                 f'<td class="match-table__team">{side_label(team)}{mark}{label}</td>'
                 f'<td class="match-table__score"><span class="score-tile num">{num(score)}</span></td>'
                 f'<td class="match-table__rating">{rating}</td><td class="match-table__change">{change}</td></tr>')
    place = f'<span class="match-table__map">Map: <bdi>{e(played_on)}</bdi></span> ' if played_on else ''
    target = {d.MATCH3['id']: 'match-3.html', d.MATCH6['id']: 'match-6.html', d.MATCH_COLOUR['id']: 'match-colour.html',
              d.MATCH_COLOUR_FUN['id']: 'match-colour-fun.html'}.get(mid, 'match.html')
    time = f'<time>{played}</time>'
    lead = f'<a href="{target}">Match #{mid}</a> {time}' if numbered else f'<a href="{target}">{time}</a>'
    return (f'<tbody><tr class="match-table__date-row"><th scope="rowgroup" colspan="5">'
            f'{lead} {place}{labels}</th></tr>{rows}</tbody>')


def match_table(caption: str, matches) -> str:
    """The match list's table, one row group per match."""
    groups = ''.join(match_list_group(*m) for m in matches)
    return f'''  <div class="table-wrap table-wrap--matches">
  <table class="match-table">
    <caption class="visually-hidden">{e(caption)}</caption>
    <colgroup><col><col><col><col class="match-table__col-rating"><col class="match-table__col-change"></colgroup>
    <thead><tr><th scope="col" class="match-table__place"><span aria-hidden="true">#</span><span class="visually-hidden">Place</span></th>
      <th scope="col">Team</th><th scope="col" class="match-table__score">Score</th>
      <th scope="col" class="match-table__rating">Rating after</th><th scope="col" class="match-table__change">Change</th></tr></thead>
    {groups}
  </table>
  </div>'''


def match_deleted(mid: int, played_iso: str, rated: bool) -> str:
    """Back on the match list after deleting a match (the user, 2026-11-26):
    the match by number and by the time the list showed it, kept on one line;
    the ratings sentence only when the match was rated, since only then were
    later ratings recalculated. No teams, no score, no undo."""
    return (f'<div class="alert alert--success" role="status">{icon("circle-check", "alert__icon")}<div class="alert__body">'
            f'<p class="alert__title">Match #{mid} was deleted</p>'
            f'<p>It was played on <span class="nobr">{when(played_iso)}</span>.'
            + (' The ratings of all later matches were recalculated.' if rated else '') + '</p></div></div>')


MONTHS = ('January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December')


def month_name(when: str) -> str:
    year, month = when.split('-')
    return f'{MONTHS[int(month) - 1]} {year}'


def season_name(slug: str) -> str:
    return slug.replace('-', ' ').capitalize()


def match_search(team: str = '', against: str = '', where: str = '', when: str = '') -> str:
    """A team, a second team it played against, and when (the user, 2026-12-15,
    out of four drafts). When: any time, the last twelve months, or a year; a
    month comes from an address (a year's result, the old website's links)
    and is offered while it is chosen, as a season from its page is. A map
    since 2026-12-28 (the user, out of three drafts), one of those played."""
    maps = ''.join(f'<option value="{e(m)}"{" selected" if m == where else ""}>{e(m)}</option>' for m in d.MAPS)
    options = [('', 'Any time'), ('last-12-months', 'Last 12 months')]
    if re.fullmatch(r'\d{4}-\d{2}', when):
        options.append((when, month_name(when)))
    elif re.fullmatch(r'[a-z]+-\d{4}', when):
        options.append((when, season_name(when)))
    options += [(str(year), str(year)) for year in d.MATCH_YEARS]
    select = ''.join(f'<option value="{v}"{" selected" if v == when != "" else ""}>{label}</option>' for v, label in options)
    return f'''<form class="match-search match-search--map" method="get" action="matches.html" role="search">
  <div class="field match-search__team"><label for="match-team">Team</label><input class="input" id="match-team" name="team" type="search" value="{e(team)}" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false"></div>
  <div class="field match-search__against"><label for="match-against">Against <span class="field__optional">(optional)</span></label><input class="input" id="match-against" name="against" type="search" value="{e(against)}" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false"></div>
  <div class="field match-search__map"><label for="match-map">Map</label><select class="select" id="match-map" name="map" autocomplete="off"><option value="">Any map</option>{maps}</select></div>
  <div class="field match-search__when"><label for="match-when">When</label><select class="select" id="match-when" name="when" autocomplete="off">{select}</select></div>
  {submit_button('Search', 'Searching…', 'secondary')}{send_lines('Searching…')}
</form>'''


def matches_found(team: str, against: str, where: str, when: str) -> list:
    """The matches a search finds: a team whose name holds the text took part,
    and another team whose name holds the second text. One team never fills
    both. The fixtures all fall in September 2026."""
    def took_part(text: str, sides, besides: str | None = None) -> list[str]:
        return [side[0] for side in sides if side[0] != besides and folded(text) in folded(side[0])]

    def asked(match) -> bool:
        sides = match[3]
        if when not in ('', 'last-12-months', '2026', '2026-09', 'summer-2026'):
            return False
        if where and d.MATCH_LIST_MAPS.get(match[0]) != where:
            return False
        if not team:
            return True
        if not against:
            return bool(took_part(team, sides))
        return any(took_part(against, sides, besides=one) for one in took_part(team, sides))
    return [m for m in d.MATCH_LIST if asked(m)]


def match_search_title(team: str, against: str, where: str, when: str, found: int) -> str:
    who = (f' of “{e(team)}” against “{e(against)}”' if against else f' of teams matching “{e(team)}”') if team else ''
    if where:
        who += f' on <bdi>{e(where)}</bdi>'
    if when == '':
        period = ''
    elif when == 'last-12-months':
        period = ' in the last 12 months'
    elif re.fullmatch(r'[a-z]+-\d{4}', when):
        period = f' in {season_name(when)}'
    else:
        period = f' in {month_name(when)}' if '-' in when else f' in {when}'
    return ('Matches' if found else 'No matches') + who + period


def match_months(year: str) -> str:
    """A year's result leads to its months, up to this one."""
    links = ''.join(f'<li><a href="{"matches-month.html" if m == 9 else "#month"}" aria-label="{MONTHS[m - 1]} {year}">{MONTHS[m - 1][:3]}</a></li>'
                    for m in range(1, 10))
    return f'<nav class="match-search__months" aria-label="Months of {year}"><ul>{links}</ul></nav>'


def page_matches(s, filename='matches.html', deleted=None, search=None, number=1, matches=None):
    if search:
        found = matches_found(*search)
        title = match_search_title(*search, len(found))
        count = f'{len(found)} match{"es" if len(found) != 1 else ""} found, newest first.' if found else 'Try fewer letters.'
        months = match_months(search[3]) if re.fullmatch(r'\d{4}', search[3]) else ''
        body = f'''
{page_head("Matches")}
{search_fold("Search matches", match_search(*search), True)}
<section aria-labelledby="matches-found-title">
  <h2 class="section-title" id="matches-found-title" tabindex="-1" aria-describedby="matches-found">{title}</h2>
  <p class="match-search__found" id="matches-found">{count} <a href="matches.html">Show all matches</a></p>
  {months}
  {match_table(html.unescape(re.sub(r'</?bdi>', '', title)), found) if found else ''}
</section>'''
        return page(s, filename, html.unescape(re.sub(r'</?bdi>', '', title)), body, active='matches')
    rows = [m for m in matches or d.MATCH_LIST if not deleted or m[0] != deleted[0]]
    notice = ('\n' + match_deleted(*deleted)) if deleted else ''
    body = f'''
{page_head("Matches", lede="Newest first. Each match lists its teams by place.")}{notice}
{search_fold("Search matches", match_search(), False)}
<section>
{match_table('Matches, newest first', rows)}
  {pager(number, 56, f'Matches {(number - 1) * 9 + 1} to {number * 9} of 503', 'Match pages', lambda p: f'#p{p}')}
</section>'''
    return page(s, filename, 'Matches', body, active='matches', persona='admin' if deleted else None)


def page_matches_colours(s):
    """Matches with sides that have no league team, only a colour."""
    return page_matches(s, 'matches-colours.html', matches=d.MATCH_LIST_COLOURS)


def page_matches_page_4(s):
    """Page 4: one page between the first and the current one's neighbour."""
    return page_matches(s, 'matches-page-4.html', number=4)


def page_matches_page_5(s):
    return page_matches(s, 'matches-page-5.html', number=5)


def page_matches_search(s):
    """Two teams: the matches in which both took part."""
    return page_matches(s, 'matches-search.html', search=('treutel', 'leffler', '', ''))


def page_matches_search_team(s):
    return page_matches(s, 'matches-search-team.html', search=('treutel', '', '', ''))


def page_matches_year(s):
    return page_matches(s, 'matches-year.html', search=('', '', '', '2026'))


def page_matches_month(s):
    """From a year's months, or an address of the old website."""
    return page_matches(s, 'matches-month.html', search=('', '', '', '2026-09'))


def page_matches_map(s):
    """From the season's most played maps."""
    return page_matches(s, 'matches-map.html', search=('', '', 'hix', 'summer-2026'))


def page_matches_search_none(s):
    return page_matches(s, 'matches-search-none.html', search=('kreutz', '', '', ''))


def page_matches_deleted(s):
    """Seen by the admin who deleted the rated match #20: gone from the list."""
    return page_matches(s, 'matches-match-deleted.html', (20, '2026-09-26T19:30:00Z', True))


def page_matches_deleted_unrated(s):
    """The same after deleting the fun match #17: no ratings sentence."""
    return page_matches(s, 'matches-match-deleted-unrated.html', (17, '2026-09-21T18:30:00Z', False))


def expiry(iso: str) -> str:
    """When an invitation ends, on one line: "Fri 9 Oct, 21:10 UTC". It ends
    to the minute, so the day alone would promise more (the user, 2026-12-19)."""
    return f'<span class="nobr">{when(iso)}</span>'


def way_out(role: str, team: str, *, has_matches: bool = False, link_allowed: bool = True) -> str:
    """Why a player on a team sees no Accept, and the way out (the user,
    2026-10-31). role: 'member' leaves; 'captain' hands the captaincy over
    first; 'alone' cannot, so deletes the team, or deactivates it once it
    has matches, as the team page's head decides. The team by name: on
    another team's page "the team" was unclear (the user, 2026-11-07). Without the right, no
    link that ends on "no access": ask an admin (the user, 2026-11-06)."""
    def way(text: str, href: str) -> str:
        return f'<a href="{href}">{text}</a>' if link_allowed else text

    if role == 'member':
        # Leave sits on the player's own team page, not on the inviting team's.
        leave = 'team.html#leave' if team == d.YOUR_TEAM['team'] else '#leave'
        text = f'You are on {team_link(team)}. To accept this invitation, {way(f"leave {team_name(team)}", leave)} first.'
    elif role == 'captain':
        admin = '' if link_allowed else ' Ask an admin to make another member captain.'
        text = (f'You are the captain of {team_link(team)}. To accept this invitation, '
                f'{way("hand the captaincy to another member", "team-edit.html#captain-field")}, then leave {team_name(team)}.{admin}')
    else:
        verb, href = ('deactivate', 'team-deactivate.html') if has_matches else ('delete', '#delete')
        admin = '' if link_allowed else f' Ask an admin to {verb} the team.'
        text = f'You are the only member of {team_link(team)}. To accept this invitation, {way(f"{verb} {team_name(team)}", href)} first.{admin}'
    return f'<p>{text}</p>'


def invitation_ended(reason: str, inviter: str, expires: str) -> str:
    """Why an invitation from an old link is no longer open (the user,
    2026-11-06): expired, withdrawn, or declined. No status role: it is
    there on load, so it would not be read out (the user, 2026-11-07)."""
    text = {'expired': f'This invitation expired on {expiry(expires)}.',
            'withdrawn': f'{player_link(inviter)} withdrew this invitation.',
            'declined': 'You declined this invitation.'}[reason]
    return f'<p>{text}</p>'


def invitation_notice(persona: str, state: str) -> str:
    """The invitation on the inviting team's page, right under its head,
    only for the invited player (the user, 2026-11-06): who invited and
    until when; Accept and Decline open their own pages. A heading to jump
    to, the message links to #invitation; nothing announced on load.
    state: 'open', 'accepted', or why it ended ('withdrawn', 'expired',
    'declined'). Accepted is green and names no team, so it never needs one
    that is gone (the user, 2026-11-07)."""
    team = d.YOUR_TEAM['team']
    _, inviter, _, expires = next(i for i in d.TEAM_INVITATIONS if i[0] == persona)
    if state == 'open':
        on = player_team(persona)
        accept = '' if on else (f'<a class="btn btn--primary" href="team-invitation-accept.html" '
                                f'aria-label="Accept the invitation from {e(team)}">Accept</a>')
        decline = (f'<a class="btn btn--secondary" href="team-invitation-decline.html" '
                   f'aria-label="Decline the invitation from {e(team)}">Decline</a>')
        text = (f'<p>{player_link(inviter)} invited you to this team. It expires on {expiry(expires)}.</p>'
                + (way_out('member', on) if on else '')
                + f'<div class="invitation-actions">{accept}{decline}</div>')
    elif state == 'accepted':
        text = '<p>You accepted this invitation.</p>'
    else:
        text = invitation_ended(state, inviter, expires)
    # The same box for an ended one; its heading tells them apart (the user, 2026-11-07).
    title = {'open': 'Invitation', 'accepted': 'Invitation accepted'}.get(state, 'Invitation ended')
    kind, mark = ('success', 'circle-check') if state == 'accepted' else ('info', 'mail')
    return (f'\n<section class="alert alert--{kind} invitation" id="invitation" aria-labelledby="invitation-title">'
            f'{icon(mark, "alert__icon")}<div class="alert__body">'
            f'<h2 class="alert__title" id="invitation-title">{title}</h2>{text}</div></section>')


def page_team_invited(s):
    return page_team(s, filename='team-invited.html', viewer='invited', invitation='open')


def page_team_invited_on_team(s):
    return page_team(s, filename='team-invited-on-team.html', viewer='invited-on-team', invitation='open')


def page_team_invitation_ended(s):
    return page_team(s, filename='team-invitation-ended.html', viewer='invited', invitation='withdrawn')


def page_team_invitation_accepted(s):
    return page_team(s, filename='team-invitation-accepted.html', viewer='invited', invitation='accepted')


def invitation_confirm(s, *, filename: str, crumb: str, title: str, lines: list[str], button: str,
                       busy: str) -> str:
    """Accept and Decline ask first, on their own page, as deactivating a
    team does (the user, 2026-11-06)."""
    team = d.YOUR_TEAM['team']
    items = ''.join(f'<li>{x}</li>' for x in lines)
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="teams.html">Teams</a></li><li><a href="team-invited.html">{e(team)}</a></li><li><span aria-current="page">{crumb}</span></li></ol></nav>
<header class="page-head"><h1 class="page-head__title">{title}</h1></header>
<div class="deactivate">
<section class="widget confirm" aria-labelledby="what">
  <h2 class="widget__title" id="what">What happens</h2>
  <ul class="confirm__list">{items}</ul>
  <form action="#" method="post">
    <div class="form-actions">
      {submit_button(button, busy)}
      <a class="btn btn--quiet" href="team-invited.html">Cancel</a>
    </div>
    {send_lines(busy, fields=False)}
  </form>
</section>
</div>'''
    return page(s, filename, crumb, body, active='teams', persona='blinkfast')


def page_team_invitation_accept(s):
    team = d.YOUR_TEAM['team']
    other = next(t for t, *_ in d.RECEIVED_INVITATIONS['blinkfast'] if t != team)
    return invitation_confirm(s, filename='team-invitation-accept.html', crumb='Accept invitation',
                              title=f'Accept the invitation from {team_name(team)}?', button='Accept invitation', busy='Accepting…', lines=[
        f'You become a member of {team_link(team)}; your name appears in its roster.',
        f'Your invitation from {team_link(other)} stays open. To accept it later, leave {team_name(team)} first.',
        'You can leave the team at any time.'])


def page_team_invitation_decline(s):
    team = d.YOUR_TEAM['team']
    inviter = next(i[1] for i in d.TEAM_INVITATIONS if i[0] == 'blinkfast')
    return invitation_confirm(s, filename='team-invitation-decline.html', crumb='Decline invitation',
                              title=f'Decline the invitation from {team_name(team)}?', button='Decline invitation', busy='Declining…', lines=[
        'The invitation ends; you can no longer accept it.',
        f'{player_link(inviter)} gets a message that you declined.',
        'To join later, the team has to invite you again.'])


def page_invitations(s, *, filename: str = 'invitations.html', persona: str = 'blinkfast'):
    """The overview of the invitations a player received (route
    app_team_invitation_list), kept after the panel's protests (the user,
    2026-11-06): newest first, without buttons; each team leads to its
    page, where the player accepts or declines. No sent invitations: the
    team page's box has them, with Revoke (the user, 2026-11-06)."""
    rows = ''
    for name, inviter, when_sent, expires in d.RECEIVED_INVITATIONS[persona]:
        href = 'team-invited.html#invitation' if name == d.YOUR_TEAM['team'] else '#team'
        rows += f'''<tr>
  <th scope="row"><a href="{href}">{e(name)}</a><span class="row-meta">invited by {callsign(inviter)} · <span class="nobr">expires {when(expires, "short")}</span></span></th>
  <td class="col-wide"><a href="#u">{callsign(inviter)}</a></td>
  <td class="col-wide col-date">{when(when_sent)}</td><td class="col-wide col-date">{when(expires)}</td>
</tr>'''
    if not rows:
        received = '<p class="empty">You have no pending team invitations.</p>'
    else:
        received = f'''<p class="section-intro">To accept or decline, open the team.</p>
  <div class="table-wrap">
  <table class="data-table invitations-table">
    <caption class="visually-hidden">Invitations to join a team, newest first</caption>
    <thead><tr><th scope="col">Team</th><th scope="col" class="col-wide">Invited by</th><th scope="col" class="col-wide">Sent</th><th scope="col" class="col-wide">Expires</th></tr></thead>
    <tbody>{rows}</tbody>
  </table>
  </div>'''
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="teams.html">Teams</a></li><li><span aria-current="page">Invitations</span></li></ol></nav>
{page_head("Team invitations")}
<section class="invitations-section" aria-labelledby="received-title">
  <header class="section-head"><h2 class="section-head__title" id="received-title">Received invitations</h2></header>
  {received}
</section>'''
    return page(s, filename, 'Team invitations', body, active='teams', persona=persona)


def page_invitations_none(s):
    return page_invitations(s, filename='invitations-none.html', persona='vhackett')


# --------------------------------------------------------------------------
# Bans from league matches (docs/design/daylight.md "Bans")
# --------------------------------------------------------------------------
COUNCIL = 'League Council'
BAN_LENGTHS = ['1 week', '2 weeks', '1 month', '3 months', 'No end', 'Until a date']


def ban_notice(ban: str, name: str, own: bool) -> str:
    """Above the card of a banned player, the same for everyone; only the
    player alone also reads how to answer. Right after banning or lifting,
    the admin reads that it went through."""
    done = {'placed': ('The ban is in place', f'We sent {e(name)} a private message from you with the reason and the end.'),
            'lifted': ('The ban is lifted', f'{e(name)} can play league matches again.')}
    boxes = []
    if ban in done:
        title, text = done[ban]
        boxes.append(f'<div class="alert alert--success" role="status">{icon("circle-check", "alert__icon")}<div class="alert__body">'
                     f'<p class="alert__title">{title}</p><p>{text}</p></div></div>')
    if ban != 'lifted':
        b = d.BANS[0]
        answer = '<p>You can <a href="messages.html">answer the message</a> about your ban.</p>' if own else ''
        boxes.append(f'<div class="alert alert--warning">{icon("circle-alert", "alert__icon")}<div class="alert__body">'
                     f'<p class="alert__title">{e(name)} is banned from league matches until {when(b["ends"], "full")}</p>'
                     f'<p class="pre-wrap">{e(b["reason"])}</p>'
                     f'<p><span class="muted">Banned by the {COUNCIL}.</span> <a class="nobr" href="bans.html">All bans</a></p>{answer}</div></div>')
    return '\n'.join(boxes)


def ban_history(ban: str | None) -> str:
    """Every ban of the player with the admins' names, for admins only: "Ban
    player" while none runs, "Lift ban" at the running one."""
    b, lifted = d.BANS[0], ban == 'lifted'
    running = ban is not None and not lifted
    by = f'<a href="#u">{e(b["by"])}</a>'
    start = '' if running else '<p><a class="btn btn--secondary" href="player-ban.html">Ban player</a></p>'
    end = f'; lifted on {when(d.NOW_ISO, "short")}' if lifted else ''
    entry = f'''<ul class="ban-history"><li>
    <p><strong>{"Lifted early" if lifted else "Running"}</strong> until {when(b["ends"], "full")}{end}</p>
    <p class="pre-wrap">{e(b["reason"])}</p>
    <p class="muted">Banned by {by} on {when(b["from"], "short")}{f"; lifted by {by}" if lifted else ""}</p>
    {'<p><a class="btn btn--secondary" href="player-ban-lift.html">Lift ban</a></p>' if running else ''}
  </li></ul>''' if ban else ''
    return f'''<section class="admin-note" aria-labelledby="player-bans-title">
  <header class="section-head"><h2 class="section-head__title" id="player-bans-title">Bans</h2></header>
  <div class="team-panel"><p class="section-lede">The history is visible to admins only. A banned player cannot be in the line-up of a league match; they can still log in.</p>
  {start}{entry}</div>
</section>'''


def page_player_banned(s):
    return page_player(s, filename='player-banned.html', ban='running')


def page_player_banned_self(s):
    return page_player(s, filename='player-banned-self.html', viewer='self', ban='running')


def page_player_ban_placed(s):
    return page_player(s, filename='player-ban-placed.html', viewer='admin', ban='placed')


def page_player_ban_lifted(s):
    return page_player(s, filename='player-ban-lifted.html', viewer='admin', ban='lifted')


def ban_page(s, filename: str, title: str, crumb: str, back: str, box: str) -> tuple[str, str]:
    """The frame of the ban pages: they ask first, as deactivating a team does."""
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="players.html">Players</a></li><li><a href="{back}">{e(d.BANS[0]["player"])}</a></li><li><span aria-current="page">{crumb}</span></li></ol></nav>
<header class="page-head"><h1 class="page-head__title">{title}</h1></header>
<div class="deactivate">
{box}
</div>'''
    return page(s, filename, html.unescape(title), body, active='players', persona='admin')


def page_player_ban(s, *, filename: str = 'player-ban.html', error: bool = False):
    """Banning a player, filled in: the reason, two weeks, and the sentence
    that names the end. With error, sent empty. The captain of a team reads
    instead of "They stay on their team …" that they stay its captain."""
    name = d.BANS[0]['player']

    def problem(fid: str, text: str) -> str:
        return f'<p class="field__error" id="{fid}-error">{icon("circle-alert", "field__error-icon")}{text}</p>' if error else ''

    def checked(length: str) -> str:
        return ' checked' if length == '2 weeks' and not error else ''

    invalid = ' aria-invalid="true"' if error else ''
    lengths = ''.join(f'<label class="check"><input type="radio" name="length"{" id=" + chr(34) + "length" + chr(34) if n == 0 else ""}{invalid}{checked(text)}> {text}</label>'
                      for n, text in enumerate(BAN_LENGTHS))
    summary = field_error_summary([('reason', 'Reason: Give a reason.'), ('length', 'How long: Choose how long.')]) if error else ''
    ends = '' if error else f'<p class="ban-end">The ban ends <strong>{when(d.BANS[0]["ends"], "full")}</strong>.</p>'
    has_error = ' has-error' if error else ''
    box = f'''<section class="widget confirm" aria-labelledby="what">
  <h2 class="widget__title" id="what">What happens</h2>
  <ul class="confirm__list">
    <li>A game server of the league does not start a match with {player_link(name)} in the line-up, and tells everyone there why.</li>
    <li>They stay on their team and can still log in.</li>
    <li>They get a private message from you with the reason and the end, and can answer it.</li>
    <li>The reason and the end are public, signed by the {COUNCIL}: on their page while the ban runs, and in the list of bans until 12 months after it ends.</li>
  </ul>
  <form action="#" method="post" novalidate>
    {summary}
    <div class="field{has_error}"><label class="field__label" for="reason">Reason</label>
      <textarea class="input input--area" id="reason" rows="3" maxlength="500" required{invalid} aria-describedby="{'reason-error ' if error else ''}reason-hint">{'' if error else e(d.BANS[0]["reason"])}</textarea>
      {problem('reason', 'Give a reason.')}<p class="field__hint" id="reason-hint">Everyone can read it: on their page, in the list of bans, and in the game. Notes for admins only belong in the admin comments. Up to 500 characters.</p></div>
    <fieldset class="field"{' aria-describedby="length-error"' if error else ''}><legend class="field__label">How long</legend>
      <div class="ban-lengths">{lengths}</div>
      {problem('length', 'Choose how long.')}
      <div class="field"><label class="field__label" for="last-day">Last day</label>
        <input class="input" id="last-day" type="date" min="{d.NOW_ISO[:10]}" aria-describedby="last-day-hint">
        <p class="field__hint" id="last-day-hint">Only with “Until a date”. The ban ends when this day is over, in UTC. The other lengths count from now.</p></div>
      {ends}
    </fieldset>
    <div class="form-actions">
      {submit_button('Ban player', 'Banning…', 'danger')}
      <a class="btn btn--quiet" href="player-admin.html">Cancel</a>
    </div>
    {send_lines('Banning…')}
  </form>
</section>'''
    return ban_page(s, filename, f'Ban {e(name)} from league matches?', 'Ban', 'player-admin.html', box)


def page_player_ban_error(s):
    return page_player_ban(s, filename='player-ban-error.html', error=True)


def running_ban_line() -> str:
    b = d.BANS[0]
    return f'<p>{player_link(b["player"])} is banned from league matches until {when(b["ends"], "full")}: “{e(b["reason"])}”</p>'


def page_player_ban_lift(s):
    """Lifting a ban early is the main action, not red: it undoes."""
    box = f'''<section class="widget confirm">
  {running_ban_line()}
  <p>Once lifted, they can play league matches again right away. The ban stays in the list of bans for 12 months, marked “Lifted early”, and in their history with your name.</p>
  <form action="#" method="post">
    <div class="form-actions">
      {submit_button('Lift ban', 'Lifting…')}
      <a class="btn btn--quiet" href="player-ban-placed.html">Cancel</a>
    </div>
    {send_lines('Lifting…', fields=False)}
  </form>
</section>'''
    return ban_page(s, 'player-ban-lift.html', f'Lift the ban of {e(d.BANS[0]["player"])}?', 'Lift ban', 'player-ban-placed.html', box)


def page_player_ban_already(s):
    """Asked to ban a player whose ban runs already: another admin was faster."""
    box = f'''<section class="widget confirm">
  {running_ban_line()}
  <p>A player has one ban at a time. To change it, lift it and ban them again.</p>
  <div class="form-actions"><a class="btn btn--secondary" href="player-ban-lift.html">Lift ban</a><a class="btn btn--quiet" href="player-ban-placed.html">Cancel</a></div>
</section>'''
    return ban_page(s, 'player-ban-already.html', f'Ban {e(d.BANS[0]["player"])} from league matches?', 'Ban', 'player-ban-placed.html', box)


def page_bans(s, *, filename: str = 'bans.html', nobody: bool = False):
    """Who is banned from league matches, and why: like the news, each with
    its state in words, then the old website's announcements."""
    def state(b: dict) -> tuple[str, str]:
        if b['lifted']:
            return 'Lifted early', f'lifted early on {when(b["lifted"], "short")}'
        if b['ends'] is None:
            return 'Running', 'without an end'
        if b['ends'] > d.NOW_ISO:
            return 'Running', f'until {when(b["ends"], "full")}'
        return 'Ended', f'ended on {when(b["ends"], "short")}'

    def entry(b: dict) -> str:
        word, line = state(b)
        kind = 'running' if word == 'Running' else 'quiet'
        href = 'player-banned.html' if b is d.BANS[0] else '#u'
        return f'''<article class="news-item">
  <header><h2 class="news-item__title"><a href="{href}">{callsign(b["player"])}</a> <span class="tag tag--{kind}">{word}</span></h2><p class="news-item__meta">{when(b["from"], "short")} · by the {COUNCIL} · {line}</p></header>
  <p class="user-content pre-wrap">{e(b["reason"])}</p>
</article>'''

    old = ''.join(f'''<article class="news-item">
  <header><h2 class="news-item__title">{e(title)}</h2><p class="news-item__meta">{when(iso, "short")} · by the {COUNCIL} · from the old league website</p></header>
  <div class="user-content">{shift_headings(text, 2)}</div>
</article>''' for title, iso, text in d.BAN_ANNOUNCEMENTS)
    listed = ('<p class="empty">Nobody is banned, and no ban ended in the last 12 months.</p>' if nobody else
              f'<div class="news-list">{"".join(entry(b) for b in d.BANS)}{old}</div>')
    body = page_head('Bans', lede='Who is banned from league matches, and why. A ban stays here until 12 months after it ends.') + listed
    return page(s, filename, 'Bans', body)


def page_bans_none(s):
    return page_bans(s, filename='bans-none.html', nobody=True)


# --------------------------------------------------------------------------
# The league's own pages (docs/domain/static-pages.md; the user, 2026-12-25)
# --------------------------------------------------------------------------

RULES = """# Teams

- A team has two to twenty members.
- A player is on one team at a time.

# Matches

An official match lasts **20 or 30 minutes**. Both teams agree on the time and the server.

1. Each side has at least two players.
2. A player who loses the connection may come back.
3. The winner reports the result.

# Conduct

Be kind. Cheating leads to a ban, see the [list of bans](/bans)."""
RULES_HTML = (
    '<h1>Teams</h1><ul><li>A team has two to twenty members.</li><li>A player is on one team at a time.</li></ul>'
    '<h1>Matches</h1><p>An official match lasts <strong>20 or 30 minutes</strong>. Both teams agree on the time and the server.</p>'
    '<ol><li>Each side has at least two players.</li><li>A player who loses the connection may come back.</li><li>The winner reports the result.</li></ol>'
    '<h1>Conduct</h1><p>Be kind. Cheating leads to a ban, see the <a href="bans.html">list of bans</a>.</p>')
HOME_TEXT = 'We play 2v2 and 3v3 matches all year. Read the [rules](/Rules/), find a team, and have fun.'
MARKDOWN_HINT = 'Markdown works: # heading, **bold**, *italic*, - list, [link text](address). Pictures are removed.'


def page_league_pages(s):
    """Every page with a text of the league: Home, Rules, and FAQ first. Home
    keeps its name, and Home, Rules, and FAQ cannot be deleted. On phones the
    buttons stand under the name, as in the app's server list."""
    rows = ''
    for title, href, edit, label, state, changed, author, rename, delete in [
            ('Home', 'home-admin.html', 'home-text-edit.html', 'Edit welcome text', 'Welcome text', '2026-10-02T18:00:00+00:00', 'candido.herzog', None, None),
            ('Rules', 'rules-admin.html', 'rules-edit.html', 'Edit Rules', '', '2026-10-05T18:00:00+00:00', 'blinkfast', 'rules-rename.html', None),
            ('FAQ', '#faq', '#edit', 'Edit FAQ', 'Empty: only admins see the link', None, None, '#rename', None),
            ('Contact', '#contact', 'rules-edit-first.html', 'Edit Contact', 'Text from the old website', '2014-03-03T12:00:00+00:00', None, '#rename', '#delete'),
            ('Map list', '#map-list', '#edit', 'Edit Map list', '', '2026-09-03T12:00:00+00:00', 'vhackett', 'page-rename.html', '#delete'),
            ('Winter cup', '#winter-cup', '#edit', 'Edit Winter cup', '', '2026-01-18T12:00:00+00:00', 'candido.herzog', '#rename', 'page-delete.html')]:
        date = when(changed, 'short') if changed else ''
        small = f'<span class="league-pages__state">{state}</span>' if state else ''
        if date:
            small += f'<span class="row-meta">{date}{f" · {e(author)}" if author else ""}</span>'
        buttons = f'<a class="btn btn--secondary btn--small" href="{edit}" aria-label="{label}">Edit</a>'
        if rename:
            buttons += f'<a class="btn btn--secondary btn--small" href="{rename}" aria-label="Rename {title}">Rename</a>'
        if delete:
            buttons += f'<a class="btn btn--danger btn--small" href="{delete}" aria-label="Delete {title}">Delete</a>'
        rows += (f'<tr><th scope="row"><a href="{href}">{title}</a>{small}<span class="row-action league-pages__actions">{buttons}</span></th>'
                 f'<td class="col-wide">{date or "Never"}</td><td class="col-wide">{e(author) if author else "–"}</td>'
                 f'<td class="col-wide"><span class="league-pages__actions">{buttons}</span></td></tr>')
    body = page_head('Pages', actions='<a class="btn btn--primary" href="page-add.html">Add page</a>') + f'''<div class="table-wrap"><table class="data-table league-pages">
  <caption class="visually-hidden">Pages</caption>
  <thead><tr><th scope="col">Page</th><th scope="col" class="col-wide">Last change</th><th scope="col" class="col-wide">By</th><th scope="col" class="col-wide"><span class="visually-hidden">Actions</span></th></tr></thead>
  <tbody>{rows}</tbody></table></div>'''
    return page(s, 'pages.html', 'Pages', body, persona='admin')


def page_name_form(s, *, filename: str, title: str, crumb: tuple[str, str] | None, name: str, address: str | None,
                   address_hint: str = '', error: str = '', button: str = 'Save changes', busy: str = 'Saving…'):
    """Name and address of a page, for adding and renaming (two fields, as in
    the old bzowl; the user, 2026-12-25). Without an address, the hint says it stays."""
    hint = 'The heading of the page and its link in the footer.' + ('' if address else ' The address stays /Rules/.')
    fields = (f'<div class="field"><label class="field__label" for="name">Name</label><input class="input" id="name" value="{name}" required aria-describedby="name-hint">'
              f'<p class="field__hint" id="name-hint">{hint}</p></div>')
    if address:
        invalid = ' aria-invalid="true"' if error else ''
        fields += (f'<div class="field{" has-error" if error else ""}"><label class="field__label" for="address">Address</label><input class="input" id="address" value="{address}" required{invalid} aria-describedby="{"address-error " if error else ""}address-hint">'
                   + (f'<p class="field__error" id="address-error">{icon("circle-alert", "field__error-icon")}{error}</p>' if error else '')
                   + f'<p class="field__hint" id="address-hint">Letters from A to Z, digits, and hyphens. {address_hint}</p></div>')
    summary = (f'<div class="alert alert--error" tabindex="-1" autofocus>{icon("circle-alert", "alert__icon")}<div class="alert__body" role="alert">'
               f'<p class="alert__title">1 problem needs your attention</p><p><a href="#address">Address: {error}</a></p></div></div>') if error else ''
    trail = f'<li><a href="{crumb[1]}">{crumb[0]}</a></li>' if crumb else ''
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="pages.html">Pages</a></li>{trail}<li><span aria-current="page">{'Rename' if crumb else title}</span></li></ol></nav>
{page_head(title)}
<form class="form page-form" action="#" novalidate autocomplete="off">
  {summary}
  <div class="form-section">{fields}</div>
  <div class="form-actions">{submit_button(button, busy)}<a class="btn btn--quiet" href="pages.html">Cancel</a></div>
  {send_lines(busy)}
</form>'''
    return page(s, filename, title, body, persona='admin')


MAPS_TRAIL = '<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="maps.html">Maps</a></li><li><span aria-current="page"><bdi>hix-2026</bdi></span></li></ol></nav>'


def page_maps(s, *, counted: bool = False):
    """The maps of the matches, for those who correct matches: one name can count
    as another. The matches keep the name they were reported with, so taking it
    back undoes it exactly (the user, 2026-12-27)."""
    maps = ([('hix', 'Includes hix-2026', 108), ('hix-2026', 'Counts as hix', 12)] if counted else [('hix', '', 96), ('hix-2026', '', 12)])
    rows = ''
    for name, state, matches in maps + [('Pillbox', '', 41), ('Two Castles', '', 7)]:
        small = f'<span class="league-pages__state">{state}</span>' if state else ''
        small += f'<span class="row-meta">{matches} matches</span>'
        action = ('<form action="#" method="post">'
                  + submit_button('Count separately', 'Saving…', 'secondary', cls='btn--small', attrs=f' aria-label="Count separately: {name}"')
                  + send_lines('Saving…', fields=False) + '</form>'
                  if state.startswith('Counts') else
                  f'<a class="btn btn--secondary btn--small" href="map-count-as.html" aria-label="Count as…: {name}">Count as…</a>')
        rows += (f'<tr><th scope="row"><bdi>{name}</bdi>{small}<div class="row-action league-pages__actions">{action}</div></th>'
                 f'<td class="num col-num col-wide">{matches}</td><td class="col-wide"><div class="league-pages__actions">{action}</div></td></tr>')
    notice = (f'<div class="alert alert--success" role="status">{icon("circle-check", "alert__icon")}<div class="alert__body">'
              '<p class="alert__title">hix-2026 now counts as hix.</p></div></div>\n' if counted else '')
    body = page_head('Maps', lede='If one map has two names, let one count as the other.') + f'''{notice}<div class="table-wrap"><table class="data-table league-pages">
  <caption class="visually-hidden">Maps</caption>
  <thead><tr><th scope="col">Map</th><th scope="col" class="col-num col-wide">Matches</th><th scope="col" class="col-wide"><span class="visually-hidden">Actions</span></th></tr></thead>
  <tbody>{rows}</tbody></table></div>'''
    return page(s, 'maps-counted.html' if counted else 'maps.html', 'Maps', body, persona='referee')


def page_maps_counted(s):
    return page_maps(s, counted=True)


def page_maps_none(s):
    body = page_head('Maps') + '<p class="empty">No maps yet. A map appears here once a match names it.</p>'
    return page(s, 'maps-none.html', 'Maps', body, persona='referee')


def page_map_count_as(s):
    title = 'Count hix-2026 as another map'
    options = ''.join(f'<option>{m}</option>' for m in ['Choose a map', *d.MAPS])
    body = f'''
{MAPS_TRAIL}
{page_head(title)}
<form class="form page-form" action="#" novalidate>
  <div class="form-section"><div class="field"><label class="field__label" for="counts-as">Counts as</label>
    <select class="select" id="counts-as" required aria-describedby="counts-as-hint">{options}</select>
    <p class="field__hint" id="counts-as-hint">Its 12 matches and all new ones will show the map you choose. To undo this, choose “Count separately” on the Maps page.</p></div></div>
  <div class="form-actions">{submit_button('Save changes', 'Saving…')}<a class="btn btn--quiet" href="maps.html">Cancel</a></div>
  {send_lines('Saving…')}
</form>'''
    return page(s, 'map-count-as.html', title, body, persona='referee')


OPENS_AT = '“Map-list” opens at /Map-list/.'


def page_page_add(s):
    return page_name_form(s, filename='page-add.html', title='Add page', crumb=None, name='Map list', address='Map-list',
                          address_hint=OPENS_AT, button='Add page', busy='Adding…')


def page_page_add_taken(s):
    return page_name_form(s, filename='page-add-taken.html', title='Add page', crumb=None, name='News', address='News',
                          address_hint=OPENS_AT, button='Add page', busy='Adding…',
                          error='“News” is already an address of this website. Choose another one.')


def page_page_rename(s):
    return page_name_form(s, filename='page-rename.html', title='Rename Map list', crumb=('Map list', '#map-list'), name='Map list',
                          address='Map-list', address_hint='If you change it, links to /Map-list/ stop working.')


def page_rules_rename(s):
    return page_name_form(s, filename='rules-rename.html', title='Rename Rules', crumb=('Rules', 'rules-admin.html'), name='League rules', address=None)


def page_page_delete(s):
    """Deleting is final: the text and its versions go too (the user, 2026-12-25)."""
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="pages.html">Pages</a></li><li><a href="#winter-cup">Winter cup</a></li><li><span aria-current="page">Delete</span></li></ol></nav>
<header class="page-head"><h1 class="page-head__title">Delete Winter cup?</h1></header>
<div class="deactivate">
<p>Only hide it from visitors? Empty its text instead: its link leaves the footer, and the older versions stay.</p>
<section class="widget confirm" aria-labelledby="what">
  <h2 class="widget__title" id="what">What happens</h2>
  <ul class="confirm__list">
    <li>The page, its text, and all older versions are deleted.</li>
    <li>Links to /Winter-cup/ stop working.</li>
    <li><strong>This cannot be undone.</strong></li>
  </ul>
  <form action="#" method="post">
    <div class="form-actions">
      {submit_button('Delete page', 'Deleting…', 'danger')}
      <a class="btn btn--quiet" href="pages.html">Cancel</a>
    </div>
    {send_lines('Deleting…', fields=False)}
  </form>
</section>
</div>'''
    return page(s, 'page-delete.html', 'Delete Winter cup?', body, persona='admin')


def page_rules(s, *, filename: str = 'rules.html', admin: bool = False):
    """A page the league wrote; admins edit it from its head."""
    head = page_head('Rules', actions='<a class="btn btn--primary" href="rules-edit.html">Edit</a>' if admin else '')
    body = f'{head}<div class="card league-page"><div class="league-text user-content">{shift_headings(RULES_HTML, 1)}</div></div>'
    return page(s, filename, 'Rules', body, persona='admin' if admin else None)


def page_rules_admin(s):
    return page_rules(s, filename='rules-admin.html', admin=True)


def text_box(title: str, id_: str, note: str, inside: str, *, beside: bool = False, hidden: bool = False, back: str = '') -> str:
    """A box to look at while writing. It is no named section: the text in it is the landmark."""
    link = f'<p class="text-edit__back"><a href="#text">{back}</a></p>' if back else ''
    return (f'<div class="preview{" text-edit__beside" if beside else ""}"{" hidden" if hidden else ""}>'
            f'<h2 class="preview__title" id="{id_}">{title}</h2><p class="preview__note">{note}</p>{link}{inside}</div>')


def page_text_edit(s, *, filename: str, title: str, crumb: tuple[str, str], text: str, html: str, hint: str,
                   rows: int = 20, first: bool = False, conflict: bool = False, version: str | None = None):
    """The field, and beside it from 64em what to look at while writing: the
    preview; at the first edit of a text from the old website that text
    (`first`); after another admin saved first, their text (`conflict`).
    An older version opens in the same form: one with Markdown in the field,
    beside it the current text (`version='markdown'`); one of the old website
    beside the current text, only to copy from (`version='old'`).
    On phones the preview and the old text stand below Save, so a long text
    does not push the button away."""
    # The welcome text is previewed in the look it has on the home page.
    look = ' home-intro__text' if crumb[0] == 'Home' else ''
    region = f'class="preview__body user-content league-text{look}" role="region" tabindex="0"'
    notice = ''
    preview = text_box('Preview', 'preview-title', 'As the page will show it, updated as you write. Nothing is saved until you press the button.',
                       f'<div {region} aria-labelledby="preview-title">{html}</div>', beside=not (first or conflict), hidden=True)
    boxes = preview
    if first:
        notice = (f'<div class="alert alert--info">{icon("circle-alert", "alert__icon")}<div class="alert__body">'
                  '<p>This text is from the old website and cannot be edited here. Write it anew, with the <a href="#beside-title">old text</a> at hand.</p>'
                  '<p>Saving replaces the old text, so save only when yours is complete. For a long text, write it in another app first and paste it here.</p></div></div>')
        old = shift_headings(RULES_HTML, 2) * 3
        boxes += text_box('Old text', 'beside-title', 'Visitors see it until you save.',
                          f'<div {region} aria-labelledby="beside-title">{old}</div>', beside=True, back='Back to your text')
    if conflict:
        saved = (parse_iso(d.NOW_ISO) - timedelta(minutes=3)).isoformat()
        notice = (f'<div class="alert alert--error" tabindex="-1" autofocus>{icon("circle-alert", "alert__icon")}<div class="alert__body" role="alert">'
                  '<p class="alert__title">Your text is not saved yet</p><p>blinkfast saved a newer text while you were writing. '
                  'Copy what you need from <a href="#beside-title">their text</a> into yours. Then replace theirs.</p></div></div>')
        line = 'An official match lasts **{}**. Both teams agree on the time and the server.'
        boxes = text_box('Their text', 'beside-title', f'Saved by blinkfast {ago(saved)}. Visitors see it now.',
                         f'<dl class="text-edit__changes"><dt>New lines</dt><dd>{line.format("15, 20, or 30 minutes")}</dd>'
                         f'<dt>Lines that are gone</dt><dd>{line.format("20 or 30 minutes")}</dd></dl>'
                         f'<textarea class="input input--area" rows="{rows}" readonly aria-label="Their whole text">{e(RULES.replace("20 or 30", "15, 20, or 30"))}</textarea>',
                         beside=True, back='Back to your text') + preview
    if version == 'markdown':
        saved = when('2026-10-03T19:10:00+00:00')
        notice = (f'<div class="alert alert--info">{icon("circle-alert", "alert__icon")}<div class="alert__body">'
                  f'<p>Saved on {saved} by vhackett. Compare it with the <a href="#beside-title">current text</a>. You can change it before you bring it back.</p></div></div>')
        line = 'An official match lasts **{}**. Both teams agree on the time and the server.'
        boxes = text_box('Current text', 'beside-title', 'Visitors see it until you bring the older version back.',
                         f'<dl class="text-edit__changes"><dt>Only in the older version</dt><dd>{line.format("30 minutes")}</dd>'
                         f'<dt>Only in the current text</dt><dd>{line.format("20 or 30 minutes")}</dd></dl>'
                         f'<textarea class="input input--area" rows="{rows}" readonly aria-label="The whole current text">{e(RULES)}</textarea>',
                         beside=True, back='Back to the older version') + preview.replace(' text-edit__beside', '')
    if version == 'old':
        notice = (f'<div class="alert alert--info">{icon("circle-alert", "alert__icon")}<div class="alert__body">'
                  '<p>The <a href="#beside-title">older version</a> is from the old website and cannot be brought back. Copy what you need from it into the current text.</p></div></div>')
        boxes = preview.replace(' text-edit__beside', '') + text_box(
            'Older version', 'beside-title', f'Saved on {when("2014-03-03T12:00:00+00:00")} on the old website.',
            f'<div {region} aria-labelledby="beside-title">{shift_headings(RULES_HTML, 2) * 3}</div>', beside=True, back='Back to the current text')
    versions = ''
    if title == 'Edit Rules' and not (first or conflict):
        links = ''.join(f'<li><a href="{href}" target="_blank" rel="noopener">{when(at)}</a> · {by}</li>' for href, at, by in [
            ('rules-version.html', '2026-10-03T19:10:00+00:00', 'vhackett'), ('#version', '2026-10-01T16:04:00+00:00', 'blinkfast'),
            ('rules-version-old.html', '2014-03-03T12:00:00+00:00', 'old website')])
        versions = (f'<details class="search-fold text-edit__versions"><summary class="search-fold__toggle"><span>Older versions (3)</span>{icon("chevron-down", "search-fold__chevron")}</summary>'
                    f'<div class="widget"><p>Each opens in a new tab, so what you typed here stays.</p><ul>{links}</ul></div></details>')
    button, label = 'Save changes', 'Text'
    if conflict:
        button, label = 'Replace their text', 'Your text'
    if version == 'markdown':
        button, label = 'Bring this text back', 'Older version'
    if version == 'old':
        label = 'Current text'
    optional = '' if first or conflict or version == 'markdown' else ' <span class="field__optional">optional</span>'
    trail = '<li><a href="rules-edit.html">Edit</a></li>' if version else ''
    current = 'Older version' if version else title if crumb[0] == 'Home' else 'Edit'
    body = f'''
<nav class="breadcrumb" aria-label="Breadcrumb"><ol><li><a href="pages.html">Pages</a></li><li><a href="{crumb[1]}">{crumb[0]}</a></li>{trail}<li><span aria-current="page">{current}</span></li></ol></nav>
{page_head(title)}
{notice}
<div class="text-edit">
  <form class="form" action="#" novalidate autocomplete="off">
    <div class="form-section"><div class="field"><label class="field__label" for="text">{label}{optional}</label>
      <textarea class="input input--area" id="text" rows="{rows}" aria-describedby="text-hint">{e(text)}</textarea>
      <p class="field__hint" id="text-hint">{hint}{MARKDOWN_HINT}</p></div></div>
    <div class="form-actions">{submit_button(button, 'Saving…')}<a class="btn btn--quiet" href="{'rules-edit.html' if version else crumb[1]}">Cancel</a></div>
    {send_lines('Saving…')}
  </form>
  {boxes}
</div>
{versions}'''
    return page(s, filename, title, body, persona='admin')


RULES_HINT = 'Without a text, only admins see the link to this page. '


def page_rules_edit(s):
    return page_text_edit(s, filename='rules-edit.html', title='Edit Rules', crumb=('Rules', 'rules-admin.html'),
                          text=RULES, html=shift_headings(RULES_HTML, 1), hint=RULES_HINT)


def page_rules_edit_first(s):
    return page_text_edit(s, filename='rules-edit-first.html', title='Edit Rules', crumb=('Rules', 'rules-admin.html'),
                          text='', html='<p class="empty">Nothing to show yet.</p>', hint='', first=True)


def page_rules_edit_conflict(s):
    return page_text_edit(s, filename='rules-edit-conflict.html', title='Edit Rules', crumb=('Rules', 'rules-admin.html'),
                          text=RULES.replace('two to twenty', 'two to fifteen'),
                          html=shift_headings(RULES_HTML, 1).replace('two to twenty', 'two to fifteen'), hint=RULES_HINT, conflict=True)


def page_rules_version(s):
    return page_text_edit(s, filename='rules-version.html', title='Older version of Rules', crumb=('Rules', 'rules-admin.html'),
                          text=RULES.replace('20 or 30', '30'), html=shift_headings(RULES_HTML, 1).replace('20 or 30', '30'), hint='', version='markdown')


def page_rules_version_old(s):
    return page_text_edit(s, filename='rules-version-old.html', title='Older version of Rules', crumb=('Rules', 'rules-admin.html'),
                          text=RULES, html=shift_headings(RULES_HTML, 1), hint=RULES_HINT, version='old')


def page_home_text_edit(s):
    return page_text_edit(s, filename='home-text-edit.html', title='Edit welcome text', crumb=('Home', 'home-admin.html'),
                          text=HOME_TEXT, rows=8, hint='Leave it empty to show the standard sentence. ',
                          html='<p>We play 2v2 and 3v3 matches all year. Read the <a href="rules.html">rules</a>, find a team, and have fun.</p>')


PAGES = [page_home, page_home_team_deactivated, page_home_no_news, page_home_own_text, page_home_admin, page_home_text_edit, page_league_pages, page_page_add, page_page_add_taken, page_page_rename, page_page_delete, page_seasons, page_maps, page_maps_counted, page_maps_none, page_map_count_as, page_rules, page_rules_admin, page_rules_rename, page_rules_edit, page_rules_edit_first, page_rules_edit_conflict, page_rules_version, page_rules_version_old, page_home_loading, page_home_failed, page_home_unread_failed, page_home_account_remembered, page_home_account_open, page_teams, page_teams_big_numbers, page_teams_inactive, page_teams_inactive_none, page_teams_deactivated, page_team, page_team_visitor, page_team_captain, page_team_admin, page_team_actions_failed, page_team_invitations_failed, page_team_sorted, page_team_sorting, page_team_member_removed, page_team_roster_17, page_team_many_rated, page_team_many_rated_20, page_team_edit, page_team_edit_error, page_team_edit_empty, page_team_edit_preview_failed, page_team_deactivate, page_team_deactivate_sending, page_team_deactivate_waiting, page_team_deactivate_no_answer, page_team_deactivated, page_team_reactivate, page_team_new, page_player, page_player_many_matches, page_player_new, page_player_invite, page_player_invite_on_team, page_player_invited, page_player_invited_by_teammate, page_player_inviting, page_player_invite_late, page_player_invite_refused, page_invitations, page_invitations_none, page_team_invited, page_team_invited_on_team, page_team_invitation_ended, page_team_invitation_accepted, page_team_invitation_accept, page_team_invitation_decline, page_player_self, page_player_admin, page_player_ban, page_player_ban_error, page_player_ban_placed, page_player_banned, page_player_banned_self, page_player_ban_already, page_player_ban_lift, page_player_ban_lifted, page_bans, page_bans_none, page_player_edit, page_player_edit_admin, page_players, page_players_loading, page_players_failed, page_players_offline, page_players_stale, page_players_server_silent, page_players_guest, page_players_long_callsign, page_players_crowd, page_players_nobody_online, page_players_only_you, page_players_search, page_players_search_bzid, page_players_without_team, page_players_search_none, page_matches, page_matches_colours, page_matches_page_4, page_matches_page_5, page_matches_search, page_matches_search_team, page_matches_year, page_matches_month, page_matches_map, page_matches_search_none, page_matches_deleted, page_matches_deleted_unrated, page_match, page_match3, page_match6, page_match6_long, page_match_big_numbers, page_match_late, page_match_colour, page_match_colour_fun, page_match_referee, page_match_admin, page_match_delete, page_match_delete6, page_match_delete_no_results, page_match_create, page_match_create_refused, page_match_create_start, page_match_create_colour, page_match_create_map, page_match_edit3, page_match_edit_limit, page_messages, page_messages_all_read, page_message, page_message_invitation, page_message_invitation_ended, page_message_compose, page_message_compose_sending, page_message_compose_offline, page_message_compose_refused, page_message_reply, page_news, page_email_notifications, page_email_notifications_start, page_email_notifications_sent, page_email_notifications_off]
PAGE_TITLES = {
    'home': 'Home page (welcome, news, your team, results)', 'home-no-news': 'Home page before the first news', 'home-own-text': 'Home page with a text the league wrote', 'home-loading': 'Home page: Your team before it arrives', 'home-failed': 'Home page: Your team when it could not load', 'home-unread-failed': 'Home page: the unread count could not load', 'home-account-remembered': 'Home page: the header from the last visit, before the check', 'home-account-open': 'Home page: the account menu behind the avatar, open', 'teams': 'Teams / league table (Active tab)', 'teams-big-numbers': 'Teams: ratings from 1735 down to 1060, each with its own rank image', 'teams-inactive': 'Teams: the Inactive tab', 'teams-inactive-none': 'Teams: the Inactive tab when every team is active', 'teams-deactivated': 'Deactivated teams (behind a link under Inactive)', 'team': 'Team page, seen by a member', 'team-visitor': 'Team page, seen by a visitor who is not logged in', 'team-captain': 'Team page, seen by its captain', 'team-admin': 'Team page, seen by an admin', 'team-actions-failed': 'Team page, seen by its captain, when the head buttons could not load', 'team-invitations-failed': 'Team page, seen by its captain, when the pending invitations could not load', 'team-sorted': 'Team page, matches sorted by date played', 'team-sorting': 'Team page right after a tap on "Played", before the sorted list arrives', 'team-member-removed': 'Team page after its captain removed a member', 'team-roster-17': 'Team page with a roster of 17, one callsign of 30 characters', 'team-many-rated': 'Team page with 64 rated matches: the line without dots, every match in the fold', 'team-many-rated-20': 'Team page with 64 rated matches, 20 rows per page chosen: the fold open, page links', 'team-edit': 'Edit a team (captain)', 'team-edit-error': 'Edit a team: the name is taken', 'team-edit-empty': 'Edit a team without a description', 'team-edit-preview-failed': 'Edit a team: the preview could not load', 'team-deactivate': 'Deactivate a team (captain)', 'team-deactivate-sending': 'Deactivate a team: half a second after the press, the button says Deactivating…', 'team-deactivate-waiting': 'Deactivate a team: eight seconds without an answer', 'team-deactivate-no-answer': 'Deactivate a team: no answer after thirty seconds, the button free again', 'team-deactivated': 'A deactivated team, seen by an admin', 'team-reactivate': 'Reactivate a team (admin)', 'team-new': 'A new team before its first match, seen by its captain', 'player': 'Another player\'s page (head and facts as on the website)', 'player-many-matches': 'A player with 14 matches: pages of 10', 'player-new': 'A player with nothing filled in yet: no team, time zone, description, or match', 'player-invite': 'Invite a player to your team: the page that asks first', 'player-invite-on-team': 'Invite a player who is on another team: the page that asks first', 'invitations': 'Team invitations: the overview, each team leads to its page', 'invitations-none': 'Team invitations of a player who has none: the sentence only', 'team-invited': 'Team page seen by a player it invited: the invitation under the head', 'team-invited-on-team': 'Team page seen by an invited player on another team: leave first, Decline only', 'team-invitation-ended': 'Team page from an old invitation link: why it is no longer open', 'team-invitation-accepted': 'Team page right after Accept: it says so, for 30 days', 'team-invitation-accept': 'Accept an invitation: the page that asks first', 'team-invitation-decline': 'Decline an invitation: the page that asks first', 'player-invited': 'A player\'s page right after you invited them', 'player-invited-by-teammate': 'A player\'s page right after you invited them, when a teammate had invited them a moment earlier', 'player-inviting': 'A player\'s page right after you invited them, while the invitation is on its way', 'player-invite-late': 'The invitation has not gone out after 2 minutes', 'player-invite-refused': 'The invitation could not be sent: why', 'player-self': 'The own player page (You, Edit profile)', 'player-admin': 'A player page seen by an admin (actions, admin comments)', 'player-edit': 'Edit the own profile (picture can be removed)', 'player-edit-admin': 'Edit a player as an admin (username, status, comments on top)', 'players': 'Players + online', 'players-loading': 'Players: Online now before the list arrives', 'players-failed': 'Players: Online now when its list could not load', 'players-offline': 'Players: Online now on a page opened without a connection', 'players-stale': 'Players: Online now when the connection was lost after it loaded', 'players-server-silent': 'Players: Online now when a game server does not answer', 'players-guest': 'Players: Online now with a callsign that matches no league account', 'players-long-callsign': 'Players: Online now with a callsign of 30 characters', 'players-crowd': 'Players: Online now on a busy evening, 32 online, every group closed', 'players-nobody-online': 'Players when nobody is online (seen by a visitor)', 'players-only-you': 'Players when only you are online', 'players-search': 'Players: a search finds the members of a team', 'players-search-bzid': 'Players: a search by BZID', 'players-without-team': 'Players without a team', 'players-search-none': 'Players: a search finds nobody', 'matches-page-4': 'Matches, page 4 of 56: the page links', 'matches-page-5': 'Matches, page 5 of 56: the page links', 'matches-search': 'Matches: the search for two teams', 'matches-search-team': 'Matches: the search for one team', 'matches-year': 'Matches of a year, with links to its months', 'matches-month': 'Matches of a month', 'matches-map': 'Matches on a map in a season', 'matches-search-none': 'Matches: a search finds none',
    'matches': 'Match list (2 to n teams)', 'matches-match-deleted': 'Matches right after an admin deleted a rated match',
    'matches-match-deleted-unrated': 'Matches right after an admin deleted an unrated match',
    'matches-colours': 'Matches with sides that have no league team', 'match-colour': 'Match of a colour against a team', 'match-colour-fun': 'Fun match of two colours', 'match-create-start': 'Enter a match: the empty form', 'match-create-colour': 'Enter a match: a side without a league team, its colour forgotten', 'match-create-map': 'Enter a match: a new map, its name forgotten', 'match': 'Match detail', 'match-create': 'Enter a match (form)', 'match-create-refused': 'Enter a match: the form had expired', 'match-edit-3': 'Edit a match of three teams', 'match-edit-limit': 'Edit a match at the league\'s limit of teams', 'messages': 'Inbox', 'messages-all-read': 'Inbox when every message is read',
    'message': 'Single message', 'message-invitation': 'The private message of a new invitation: its link opens the team page here', 'message-invitation-ended': 'A message from the league: an invitation ended', 'message-compose': 'New message (“To” open, grouped)', 'message-compose-sending': 'New message: half a second after Send', 'message-compose-offline': 'New message: sent without a connection, the same line as without an answer, the text kept', 'message-compose-refused': 'New message: the form had expired',
    'message-reply': 'Reply (recipients filled in)', 'news': 'News',
    'email-notifications-start': 'E-mail notifications: off, no address yet', 'email-notifications-sent': 'E-mail notifications: the link is on its way',
    'email-notifications': 'E-mail notifications: on', 'email-notifications-off': 'E-mail notifications: off, the address is kept',
    'player-ban': 'Ban a player from league matches (admin): 2 weeks chosen, the end named', 'player-ban-error': 'Ban a player: sent empty', 'player-ban-placed': 'A player page right after the admin banned them', 'player-banned': 'The page of a banned player, seen by another player', 'player-banned-self': 'The page of a banned player, seen by themself', 'player-ban-already': 'Ban a player whose ban runs already', 'player-ban-lift': 'Lift a ban: the page that asks first', 'player-ban-lifted': 'A player page right after the admin lifted the ban', 'bans': 'Bans: running, lifted early, ended, and one from the old website', 'bans-none': 'Bans when nobody is banned',
    'home-admin': 'Home page, seen by an admin: "Edit welcome text"', 'home-text-edit': 'Edit the welcome text (admin)',
    'pages': 'Pages: the texts the league writes itself (admin)', 'rules': 'A page the league wrote', 'rules-admin': 'A page the league wrote, seen by an admin',
    'rules-edit': 'Edit a page, with its preview', 'rules-edit-first': 'Edit a page for the first time: its text is from the old website',
    'rules-edit-conflict': 'Edit a page: another admin saved first',
    'rules-version': 'An older version of a page, beside the current text', 'rules-version-old': 'An older version from the old website, only to copy from',
    'rules-rename': 'Rename Rules or FAQ: the name only', 'page-add': 'Add a page', 'page-add-taken': 'Add a page: the address is taken',
    'page-rename': 'Rename a page, or change its address', 'page-delete': 'Delete a page: the page that asks first',
    'seasons': 'The running season: standings, numbers, maps, players', 'maps': 'Maps: the names the matches have (referee)', 'maps-counted': 'Maps right after one name counts as another',
    'maps-none': 'Maps before any match names one', 'map-count-as': 'Let one name of a map count as another',
    'match-3': 'Match with 3 teams',
    'match-6': 'Match with 6 teams (a shared 4th, no colour, no players recorded)', 'match-6-long': 'A match of six teams with long team names', 'match-big-numbers': 'A match won 27:25 in 45 minutes, ratings far from the start; 120 unread show as 99+',
    'match-late': 'A match entered late (tag under the headline, note above the entry line)',
    'match-referee': 'Match detail as referee (edit)',
    'match-admin': 'Match detail as admin (edit, delete)',
    'match-delete': 'Delete a match: the page that asks first', 'match-delete-6': 'Delete a match of six teams, not rated',
    'match-delete-no-results': 'Delete an old match without results',
}


# --------------------------------------------------------------------------
# Specimen (design-system overview for the reviewer)
# --------------------------------------------------------------------------

def specimen(s: dict) -> str:
    pal = {p['token']: p for p in s['palette']}
    swatches = ''.join(f'''<li class="ds-swatch">
  <span class="ds-swatch__chip" style-token="{p["token"]}"></span>
  <span class="ds-swatch__name">{e(p["name"])}</span><code>{p["hex"]}</code><code>{p["token"]}</code>
  <span class="ds-swatch__role">{e(p["role"])}</span></li>''' for p in s['palette'])
    rows = ''
    for fg, bg, label, kind in s['contrast']:
        r = ratio(pal[fg]['hex'], pal[bg]['hex'])
        g = grade(r, kind)
        rows += (f'<tr><td>{e(label)}</td><td><code>{pal[fg]["name"]}</code> on <code>{pal[bg]["name"]}</code></td>'
                 f'<td class="num">{r:.2f}:1</td><td>{g}{" (Text)" if kind == "text" else " (UI)" if kind == "ui" else " (large)"}</td></tr>')
    fonts = ''.join(f'<li><strong>{e(f["family"])}</strong> — {e(f["role"])} <span class="muted">({e(f["axes"])})</span></li>' for f in s['fonts'])
    principles = ''.join(f'<li>{p}</li>' for p in s['principles'])
    idea = ''.join(f'<p>{p}</p>' for p in s['idea'])
    pages = ''.join(
        f'<li class="ds-page"><a href="pages/{k}.html">{e(v)}</a> '
        f'<span class="muted">· Shots: <a href="shots/mobile/{k}.png">mobile</a> / <a href="shots/desktop/{k}.png">Desktop</a></span></li>'
        for k, v in PAGE_TITLES.items() if (ROOT / s['id'] / 'pages' / f'{k}.html').exists())
    tiers = ''.join(f'<li>{tier_badge(r, rated)}<span>{e(d.tier_of(r, rated)[2])}</span></li>'
                    for r, rated in [(1260, True), (1225, True), (1190, True), (1150, True), (1200, False)])
    if 'rank_images' in FEAT:
        tiers = ''.join(f'<li>{rating_with_rank(r)}<span>Rating {r if r > 700 else "below 800"}'
                        f'{"+" if r == 1900 else ("–" + str(r + 99) if r > 700 else "")}</span></li>'
                        for r in range(1900, 600, -100))
    swatch_css = ''.join(f'[style-token="{p["token"]}"]{{background:var({p["token"]})}}' for p in s['palette'])
    (ROOT / s['id'] / 'css' / 'specimen-swatches.css').write_text(swatch_css + '\n')

    return f'''<!DOCTYPE html>
<html lang="en" data-theme="{s.get("theme_attr", s["id"])}" data-variant="{s["id"]}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>{e(s["name"])} · Design system</title>
<link rel="stylesheet" href="css/system.css">
<link rel="stylesheet" href="css/specimen-swatches.css">
<script src="js/menu.js" defer></script>
</head>
<body class="page page--specimen">
{header(None, None).replace('href="home.html"', 'href="pages/home.html"').replace('href="teams.html"', 'href="pages/teams.html"').replace('href="news.html"', 'href="pages/news.html"').replace('href="match.html"', 'href="pages/match.html"').replace('href="matches.html"', 'href="pages/matches.html"').replace('href="players.html', 'href="pages/players.html')}
<main id="main" class="site-main ds">
<header class="page-head">
  <p class="page-head__kicker">Design system · theme <code>{s["theme_value"]}</code></p>
  <h1 class="page-head__title">{e(s["name"])}</h1>
  <p class="page-head__lede">{s["tagline"]}</p>
</header>

<section class="ds-section"><h2 class="section-title">Idea</h2><div class="cms-text">{idea}</div>
<h3>Principles</h3><ol class="ds-principles">{principles}</ol></section>

<section class="ds-section"><h2 class="section-title">Example pages</h2><ul class="ds-pages">{pages}</ul></section>

<section class="ds-section"><h2 class="section-title">Colour</h2><ul class="ds-swatches">{swatches}</ul>
<h3>Contrasts (calculated, WCAG 2.2)</h3>
<div class="table-wrap"><table class="data-table ds-contrast"><thead><tr><th scope="col">Use</th><th scope="col">Pair</th><th scope="col" class="col-num">Contrast</th><th scope="col">Level</th></tr></thead><tbody>{rows}</tbody></table></div></section>

<section class="ds-section"><h2 class="section-title">Typography</h2><ul class="ds-fonts">{fonts}</ul>
<div class="ds-type">
  <p class="ds-type__label">Display / Hero</p><p class="cms-hero__title">Welcome to Owl League</p>
  <p class="ds-type__label">H1</p><p class="page-head__title">Wilkinson, Swift and Fadel</p>
  <p class="ds-type__label">H2</p><p class="section-title">Online now</p>
  <p class="ds-type__label">Body text</p><p>Every official match moves the rating of both teams. Łukasz, Ştefan, Zoë and Løkke all keep their diacritics.</p>
  <p class="ds-type__label">Numbers (tabular)</p><p class="ds-numbers num">1260 1259 1244 1237 −7 +14 ±0</p>
  <p class="ds-type__label">Score</p><p class="standing__num num">5</p>
</div></section>

<section class="ds-section"><h2 class="section-title">Components</h2>
<h3>Buttons</h3>
<div class="ds-row">
  <a class="btn btn--cta" href="#">{icon("log-in", "btn__icon")}<span>Log in</span></a>
  <button class="btn btn--primary" type="button">Save result</button>
  <button class="btn btn--secondary" type="button">Reply to all</button>
  <button class="btn btn--quiet" type="button">Cancel</button>
  <button class="btn btn--danger" type="button">Delete team</button>
  <button class="btn btn--primary" type="button" disabled>Disabled</button>
  <button class="btn btn--primary is-focus-demo" type="button">Focus</button>
</div>
<h3>Links &amp; focus</h3>
<p>A <a href="#">normal link</a> in text, a <a href="#" class="is-focus-demo">focused link</a>.</p>
<h3>Tags, deltas, counters</h3>
<div class="ds-row">{type_tag("official")} {type_tag("fun")} {delta(1246, 1260)} {delta(1258, 1244)} {delta(1200, 1200)} <span class="count">2</span> <span class="count count--neutral">8</span></div>
<h3>{"Rank images" if "rank_images" in FEAT else "Rank badges"}</h3>
<ul class="legend__list">{tiers}</ul>
<h3>Record pie</h3>
<p>Won, drawn, and lost of a team's official two-team matches. The numbers stay the words, the pie only reinforces them; every share stands under its number. No red: won and lost use the rating gain and fall colours.</p>
<div class="ds-records">{"".join(f'<div class="ds-record"><p class="ds-type__label">{e(label)}</p>{record_block(w, dr, l)}</div>' for w, dr, l, label in d.RECORD_SAMPLES)}</div>
<h3>Rating line</h3>
<p>How the rating moved: one step per rated match, in played order, against the start rating as the base line. Gains above it are tinted green, falls below it plum; the sentence says the same in words, with the change since the start. The start rating stands left of where the line begins, “now” right of it; the note names the span of matches. The pie stays on the team page; on the home page the line follows the numbers.</p>
<div class="ds-records">{"".join(f'<div class="ds-record"><p class="ds-type__label">{e(label)}</p>{rating_line_block(start, steps, f"rline-sample-{i}")}</div>' for i, (start, steps, label) in enumerate(d.RATING_LINE_SAMPLES))}</div>
<h3>Wide table</h3>
<p>A table wider than its box scrolls sideways inside its frame. While it is wider, the frame is a tab stop named by the caption, so the arrow keys scroll it; the ring is the links' ring. A shadow shows the side where more is hidden. A table that fits gets none of this.</p>
<div class="ds-wides">{"".join(wide_table_demo(i, state) for i, state in enumerate(("At rest: more to the right", "Reached with Tab")))}</div>
<h3>Notices</h3>
<div class="ds-stack">
  <div class="alert alert--info">{icon("info", "alert__icon")}<div class="alert__body"><p class="alert__title">Info</p><p>Season 12 starts on 3 October.</p></div></div>
  <div class="alert alert--success">{icon("circle-check", "alert__icon")}<div class="alert__body"><p class="alert__title">Saved</p><p>The match result has been saved and ratings were updated.</p></div></div>
  <div class="alert alert--warning">{icon("triangle-alert", "alert__icon")}<div class="alert__body"><p class="alert__title">Heads up</p><p>This invitation expires in 2 days.</p></div></div>
  <div class="alert alert--error">{icon("circle-alert", "alert__icon")}<div class="alert__body"><p class="alert__title">Could not save</p><p>Choose a team other than team 1.</p></div></div>
</div>
<h3>Form</h3>
<div class="ds-form">
  <div class="field"><label class="field__label" for="ds1">Team name</label><input class="input" id="ds1" value="Night Owls" aria-describedby="ds1h"><p class="field__hint" id="ds1h">Up to 50 characters.</p></div>
  <div class="field has-error"><label class="field__label" for="ds2">Score</label><input class="input input--num" id="ds2" value="abc" aria-invalid="true" aria-describedby="ds2e ds2h"><p class="field__error" id="ds2e">{icon("circle-alert", "field__error-icon")}Enter a whole number.</p><p class="field__hint" id="ds2h">Whole numbers, 0 or more.</p></div>
  <fieldset class="field has-error" aria-describedby="ds6e ds6h"><legend class="field__label">Type</legend><label class="check"><input type="radio" name="ds6" aria-invalid="true"> Official match</label><label class="check"><input type="radio" name="ds6" aria-invalid="true"> Fun match</label><p class="field__error" id="ds6e">{icon("circle-alert", "field__error-icon")}Choose official or fun.</p><p class="field__hint" id="ds6h">Official matches count toward the team rating, fun matches don’t.</p></fieldset>
  <div class="field"><label class="field__label" for="ds5">Location <span class="field__optional">optional</span></label><input class="input" id="ds5" value=""><p class="field__hint">Required fields stay unmarked (and carry <code>required</code>); only optional fields say “optional”.</p></div>
  <div class="field"><label class="field__label" for="ds3">Duration</label><select class="select" id="ds3"><option>30 minutes</option></select></div>
  <div class="field"><label class="field__label" for="ds4">Focus state</label><input class="input is-focus-demo" id="ds4" value="focused"></div>
</div>
<h3>Choosing players and teams (picker)</h3>
<p>One widget for the recipients of a message (“To”: players and teams in one field, suggestions grouped) and the participants of a match (players only). Tom Select markup. Search from 1 character: exact match, then prefix, then “contains”, per group.</p>
<div class="ds-pickers">
  <div><p class="ds-type__label">Empty</p>{picker("dsp1", "Players", hint=PLAYER_HINT)}</div>
  <div><p class="ds-type__label">Filled</p>{picker("dsp2", "Players", ["candido.herzog", "vhackett", "Zoë_K"], hint=PLAYER_HINT)}</div>
  <div><p class="ds-type__label">Open with matches (“k”)</p>{picker("dsp3", "Players", ["Løkke"], query="k", groups=[(None, picker_search("k", exclude=["Løkke"])[:4])])}</div>
  <div><p class="ds-type__label">Open with groups (match, team chosen, field empty)</p>{picker("dsp4", "Players", ["candido.herzog"], groups=[("Members of Treutel-Olson", ["player", "tankgirl", "vhackett"])], status="Type a callsign to find other players.")}</div>
  <div><p class="ds-type__label">Searching</p>{picker("dsp5", "Players", query="bli", status="Searching…")}</div>
  <div><p class="ds-type__label">No matches</p>{picker("dsp6", "Players", query="xq", status="No player matches “xq”.")}</div>
  <div><p class="ds-type__label">“To” of a message: players and teams, grouped (“le”)</p>{picker("dsp7", "To", ["vhackett", ("Treutel-Olson", "team")], query="le", groups=to_groups("le", ["vhackett", "Treutel-Olson"]), hint=TO_HINT)}</div>
  <div><p class="ds-type__label">Error (with a summary at the top)</p>
    {field_error_summary([('dsp8', 'To: Add at least one player or team.')], focus=False)}
    {picker("dsp8", "To", error="Add at least one player or team.", hint=TO_HINT)}</div>
</div>
<h3>Player chips</h3>
<ul class="chip-list">{"".join(f'<li><a class="player-chip" href="#">{avatar(p[0])}<span class="player-chip__name">{e(p[0])}</span><span class="player-chip__team">{e(p[1] or "no team")}</span></a></li>' for p in d.PLAYERS[:4])}</ul>
</section>
</main>
{footer(None, s)}
</body>
</html>
'''


# --------------------------------------------------------------------------

def load_system(system_id: str) -> dict:
    s = json.loads((ROOT / system_id / 'system.json').read_text())
    if 'extends' in s:
        parent = load_system(s['extends'])
        for key in ('palette', 'contrast', 'fonts'):
            s[key] = parent[key] + s.get(f'{key}_add', [])
        for key in ('theme_attr',):
            s.setdefault(key, parent.get(key, parent['id']))
    return s


REPO = ROOT.parent
ASSET_COPIES = {
    'rank_images': [(REPO / 'assets/images/ranks', 'img/ranks')],
    'legacy_icons': [(REPO / 'web/themes/Simple orange/img', 'img/legacy'), (TOOLS / 'legacy', 'img/legacy')],
    'mascots': [(REPO / 'assets/images/owl-mascot-tank.svg', 'img/owl-mascot-tank.svg'),
                (REPO / 'assets/images/owl-mascot-busy.svg', 'img/owl-mascot-busy.svg'),
                (TOOLS / 'bzflag/world.svg', 'img/world.svg')],
}


def copy_assets(sdir: Path) -> None:
    for feature, copies in ASSET_COPIES.items():
        if feature not in FEAT:
            continue
        for src, dest in copies:
            target = sdir / dest
            if src.is_dir():
                target.mkdir(parents=True, exist_ok=True)
                for f in src.iterdir():
                    if f.suffix in ('.png', '.svg'):
                        shutil.copy(f, target / f.name)
            else:
                target.parent.mkdir(parents=True, exist_ok=True)
                shutil.copy(src, target)
    # Same flags as the app: the lipis/flag-icons Composer package.
    (sdir / 'img/flags').mkdir(parents=True, exist_ok=True)
    for code in d.COUNTRIES:
        shutil.copy(REPO / f'vendor/lipis/flag-icons/flags/4x3/{code.lower()}.svg', sdir / f'img/flags/{code.lower()}.svg')
    shutil.copy(REPO / 'assets/images/owl-favicon.svg', sdir / 'img/owl-favicon.svg')
    # Pictures players uploaded, drawn for the demo.
    (sdir / 'img/demo').mkdir(parents=True, exist_ok=True)
    for f in (TOOLS / 'demo').iterdir():
        shutil.copy(f, sdir / 'img/demo' / f.name)


def build(system_id: str) -> None:
    global FEAT
    sdir = ROOT / system_id
    s = load_system(system_id)
    FEAT = set(s.get('features', []))
    copy_assets(sdir)
    (sdir / 'pages').mkdir(exist_ok=True)
    (sdir / 'js').mkdir(exist_ok=True)
    shutil.copy(TOOLS / 'menu.js', sdir / 'js' / 'menu.js')
    shutil.copy(TOOLS / 'scroll-region.js', sdir / 'js' / 'scroll-region.js')
    shutil.copy(TOOLS / 'rline-tooltip.js', sdir / 'js' / 'rline-tooltip.js')
    shutil.copy(TOOLS / 'description-preview.js', sdir / 'js' / 'description-preview.js')
    shutil.copy(TOOLS / 'online-groups.js', sdir / 'js' / 'online-groups.js')
    (sdir / 'css').mkdir(exist_ok=True)
    shutil.copy(TOOLS / 'base.css', sdir / 'css' / 'base.css')
    # The fonts are the app's own (assets/fonts), so the mockup never drifts.
    (sdir / 'fonts').mkdir(exist_ok=True)
    for f in (REPO / 'assets/fonts').iterdir():
        shutil.copy(f, sdir / 'fonts' / f.name)
    for fn in PAGES:
        name, doc = fn(s)
        (sdir / 'pages' / name).write_text(reader_times(doc))
    (sdir / 'index.html').write_text(reader_times(specimen(s)))
    print(f'built {system_id}')


if __name__ == '__main__':
    for sid in sys.argv[1:] or SYSTEMS:
        build(sid)
