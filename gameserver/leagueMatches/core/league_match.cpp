#include "core/league_match.h"

#include "core/uuid.h"
#include "core/wire.h"

#include <algorithm>
#include <cstdio>

namespace league
{
namespace
{
// The longest match the website takes: "duration_seconds" in docs/infrastructure/match-api.md.
const double longestMatch = 14400;
const double secondsOfGrace = 5;
// BZFS itself waits for a minute. Nobody wants to stand around that long.
const double secondsForAnAnswer = 15;
// The rules of the league, until the website has said them: docs/infrastructure/match-api.md.
const int usualMinDuration = 900;
const int usualMaxReportAge = 604800;
const Color colors[] = {Color::Red, Color::Green, Color::Blue, Color::Purple};

/** 200 as "3:20". */
std::string minutes(double seconds)
{
    const int whole = static_cast<int>(seconds + 0.999);
    char text[16];
    std::snprintf(text, sizeof text, "%d:%02d", whole / 60, whole % 60);

    return text;
}

std::string kindName(Kind kind)
{
    return kind == Kind::Official ? "Official match" : "Fun match";
}

/** Only what every file system takes, and the chat shows. */
std::string fileName(const std::string &name)
{
    std::string safe;
    for (const char character : name)
    {
        const bool isSafe = (character >= 'a' && character <= 'z') || (character >= 'A' && character <= 'Z')
            || (character >= '0' && character <= '9');
        if (isSafe)
            safe += character;
        else if (!safe.empty() && safe.back() != '_')
            safe += '_';
    }

    return safe.substr(0, 40);
}

/** What the website takes as a map: up to 100 characters, none beyond the usual ones (no emoji). */
std::string mapName(const std::string &name)
{
    std::string text;
    std::size_t characters = 0;
    bool isTaken = false;
    for (const char character : name)
    {
        const unsigned char byte = static_cast<unsigned char>(character);
        // In UTF-8, 10xxxxxx continues a character, and 11110xxx starts one of the refused ones.
        if ((byte & 0xC0) != 0x80)
            isTaken = byte >= 0x20 && byte < 0xF0 && ++characters <= 100;
        if (isTaken)
            text += character;
    }

    return text.find_first_not_of(' ') == std::string::npos ? "" : text;
}

/** The same players on the same colors, in whatever order. */
bool isSameLineup(const std::vector<Side> &one, const std::vector<Side> &other)
{
    const auto isSameSide = [](const Side &a, const Side &b) {
        return a.color == b.color && a.players.size() == b.players.size()
            && std::is_permutation(a.players.begin(), a.players.end(), b.players.begin(),
                [](const Player &x, const Player &y) { return x.bzid == y.bzid; });
    };

    return one.size() == other.size() && std::equal(one.begin(), one.end(), other.begin(), isSameSide);
}
}

LeagueMatch::LeagueMatch(Game &game_)
    : game(game_), hasReports(true), state(State::Idle), kind(Kind::Fun), question(0), countdown(0), askedAt(0), isAnswered(false),
      minDuration(usualMinDuration), maxReportAge(usualMaxReportAge), startedAt(0), runningSince(-1),
      isResuming(false), playedBefore(0), isRecording(false)
{
}

void LeagueMatch::playsOn(const std::string &map_)
{
    map = mapName(map_);
}

void LeagueMatch::reportsNothing()
{
    hasReports = false;
    minDuration = 0;
}

bool LeagueMatch::isOn() const
{
    return state != State::Idle;
}

bool LeagueMatch::isRunning() const
{
    return state == State::Running;
}

void LeagueMatch::start(const Seat &caller, Kind kind_, int countdown_)
{
    if (!mayPlay(caller, "start"))
        return;
    if (isOn() || game.isClockRunning())
    {
        game.sayTo(caller.slot, "There is a match already.");
        return;
    }

    std::string guests;
    for (const Seat &seat : game.seats())
    {
        if (seat.color != Color::None && seat.player.bzid.empty())
            guests += (guests.empty() ? "" : ", ") + seat.player.callsign;
    }
    if (!guests.empty())
    {
        game.sayToAll("A league match needs a global login. Please join again with one, or as an observer: " + guests);
        return;
    }

    sides = sidesNow();
    if (sides.size() < 2)
    {
        game.sayTo(caller.slot, "A match needs players on two colors.");
        return;
    }

    kind = kind_;
    countdown = countdown_;
    if (!hasReports)
    {
        // Else two teams could play for their rating here, and nothing would arrive.
        game.sayToAll(std::string("Practice only: this server does not report matches. This ")
            + (kind == Kind::Official ? "official" : "fun") + " match does not count.");
        startCountdown();
        return;
    }

    state = State::Asking;
    askedAt = game.now();
    game.sayToAll(kindName(kind) + " wanted by " + caller.player.callsign + ". Asking the league website who plays...");
    game.askForLineup(++question, writeLineup(kind, sides));
}

void LeagueMatch::lineupAnswered(int question_, const std::string &body)
{
    if (state != State::Asking || question_ != question)
        return;

    const LineupAnswer answer = readLineupAnswer(body, sides.size());
    state = State::Idle;
    isAnswered = answer.result != LineupAnswer::NoAnswer;
    if (!isAnswered && kind == Kind::Official)
    {
        game.sayToAll("The league website does not answer, so no official match can start.");
        game.sayToAll("Please try again later, or type /fm for a fun match.");
        return;
    }
    if (answer.result == LineupAnswer::Refused)
    {
        game.sayToAll("The match does not start:");
        for (const std::string &reason : answer.reasons)
            game.sayToAll(reason);
        return;
    }
    if (isAnswered)
    {
        minDuration = answer.minDurationSeconds;
        maxReportAge = answer.maxReportAgeSeconds;
    }
    if (!isSameLineup(sides, sidesNow()))
    {
        game.sayToAll("The players have changed in the meantime. Please start the match again.");
        return;
    }
    if (game.timeLimit() < minDuration)
    {
        game.sayToAll("The time limit of this server is too short: a match of the league counts from "
            + minutes(minDuration) + " minutes on.");
        return;
    }
    if (game.timeLimit() > longestMatch)
    {
        game.sayToAll("The time limit of this server is too long: a match of the league takes up to " + minutes(longestMatch) + " minutes.");
        return;
    }

    if (isAnswered)
    {
        for (std::size_t i = 0; i < sides.size(); ++i)
            sides[i].team = answer.teams[i];
    }
    else
    {
        // No rating is at stake, so the players may play all the same, as color against color.
        game.sayToAll("The league website does not answer. The fun match starts anyway and is reported later.");
        game.sayToAll("The players were not checked: who has no account on the league website will not be recorded.");
    }
    startCountdown();
}

void LeagueMatch::startCountdown()
{
    state = State::Countdown;
    game.sayToAll(announcement());
    game.startCountdown(countdown);
}

void LeagueMatch::cancel(const Seat &caller)
{
    if (!mayPlay(caller, "cancel"))
        return;

    const std::string reason = kindName(kind) + " cancelled by " + caller.player.callsign + ". It is not reported.";
    switch (state)
    {
    case State::Idle:
        game.sayTo(caller.slot, "There is no match to cancel.");
        break;
    case State::Countdown:
        game.cancelCountdown();
        // fall through
    case State::Asking:
        state = State::Idle;
        game.sayToAll(reason);
        break;
    case State::Running:
        cancelledBecause = reason;
        game.endGame();
        break;
    }
}

void LeagueMatch::finish(const Seat &caller)
{
    if (!mayPlay(caller, "finish"))
        return;
    if (state != State::Running)
    {
        game.sayTo(caller.slot, isOn() ? "The match has not started yet. Use /cancel to stop it." : "There is no match to finish.");
        return;
    }
    if (played() < minDuration)
    {
        game.sayTo(caller.slot, "A match counts from " + minutes(minDuration) + " minutes on, that is " + minutes(minDuration - played())
            + " more. Use /cancel to throw the match away.");
        return;
    }

    game.sayToAll(kindName(kind) + " finished by " + caller.player.callsign + ".");
    game.endGame();
}

void LeagueMatch::pause(const Seat &caller)
{
    if (state != State::Running)
        game.sayTo(caller.slot, "There is no match to pause.");
    else if (runningSince < 0 && !isResuming)
        game.sayTo(caller.slot, "The match is paused already.");
    else
        game.pause(caller.player.callsign);
}

void LeagueMatch::resume(const Seat &caller)
{
    if (state != State::Running || runningSince >= 0)
        game.sayTo(caller.slot, "There is no paused match.");
    else
    {
        isResuming = true;
        game.resume(caller.player.callsign);
    }
}

void LeagueMatch::started()
{
    // Somebody started the clock of the server without a league match.
    if (state != State::Countdown)
        return;

    state = State::Running;
    startedAt = game.utc();
    runningSince = game.now();
    isResuming = false;
    playedBefore = 0;
    cancelledBecause.clear();
    captures = Captures();
    roster = Roster();
    isRecording = game.startRecording();
    for (const Seat &seat : game.seats())
        arrived(seat);
}

void LeagueMatch::ended(bool isEarly)
{
    if (state != State::Running)
        return;

    const double seconds = isEarly ? std::min(played(), game.timeLimit()) : game.timeLimit();
    roster.end(played());
    state = State::Idle;

    std::string recording;
    if (isRecording && game.saveRecording(recordingName()))
        recording = recordingName();

    if (!cancelledBecause.empty())
        game.sayToAll(cancelledBecause);
    else if (seconds < minDuration)
        game.sayToAll("The match ended before " + minutes(minDuration) + " minutes and is not reported.");
    else
        close(static_cast<int>(seconds), recording);
}

void LeagueMatch::paused()
{
    isResuming = false;
    if (state != State::Running || runningSince < 0)
        return;

    playedBefore = played();
    runningSince = -1;
}

void LeagueMatch::resumed()
{
    isResuming = false;
    if (state == State::Running && runningSince < 0)
        runningSince = game.now();
}

void LeagueMatch::arrived(const Seat &seat)
{
    if (state == State::Countdown && isAnswered && isSide(seat.color) && !wasAnnounced(seat))
    {
        // Else a side could swap all its players and still play for the team that was announced.
        game.cancelCountdown();
        state = State::Idle;
        game.sayToAll(seat.player.callsign + " has joined, and the league website was not asked about them. Please start the match again.");
        return;
    }
    if (state != State::Running)
        return;
    if (seat.color == Color::None)
        return;
    if (!isSide(seat.color) || seat.player.bzid.empty())
    {
        game.sayTo(seat.slot, "You are not part of this match and will not be reported.");
        return;
    }

    roster.arrive(seat.player, seat.color, played());
    if (seat.isAlive)
        roster.spawn(seat.player.bzid, played());
}

void LeagueMatch::left(const Seat &seat)
{
    if (state == State::Running)
    {
        roster.leave(seat.player.bzid, played());
        if (seat.color != Color::None && roster.isEmpty())
        {
            game.sayToAll("All players have left.");
            game.endGame();
        }
        return;
    }

    // While the website is asked, its answer finds out that the players have changed.
    if (state != State::Countdown)
        return;

    const std::vector<Seat> seats = game.seats();
    for (const Side &side : sides)
    {
        const bool isEmpty = std::none_of(seats.begin(), seats.end(), [&](const Seat &other) {
            return other.slot != seat.slot && other.color == side.color;
        });
        if (isEmpty)
        {
            game.cancelCountdown();
            state = State::Idle;
            game.sayToAll("Nobody is left on the side of " + side.name() + ", so the match does not start.");
            return;
        }
    }
}

void LeagueMatch::spawned(const std::string &bzid)
{
    if (state == State::Running)
        roster.spawn(bzid, played());
}

void LeagueMatch::died(const std::string &bzid)
{
    if (state == State::Running)
        roster.die(bzid, played());
}

void LeagueMatch::winsChanged(Color color, int before, int now)
{
    if (state == State::Running)
        captures.winsChanged(color, before, now);
}

void LeagueMatch::abandon()
{
    if (state == State::Running)
    {
        game.sayToAll("The league plugin was stopped, and the match ends for the league.");
        ended(true);
    }
    else if (state == State::Countdown)
        game.cancelCountdown();
    state = State::Idle;
}

void LeagueMatch::captured(Color loser)
{
    if (state == State::Running)
        roster.dieAll(loser, played());
}

void LeagueMatch::watchTime()
{
    if (state == State::Asking && game.now() - askedAt >= secondsForAnAnswer)
        lineupAnswered(question, "");
    else if (state == State::Running && played() > game.timeLimit() + secondsOfGrace)
        game.endGame();
}

bool LeagueMatch::mayPlay(const Seat &caller, const std::string &action)
{
    if (caller.color != Color::None)
        return true;

    game.sayTo(caller.slot, "Only players can " + action + " a match.");

    return false;
}

std::vector<Side> LeagueMatch::sidesNow() const
{
    std::vector<Side> now;
    const std::vector<Seat> seats = game.seats();
    for (const Color color : colors)
    {
        Side side(color);
        for (const Seat &seat : seats)
        {
            if (seat.color == color)
                side.players.push_back(seat.player);
        }
        if (!side.players.empty())
            now.push_back(side);
    }

    return now;
}

bool LeagueMatch::isSide(Color color) const
{
    return std::any_of(sides.begin(), sides.end(), [color](const Side &side) { return side.color == color; });
}

bool LeagueMatch::wasAnnounced(const Seat &seat) const
{
    return std::any_of(sides.begin(), sides.end(), [&seat](const Side &side) {
        return side.color == seat.color && std::any_of(side.players.begin(), side.players.end(),
            [&seat](const Player &player) { return player.bzid == seat.player.bzid; });
    });
}

double LeagueMatch::played() const
{
    return playedBefore + (runningSince < 0 ? 0 : game.now() - runningSince);
}

std::string LeagueMatch::announcement() const
{
    std::string text;
    for (const Side &side : sides)
    {
        text += (text.empty() ? "" : " against ") + side.name();
        if (side.team.isLeagueTeam)
            text += " (" + colorCode(side.color) + ")";
    }

    return kindName(kind) + ": " + text + ".";
}

std::string LeagueMatch::recordingName() const
{
    std::tm utc = std::tm();
    gmtime_r(&startedAt, &utc);
    char start[32];
    std::strftime(start, sizeof start, "%Y%m%d-%H%M", &utc);

    std::string names;
    for (const Side &side : sides)
        names += (names.empty() ? "" : "-vs-") + fileName(side.name());

    return std::string(start) + (kind == Kind::Official ? "-official-" : "-fun-") + names
        + (cancelledBecause.empty() ? "" : "-cancelled") + ".rec";
}

void LeagueMatch::close(int seconds, const std::string &recording)
{
    Report report;
    report.id = newUuid();
    report.kind = kind;
    report.startedAt = startedAt;
    report.durationSeconds = seconds;
    report.map = map;
    report.recording = recording;
    report.sides = sides;

    std::string scores;
    for (Side &side : report.sides)
    {
        side.score = captures.of(side.color);
        side.players = roster.playersOf(side.color);
        scores += (scores.empty() ? "" : ", ") + side.name() + " " + std::to_string(side.score);
    }

    if (!hasReports)
    {
        game.sayToAll("The match is over: " + scores + ". It was for practice and is not reported.");
        return;
    }

    game.sayToAll("The match is over: " + scores + ". Reporting it to the league website...");
    game.report(report.id, writeReport(report), startedAt + seconds, maxReportAge);
}
}
