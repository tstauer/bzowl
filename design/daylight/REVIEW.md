# Review: Daylight screenshots

Reviewed: all 19 shots in [`shots/`](shots/) (9 desktop, 10 mobile) on 2026-09-27.

**In short:** not "AI slop", but a disciplined design-system mockup with real structure.
There are, however, a handful of AI and mockup blemishes (mainly duplicated content and
small breaches of its own rules) that need fixing before a presentation. The substance is
there; the content needs care in a few places.

---

## 1. "AI slop" assessment

Slop would be: muddy gradients, glassmorphism, eight accent colours, generic charts,
lorem ipsum, inconsistent radii. None of that is here.

### What speaks against slop

- **The numbers add up.** 1246 + 14 = 1260 ✓, 1258 − 14 = 1244 ✓. Six teams tied at 1200
  are correctly listed as `=6`, followed by rank 12 (competition ranking) ✓. Team names
  and results are consistent across pages (Home → Match #20 → table).
- **Fixtures instead of made-up data:** "Treutel-Olson", "Wilkinson, Swift and Fadel" are
  Faker names from the project's real fixtures: realistic, not generated for decoration.
- **A documented system:** the [specimen](shots/desktop/specimen.png) contains a measured
  WCAG contrast table, colour tokens with hex values, and error and focus states. That is
  care, not slop.
- **The rules are (mostly) kept:** "blue orients, orange acts" runs throughout: login,
  primary buttons, the Winner badge and "New" labels in tangerine, everything else in
  ultramarine.

### What still smells of AI or mockup (the tells)

1. **Duplicates on the news page** ([desktop/news.png](shots/desktop/news.png)):
   "Season 12 starts on 3 October" and "New server: Practice" each appear **twice,
   identically**. A classic filler slip, and the strongest sign of slop in the set.
2. **Decorative shapes in the hero** ([desktop/home.png](shots/desktop/home.png)): an
   orange circle and a blue half-sphere are the only meaningless elements in an otherwise
   strictly semantic system: exactly the geometric blobs AI likes to scatter in hero
   sections.
3. **Meta copy:** "Everything below this line is maintained by the league council."
   describes the CMS architecture instead of helping the user.
4. **Staccato headline:** "Find a team. Fix a date. Play the match." It works, but it is
   the AI copywriting pattern par excellence.
5. **Score −7** in "Abbott, Dach and Marquardt 2 : −7 Halvorson-Gulgowski": a negative
   final match score is questionable in the domain (or a bold edge-case test without an
   explanation).
6. **Smaller inconsistencies:** Home shows "8 players online" but only 6 chips, without
   "+2 more"; in the match form "referee" appears as a selectable player.

---

## 2. UX assessment

### Strengths

- **Exemplary error handling** ([desktop/match-create.png](shots/desktop/match-create.png)):
  an error summary at the top ("1 problem needs your attention", with an anchor link)
  plus an inline error that names the field *and* the fix. On top of that the warning
  "Changing the type … recalculates all later ratings": relevant to the domain, not
  generic.
- **Status never by colour alone:** "Winner"/"Defeated" as words, rating deltas with
  arrow + sign + colour (redundantly coded, WCAG 1.4.1), rank badges as a letter *in* a
  shape.
- **Match detail** ([desktop/match.png](shots/desktop/match.png)): a mirrored
  winner/loser layout with a large score, the audit line "Last edited by referee", a
  metadata grid: very easy to scan.
- **Mobile:** a tab bar at the bottom with icon + label, a visible focus ring
  ([mobile/focus.png](shots/mobile/focus.png)), 48 px targets. A shot just for the focus
  state shows awareness of accessibility.
- **Edge cases thought through:** long team names (truncated "Wilkinson, S…"), teams
  without a row ("—"), "Show deactivated teams", the "What do the badges mean?"
  explainer.

### Weaknesses

1. **No pagination** on [desktop/players.png](shots/desktop/players.png):
   "112 registered players", but only 16 rows, then the footer.
2. **"Create a team" for logged-out visitors** ([desktop/teams.png](shots/desktop/teams.png)):
   the primary button is visible although "Log in" is shown at the top. Hide it, or
   redirect as "Log in to create a team".
3. **Active state inconsistent across breakpoints:** desktop marks the active nav item
   **orange**, mobile with a **blue** bar. By the system's own rule ("orange acts, blue
   orients"), "you are here" is orientation, so both should be blue. Desktop breaks its
   own system.
4. **News page too empty:** cards at ~65% width, dead space to the right and below. A
   full list surface (its own rule: "lists are one surface with rows") would be more
   honest.
5. **Pastel avatar tints** (pink, lilac, mint, yellow) break the rule "tints only for
   status": helpful in practice, but an uncommented breach of its own rules.
6. Small things: the breadcrumb "Match #20" (an internal ID instead of a meaningful name);
   on phones "· 30 min" breaks onto its own line with a leading dot; the date input
   renders the US format "09/26/2026", while "26 Sep 2026" is used everywhere else; in
   [mobile/focus.png](shots/mobile/focus.png) the tab bar covers the value "13.13" (check
   the bottom padding).

---

## 3. UI assessment

- **Typography is the greatest strength.** Atkinson Hyperlegible, with mono digits only
  for numbers that are compared, is a clever choice that suits the audience (older
  BZFlag players). A clear scale, bold display sizes.
- **Colour:** the complementary pair ultramarine/tangerine is strong, but its fixed
  meanings make it disciplined rather than loud. Contrasts look clean everywhere (dark
  text on orange, not white).
- **Surfaces:** white cards on lavender grey, borders instead of shadows, a medium
  radius: clean, but (as the [README](README.md) itself admits) "close to the generic app
  look". The owl logo and the mono scores are the only anchors of identity. If the system
  is to get more personality, this is exactly where to add it, without giving up the
  strictness.

---

## 4. Checklist: fixes

### P1: content and mockup blemishes (before any presentation)

- [x] Remove the duplicate news (one card each for "Season 12" / "New server: Practice")
- [x] Drop the meta sentence in the hero ("Everything below this line …")
- [x] Question the decorative shapes in the hero (drop them, or give them a meaning)
- [x] Explain score −7 (edge case) or correct it
- [x] Remove "referee" from the player choice in the match form (or justify it as a feature)
- [x] Online chips on Home: match the number of chips and the "8 players" count ("+2 more" or show all)

### P2: UX gaps and rule breaches

- [x] Add pagination to the players page (112 players, 16 rows)
- [x] Settle "Create a team" for anonymous users (hide it, or redirect to login)
- [x] Make the desktop active indicator blue (or adjust the rule in the README)
- [x] News page: full width or a list surface instead of half-empty cards
- [x] Declare the avatar tints in the README as a deliberate exception
- [x] Check the tab bar overlap on mobile (value "13.13" covered in mobile/focus.png)

### P3: polish

- [x] Replace the breadcrumb "Match #20" with a meaningful name (or keep the ID on purpose)
- [x] Fix the "· 30 min" line break on mobile (leading dot)
- [x] Align the date input locale with the display format ("09/26/2026" vs. "26 Sep 2026")
- [ ] Strengthen the anchors of identity (owl, mono scores) without breaking the colour and tint rules

As of 2026-09-27: done, or decided with reasons; see
[README → Decisions from the review](README.md#decisions-from-the-review-2026-09-27).

---

## 5. Checklist: tracing the review

- [ ] [desktop/home.png](shots/desktop/home.png): hero, widgets, "How the league works"
- [ ] [desktop/news.png](shots/desktop/news.png): duplicates, empty space
- [ ] [desktop/teams.png](shots/desktop/teams.png): table, badges, `=6` ranks, "Create a team"
- [ ] [desktop/players.png](shots/desktop/players.png): online section, missing pagination
- [ ] [desktop/match.png](shots/desktop/match.png): scoreboard, rating deltas, audit line
- [ ] [desktop/match-create.png](shots/desktop/match-create.png): error summary, radio cards
- [ ] [desktop/messages.png](shots/desktop/messages.png): inbox, "New" labels
- [ ] [desktop/message.png](shots/desktop/message.png): recipient chips, thread context
- [ ] [desktop/specimen.png](shots/desktop/specimen.png): tokens, contrast table, components
- [ ] [mobile/home.png](shots/mobile/home.png): hero line breaks, stacked widgets
- [ ] [mobile/match.png](shots/mobile/match.png): stacked scoreboard, "· 30 min" line break
- [ ] [mobile/match-create.png](shots/mobile/match-create.png): stacked form sections
- [ ] [mobile/focus.png](shots/mobile/focus.png): focus ring, tab bar overlap
- [ ] [mobile/messages.png](shots/mobile/messages.png), [mobile/message.png](shots/mobile/message.png),
      [mobile/news.png](shots/mobile/news.png), [mobile/players.png](shots/mobile/players.png),
      [mobile/teams.png](shots/mobile/teams.png), [mobile/specimen.png](shots/mobile/specimen.png):
      nothing else stands out
