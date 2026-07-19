# Matches Domain

## Overview

Matches record competitive games between teams and drive the ELO rating system. Each match
contains two or more result entries linking teams to their scores and rating changes. The
ELO calculator determines new ratings based on win probability, K-factor, and match duration.

## Key entities

### MatchEntity (`src/Entity/MatchEntity.php`, table: `bzowl_match`)

| Field          | Type / Mapping                                | Notes                                  |
|----------------|-----------------------------------------------|----------------------------------------|
| id             | int, auto-generated                           | Primary key                            |
| timestamp      | DateTimeImmutable                             | When the match was played              |
| duration       | DateInterval, default PT30M                   | Match length (default 30 minutes)      |
| results        | OneToMany -> MatchResultEntity                | Cascade persist + remove, orphanRemoval|
| lastModifiedBy | OneToOne -> UserEntity (private)              | Last user who edited this match        |

Methods: `addResult(MatchResultEntity)`, `removeResult(MatchResultEntity)`.

### MatchResultEntity (`src/Entity/MatchResultEntity.php`, table: `bzowl_match_result`)

| Field     | Type / Mapping              | Notes                               |
|-----------|-----------------------------|--------------------------------------|
| id        | int, auto-generated         | Primary key                          |
| match     | ManyToOne -> MatchEntity    | Not nullable                         |
| team      | ManyToOne -> TeamEntity     | Not nullable, inversedBy matchHistory|
| score     | int, default 0              | Points scored in the match           |
| teamColor | string(20), nullable        | Team color assignment                |
| oldRating | int, default 0              | ELO rating before the match          |
| newRating | int, default 0              | ELO rating after the match           |
| participants | ManyToMany -> UserEntity (join table `bzowl_match_result_participant`) | Optional list of users who played for this team side |

Methods: `addParticipant(UserEntity)`, `removeParticipant(UserEntity)`.

## Business rules

- Each match must have at least 2 team results (pre-populated in the create form).
- Match results cascade on persist and remove; orphan removal is enabled.
- Ratings are applied before persisting a new match or after editing an existing one.
- A team's `matchHistory` collection determines whether the team can be hard-deleted or must be deactivated (see teams domain).
- Default match duration is 30 minutes; 20-minute matches receive a reduced rating adjustment.
- Participants are optional per result; when known, they record who played for which team side (useful for dispute claims).

## Service layer

### EloCalculator (`src/Service/EloCalculator.php`)

A `final readonly` service implementing the ELO rating algorithm:

- **Win probability**: `prob = 1.0 / (1 + 10^((ratingB - ratingA) / 400.0))`
- **K-factor**: 50
- **Match score**: 1.0 for win, 0.5 for draw, 0.0 for loss
- **Rating change**: `diff = floor(K * (matchScore - probability))`
- **Duration adjustment**: 20-minute matches get `2/3` of the rating change
- **Default rating**: 1200

Public API:
- `calculateNewRatings(int $ratingA, int $ratingB, int $scoreA, int $scoreB, DateInterval $duration): array{ratingA, ratingB, change}`
- `getDefaultRating(): int`

### MatchService (`src/Service/MatchService.php`)

- `getListViewData()` -- all matches for list display
- `getViewData(MatchEntity)` -- single match detail view
- `applyRatings(MatchEntity)` -- runs EloCalculator for each result pair and updates oldRating/newRating fields and team scores

## Controller routes

### MatchController (`src/Controller/MatchController.php`)

| Route name        | Method   | Path                   | Permission             |
|-------------------|----------|------------------------|------------------------|
| (unnamed)         | GET      | /matches               | MATCH_VIEW             |
| app_match_show    | GET      | /matches/{id}/show     | MATCH_VIEW (subject)   |
| app_match_create  | GET/POST | /matches/create        | MATCH_CREATE           |
| app_match_edit    | GET/POST | /matches/{id}/edit     | MATCH_EDIT (subject)   |
| app_match_delete  | GET/POST | /matches/{id}/delete   | MATCH_DELETE (subject) |

The create action pre-populates 2 empty `MatchResultEntity` entries. Ratings are applied on both create and edit before flushing.

## Voter rules

### MatchVoter (`src/Security/MatchVoter.php`)

Uses `AnonVoterTrait` and `AdminVoterTrait`.

- **MATCH_VIEW**: granted via permission check (supports anonymous viewing).
- **MATCH_CREATE / MATCH_EDIT / MATCH_DELETE**: requires a logged-in user. Admins get full bypass. Otherwise the user must hold the specific permission (typically referees and admins).
- The permission-based approach means referees (`ROLE_REFEREE`) can create and edit matches when they hold the corresponding `allow_match_*` permissions.

## Related files

- `src/Entity/MatchEntity.php`
- `src/Entity/MatchResultEntity.php`
- `src/Service/EloCalculator.php`
- `src/Service/MatchService.php`
- `src/Controller/MatchController.php`
- `src/Security/MatchVoter.php`
- `src/Enum/PermissionEnum.php` (MATCH_VIEW, MATCH_CREATE, MATCH_EDIT, MATCH_DELETE)
- `src/Repository/MatchResultRepository.php`
- `src/Form/Type/MatchEditType.php`
- `src/Form/Type/MatchDeleteType.php`
- `src/Form/Type/MatchResultType.php`

## See also

- [docs/domain/teams.md](teams.md) -- team ELO scores and match history affecting deletion
- [docs/domain/users.md](users.md) -- lastModifiedBy tracks the editing user
- [docs/patterns/](../patterns/) -- service layer patterns
