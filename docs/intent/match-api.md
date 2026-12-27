# Match API for Game Servers: Intent

What the match API is for, and why it is shaped the way it is. The project owner
confirmed this statement on 2026-10-10, after an interview that asked one question at a
time, and then confirmed the remaining assumptions one by one. Read it before changing
the API: the specification says *what* the API does, this page says *why*.

- Specification: [infrastructure/match-api.md](../infrastructure/match-api.md)
- What the game server can deliver: [infrastructure/match-api-game-server.md](../infrastructure/match-api-game-server.md)

## Statement of Intent

| | Intent | Why |
|---|---|---|
| **Outcome** | A match played on a BZFlag game server is on the website at once, with its ratings. The game server reports it as JSON, through a fixed contract with authentication. | Today a person enters every match. That is work, and it is where mistakes and delays come from. |
| **For whom** | League admins and referees, who should have less work. Also server operators, who install a token, and players, who see before the countdown who plays against whom. | The yardstick for every decision is that it runs smoothly for the admins. |
| **Why now** | BZOWL should become the better alternative to the league website in use today. The plugin used there has no authentication, only a list of allowed sender addresses. | A league will only move to a new website if reporting matches is at least as easy as before, and safer. |
| **Success** | No admin has to enter a match. People step in only for disputes and errors. An admin creates a server's token in the website, sees it exactly once, and can lock out a single operator. Every match can be traced to its server and to the address that sent it. | "Smooth for the admins" has to be checkable. These are the checks. |
| **Constraints** | The project owner makes the decisions. The order is: specification first, then what the game server can deliver, then the integration. Tests are written first. The game server stays as it is released; only a plugin is added. | A contract that is fixed before any plugin exists cannot be bent to fit the first implementation. A game server that stays standard keeps working: patches can break things. |
| **The plugin** | Approved and built on 2026-12-26, in this repository ([gameserver/leagueMatches](../../gameserver/leagueMatches/README.md)). It was left out at first. | The contract had to be fixed before any plugin existed. The decisions for the plugin stand in [match-api-game-server.md](../infrastructure/match-api-game-server.md#decisions-for-the-plugin). |
| **Later, as an addition** | A second endpoint that accepts the format of the existing plugin, and that an operator of the website can switch off in the configuration. Other games than BZFlag are a bonus. | Servers that run the existing plugin can then report to BZOWL without a new plugin. Built on 2026-12-26 and off by default ([match-api-v0.md](../infrastructure/match-api-v0.md)). |
| **Out of scope** | A technical lock by sender address. An approval of matches by people. | See the reasons in the table of decisions. |

## Decisions and Their Reasons

Every row is a decision of the project owner. "Proposed" marks a reason that came from the
assistant and was accepted.

### Access

| Decision | Reason |
|---|---|
| The API speaks JSON, in both directions. | A requirement from the start. One format for requests, answers, and errors. |
| Every request is authenticated. | A requirement from the start. A list of allowed addresses is not authentication. |
| Each game server has its own token. Operators never share one. | Operators may disagree with the league, or leave it. An admin must be able to lock out exactly one operator, without touching the others. |
| A league admin creates the token in the website and hands it to the operator. | Admins already add and edit game servers in the website. A console command would need access to the web server, and every token would land on one person's desk. |
| The token is shown once, when it is created. The website keeps only a hash. | Proposed: a copy of the database, or a backup, then holds no token that works. A lost token is replaced by a new one. |
| A token belongs to one server entry. The website does not check where a request comes from. | Proposed: addresses change, and every mismatch would become a support case for the admins. |
| The website stores the sender address with every reported match. | To be sure afterwards which machine used a token. |

### What a Match Is

| Decision | Reason |
|---|---|
| A reported match is stored and rated at once. Nobody approves it. | An approval step would bring back the work the API is meant to remove. Referees correct or delete a match in a dispute, and the ratings are worked out again. |
| Players choose their team colour on the server. The website works out, before the countdown, which league team stands on each colour. | Proposed: a problem with the lineup shows while the players can still fix it, not after 30 minutes of play. |
| A side can be a plain colour without a league team, for example "Red" against a league team. | Players asked for it: a side that is only a colour is a workaround to have more activity in the league. |
| A single guest turns a league team into a plain colour. | Proposed: a side is a league team only when all its players are members of it, so the rule needs no judgement. Confirmed with the condition in the next row. |
| The game server announces the sides to all players before the countdown. | Players must not get a surprise after the match. The existing plugin was read to check this: it sends the players of both colours only after the match, and shows the answer of the website in the chat then. |
| The match is stored the way it was announced. The website does not check again, when the match is reported, who is a member of which team. | What everyone was told at the start is what counts, also when a player left their team during the match. |
| An official match needs at least one league team, also with more than two sides. A fun match can have any sides, also colour against colour. | An official match without any league team would be odd: it has nothing to count for. Fun matches count for the players' activity only. |
| A league team can play a fun match against itself. Its sides are named after their colours. An official match against itself stays forbidden. | Decided on 2026-12-27: teams may train like this. The name of the team would not tell the sides apart. |
| When the website does not answer, a fun match starts all the same, as colour against colour, and is reported later. An official match does not start. | Decided on 2026-12-27: people who meet in the evening should be able to play. A fun match changes no rating, so little is lost when nobody checks bans and accounts. In an official match, a mistake would mean work for a referee. |
| The game shows the league team next to each player, and the website lists all teams for that. | Decided on 2026-12-27: players have it today, and nothing they have should go when a server changes to the new plugin. The website shows the same list to everyone. |
| A player without an account on the website stops the match from starting, also on a colour without a team. The one exception is a fun match while the website does not answer. | Every player of a match can then be recorded and rated. |
| The team rating changes only when both sides are league teams. In a match of a colour against a team, only the players are rated. | It must never happen that one team loses points and the other side gains none. A colour has no rating to exchange points with. |
| The season standings count only matches between two league teams. | The same thought: a colour is in no standings. |
| A team's score is its number of captures, as the game server counts them. The API takes that number and does not reinterpret it. | The game decides what a capture is. Two places with their own rules would drift apart. |
| Two commands end a match early. `/cancel` throws the match away. `/finish` ends it and reports it, with the time that was played. | For simplicity: each command has one meaning, and players do not have to work out what will happen. |
| A match counts from a minimum duration on. A shorter match is not reported. | A match that ends early should still count for what was played, but not after a few minutes. |
| Before the minimum duration is reached, the game server refuses `/finish`, says how long it still takes, and the match goes on. | Nobody ends a match too early by accident, and players are not frustrated for nothing. `/finish` then always leads to a reported match, and `/cancel` never does. |
| The minimum duration is a league rule on the website. The website tells the game server the value and refuses shorter reports. | One place for the rule. A server with an old setting cannot report matches the league does not accept. |
| The minimum duration is 15 minutes. | That is the shortest duration a referee can enter today. Shorter matches would bring many 0:0 results, because not enough happened to score. |
| The minimum duration holds for official and for fun matches. | The same rules everywhere mean fewer special cases. |
| Who counts as a player of a match is decided by the plugin, through a minimum play time. The game server reports only those players. | Only the game server knows who played for how long. |
| The API has no rule for the size of a team. | Not needed in the contract. A plugin can have its own rule. |
| The map and the name of the recording can be reported. Both are optional. | An operator may have switched the recording off by mistake. A match without a recording is still a match. |
| The match page shows the server, the map, and the name of the recording to everyone, and nothing where there is none (decided on 2026-12-27). | The name of the recording says when, what kind, and who played, all public already. Whoever wants the file asks the operator. Every match from before the API has neither. |
| A referee may correct the server and the map. The receipt keeps what the server sent, and a repeated report changes nothing (decided on 2026-12-27). | A match entered by hand has a map too, and a server can report a wrong one. |

### Reports That Arrive Late

Decided on 2026-10-11, after a review found that the start of a match had no lower limit.

| Decision | Reason |
|---|---|
| A report more than seven days after the end of its match is refused. | It points to a fault. Without a limit, one token could put a match anywhere into the past and rewrite the rating history and seasons that are over. |
| A report more than one day after the end of its match is stored, and the league teams of the match get a private message. | A report this late is suspicious on principle. The teams know whether the match was played like that; admins step in only in a dispute. |
| The league teams also get a message when a report is refused for its age. | A refused match needs an explicit record. The players played it and must not find out by its absence. |
| The messages are made by a listener of two events (a report was stored, a report was refused), not by the code that stores the match. | Storing a match and telling people about it change for different reasons. |
| The messages go to teams, and so to every member, whatever the status of their account. Leaving out members whose login is disabled, or who are deleted, was considered and dropped. | Keep it simple. A copy in an inbox does no harm, and a player whose login is switched on again finds what arrived meanwhile. Checked against common practice: other systems stop a person from writing to a suspended account, which the message form already does; where they also filter group messages, it is to keep e-mail away from people who cannot log in. |
| E-mail for private messages, when it is built, goes to active accounts only, can be switched off (since 2026-12-12: opt-in, only to who asked for it), and bundles several messages. | The worry was a flood of e-mail with no way to unsubscribe. That is a rule for sending e-mail, not for making inbox copies (`docs/domain/messaging.md`). |
| The user who enters the matches of game servers sends these messages. It has no rule of its own: its login is disabled, like that of a suspended player. | A rule that names one account is a special case to remember. |

### The Contract

These four points come from checking the draft against a guide for API design
(<https://github.com/addyosmani/agent-skills/blob/main/skills/api-and-interface-design/SKILL.md>).

| Decision | Reason |
|---|---|
| A repeated report never creates a second match. The same id with other content is refused. A repeat that arrives while the first attempt is still running is told to come back. A match that an admin deleted is not created again by a late repeat. | A game server repeats a report when it got no answer. Repeats come exactly when something is already going wrong, so every case needs a defined answer. |
| Every entry in a list of errors or warnings has a code and a message. | A plugin should handle one shape, not one per kind of error. |
| The version of the API stands in the path only. | Two places for one fact can contradict each other. New fields are added as optional ones. |
| The specification says what is stable: the codes, and the order of the teams in an answer. It also says what is not: the wording of messages, and the form of the token. | Whatever a plugin can observe, it will sooner or later rely on. |
| Field names are in snake_case. | The guide suggests camelCase. The specification is consistent as it is, and that is what matters. |

### How We Work on It

| Decision | Reason |
|---|---|
| The specification is fixed before the game server side is looked at, and both before the integration is discussed. | The contract should say what the league needs, not what is easy to build. |
| Tests are written first, on the website and in the plugin. | A fixed rule of the project. |
| The existing plugin is read to check the specification. It is not a source of decisions. | Source: <https://github.com/allejo/LeagueOverseer/blob/release/leagueOverSeer.cpp>. Knowing how it works shows what the specification may have missed. What BZOWL does is decided here. |

## See Also

- [domain/matches.md](../domain/matches.md) -- matches, results, and ratings on the website
- [domain/servers.md](../domain/servers.md) -- game servers, which get the tokens
- [architecture/security-model.md](../architecture/security-model.md) -- how people log in; game servers do not use that path
