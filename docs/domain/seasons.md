# Seasons Domain

## Overview

A season is a calendar quarter: Winter (January to March), Spring (April to June), Summer
(July to September), and Fall (October to December). Seasons follow the calendar so admins
have no work with them: nothing to create, close, or recalculate (product decision 2026-10).
A season shows team standings, a few season figures, the most played maps, and the most active
players, to inform players and spur them on.

Nothing about a season is stored. Every page is computed from the recorded matches, so a
match entered late, corrected, or deleted changes its season at once.

## Rules

| Rule | Where |
|---|---|
| A season starts at the first moment of its quarter and ends at the first moment of the next one (half-open), in league time (UTC). A match at 31 Mar 23:59:59 UTC is in Winter, one at 1 Apr 00:00 UTC in Spring. | `src/Service/Season.php` |
| The league has every season from the one of its first match up to the current one. Earlier and later seasons do not exist (404). A league without matches still has the current season. | `src/Service/SeasonCalendar.php` |
| **Standings** count official matches between league teams only. A match with a side that has no team, only a color, is left out as a whole ([matches.md](matches.md#business-rules), "Sides without a team"); it still counts in the season figures and for the activity of its players. Win, draw, and loss come from `MatchRanking`, the rule the match pages and the ELO rating share; a shared win counts as a win for each tied leader. | `src/Service/SeasonStandingsCalculator.php` |
| Points per win, draw, and loss are container parameters, `season.points.win/draw/loss` in `config/services.yaml` (default 4, 2, 1: a loss still earns a point, so playing is worth more than not playing). | `src/Service/SeasonParameters.php` |
| Order: points, then wins, then draws. Teams equal on all three share a position (1, 1, 3) and are listed by name. | `SeasonStandingsCalculator`, `SeasonService` |
| The rating column shows each team's rating at the season end, which is today's rating while the season runs. | `MatchResultRepository::findLatestRatingsPerTeam($before)` |
| **Activity score:** one point per 15 minutes of match time, official and fun matches alike. Teams and players share this rule: per season on the season page, and over the last 45 days (`ActivityScore::RECENT_WINDOW`) on the team list, the player list, and the profile. The profile also counts every match the player was recorded in. | `src/Service/ActivityScore.php` |
| The **most active players** list every player recorded in at least one match of the season, by activity score; equal scores share a position. Participants are recorded best effort, so the page says that only recorded players count. Deleted accounts are left out. | `SeasonService`, `MatchParticipationRepository::findActivityRowsBetween()` |
| Season figures: official matches, fun matches, active teams (teams in the standings), and active players (players in the list). | `templates/pages/season/show.html.twig` |
| The **most played maps** list every map of the season's matches, official and fun, by the number of matches; equal numbers share a position and are listed by name. Names that count as one map ([matches.md](matches.md#business-rules), "Two names for one map") are counted together, and so are "HiX" and "hix": the spelling most matches have is shown. A match without a map counts in the season figures only, so the maps can add up to less; the page has no sentence about it. A name leads to the matches the row counts, in the match list (`/matches?map=hix&when=fall-2026`), for those who may see matches. A season without any map has no such section (all decided by the user, 2026-12-28). | `SeasonService::buildMaps()`, `MatchRepository::findMapsBetween()` |

## Routes

### SeasonController (`src/Controller/SeasonController.php`)

| Route name | Method | Path | Permission |
|---|---|---|---|
| `app_season_current` | GET | `/seasons` | `SEASON_VIEW` |
| `app_season_show` | GET | `/seasons/{period}-{year}` (e.g. `/seasons/summer-2026`) | `SEASON_VIEW` |

`/seasons` shows the running season and then the past seasons with their winners. A single
season page has a breadcrumb back to `/seasons`. Both have previous and next season links.

`SEASON_VIEW` is granted to anonymous visitors and to every group in `config/services.yaml`
(next to `MATCH_VIEW`, since seasons show match data). `PermissionVoter` decides; there is
no season voter. Players get the permission with their next login, because group
permissions are written to the user at login.

The menu entry "Seasons" is not a primary entry: on phones with the Daylight tab bar it sits
in the menu sheet.

## Layout

Mobile first: each section is a card. Standings, maps, and the player list stay real tables on
phones (`.table--ranking`, `assets/styles/components/_standings.scss`): position, name, and
one or two numbers; the columns that do not fit move into a second line under the name. From
a container width of 37.5rem the extra columns show and the second line goes. Season pages
render no per-viewer text, so the HTML is the same for every anonymous visitor.

## Tests

- `tests/Service/SeasonTest.php`, `tests/Service/SeasonCalendarTest.php`, `tests/Enum/SeasonPeriodEnumTest.php` — boundaries, neighbours, slugs, available seasons
- `tests/Service/SeasonStandingsCalculatorTest.php`, `tests/Service/ActivityScoreTest.php`, `tests/Service/SeasonServiceTest.php`
- `tests/Repository/MatchResultRepositoryTest.php`, `MatchRepositoryTest.php`, `MatchParticipationRepositoryTest.php` — the season queries
- `tests/Application/SeasonPageTest.php`, `tests/e2e/season.spec.ts` — pages, phone layout, navigation
- `tests/Application/SeasonMapsPageTest.php`, `tests/e2e/season_maps.spec.ts` — the maps, long names, every theme

## Related files

- `src/Enum/SeasonPeriodEnum.php`
- `src/Service/Season.php`, `src/Service/SeasonCalendar.php`, `src/Service/SeasonParameters.php`
- `src/Service/SeasonStanding.php`, `src/Service/SeasonStandingsCalculator.php`, `src/Service/SeasonService.php`
- `src/Service/ActivityScore.php`
- `src/Dto/SeasonViewData.php`, `src/Dto/SeasonStandingRowViewData.php`, `src/Dto/SeasonPlayerActivityViewData.php`, `src/Dto/SeasonMapViewData.php`, `src/Dto/SeasonListItemViewData.php`
- `templates/pages/season/show.html.twig`, `assets/styles/pages/season.scss`

## See also

- [matches.md](matches.md) — match types, `MatchRanking`, ratings, maps
- [teams.md](teams.md) — team activity
