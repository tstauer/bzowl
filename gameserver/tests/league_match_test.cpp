#include "third_party/doctest.h"

#include "core/league_match.h"
#include "examples.h"
#include "third_party/json.hpp"

#include <algorithm>

using namespace league;
using nlohmann::json;

namespace
{
/** A game server without a game: it notes what the match asks it to do. */
class FakeGame : public Game
{
public:
    std::vector<Seat> players;
    std::vector<std::string> chat;
    std::vector<std::string> lineups;
    std::vector<std::string> reports;
    std::vector<int> maxAges;
    std::vector<int> countdowns;
    std::string recording;
    bool canRecord = true;
    bool canSave = true;
    bool ended = false;
    bool countdownCancelled = false;
    bool paused = false;
    bool resumesAtOnce = true;
    double clock = 1000;
    double limit = 1800;
    LeagueMatch *match = nullptr;

    void sayToAll(const std::string &text) override { chat.push_back(text); }
    void sayTo(int, const std::string &text) override { chat.push_back(text); }
    std::vector<Seat> seats() const override { return players; }
    double now() const override { return clock; }
    std::time_t utc() const override { return 1791050403 + static_cast<std::time_t>(clock - 1000); }
    double timeLimit() const override { return limit; }
    bool isClockRunning() const override { return false; }
    void askForLineup(int, const std::string &body) override { lineups.push_back(body); }
    void report(const std::string &, const std::string &body, std::time_t, int maxAge) override
    {
        reports.push_back(body);
        maxAges.push_back(maxAge);
    }
    void startCountdown(int seconds) override { countdowns.push_back(seconds); }
    void cancelCountdown() override { countdownCancelled = true; }
    void endGame() override
    {
        ended = true;
        match->ended(true);
    }
    void pause(const std::string &) override
    {
        paused = true;
        match->paused();
    }
    void resume(const std::string &) override
    {
        paused = false;
        if (resumesAtOnce)
            match->resumed();
    }
    bool startRecording() override { return canRecord; }
    bool saveRecording(const std::string &name) override
    {
        recording = name;
        return canSave;
    }

    bool said(const std::string &part) const
    {
        return std::any_of(chat.begin(), chat.end(), [&part](const std::string &line) { return line.find(part) != std::string::npos; });
    }
};

const Seat alice(1, Color::Red, {"800000001", "Alice"}, true);
const Seat bob(2, Color::Green, {"800000003", "Bob"}, true);
const Seat watcher(3, Color::None, {"800000005", "Wendy"}, false);

struct Table
{
    Table() : match(game)
    {
        match.playsOn("hix");
        game.match = &match;
        game.players = {alice, bob, watcher};
    }

    void ask(Kind kind = Kind::Official) { match.start(alice, kind, 10); }
    void accept() { match.lineupAnswered(static_cast<int>(game.lineups.size()), example("lineup-answer.json")); }
    void play(Kind kind = Kind::Official)
    {
        ask(kind);
        accept();
        match.started();
    }
    void wait(double seconds) { game.clock += seconds; }
    json report() const
    {
        REQUIRE(game.reports.size() == 1);
        return json::parse(game.reports[0]);
    }

    FakeGame game;
    LeagueMatch match;
};
} // namespace

TEST_CASE("before the countdown the website is asked who plays")
{
    Table table;
    table.ask();

    REQUIRE(table.game.lineups.size() == 1);
    const json lineup = json::parse(table.game.lineups[0]);
    CHECK(lineup["type"] == "official");
    CHECK(lineup["teams"].size() == 2);
    CHECK(table.game.countdowns.empty());

    table.accept();

    CHECK(table.game.said("Official match: Red against Maverics (green)."));
    CHECK(table.game.countdowns == std::vector<int>{10});
}

TEST_CASE("a refused lineup does not start, and everybody reads why")
{
    Table table;
    table.ask();
    table.match.lineupAnswered(1, example("lineup-rejected-answer.json"));

    CHECK(table.game.said("Mallory has no account on the league website."));
    CHECK(table.game.countdowns.empty());

    table.ask();
    CHECK(table.game.lineups.size() == 2);
}

TEST_CASE("without an answer an official match does not start, and players read what they can do")
{
    Table table;
    table.ask();
    table.match.lineupAnswered(1, "");

    CHECK(table.game.said("does not answer"));
    CHECK(table.game.said("/fm"));
    CHECK(table.game.countdowns.empty());
    CHECK_FALSE(table.match.isOn());
}

TEST_CASE("without an answer a fun match starts as color against color, and is reported later")
{
    Table table;
    table.ask(Kind::Fun);
    table.match.lineupAnswered(1, "");

    CHECK(table.game.said("not checked"));
    CHECK(table.game.said("Fun match: Red against Green."));
    CHECK(table.game.countdowns == std::vector<int>{10});

    table.match.started();
    table.wait(1800);
    table.match.ended(false);
    const json report = table.report();
    CHECK(report["type"] == "fun");
    CHECK(report["teams"][0]["team_id"].is_null());
    CHECK(report["teams"][1]["team_id"].is_null());
    CHECK(report["teams"][0]["players"][0]["bzid"] == "800000001");
    CHECK(table.game.maxAges == std::vector<int>{604800});
}

TEST_CASE("a website that is slow counts as one that does not answer")
{
    Table table;
    table.ask(Kind::Fun);
    table.wait(14);
    table.match.watchTime();
    CHECK(table.game.countdowns.empty());

    table.wait(1);
    table.match.watchTime();
    CHECK(table.game.countdowns.size() == 1);

    // The answer comes after all. Everybody was told something else.
    table.accept();
    CHECK(table.game.countdowns.size() == 1);
    CHECK_FALSE(table.game.said("Maverics"));
}

TEST_CASE("a refusal is an answer: a fun match does not start then")
{
    Table table;
    table.ask(Kind::Fun);
    table.match.lineupAnswered(1, example("unauthorized-answer.json"));

    CHECK(table.game.said("The server token is not valid."));
    CHECK(table.game.countdowns.empty());
}

TEST_CASE("without an answer nobody was checked, so a player who joins does not stop the countdown")
{
    Table table;
    table.ask(Kind::Fun);
    table.match.lineupAnswered(1, "");
    const Seat dave(4, Color::Green, {"800000004", "Dave"}, false);
    table.game.players.push_back(dave);
    table.match.arrived(dave);

    CHECK_FALSE(table.game.countdownCancelled);
    CHECK(table.match.isOn());
}

TEST_CASE("without an answer the players still have to be the same")
{
    Table table;
    table.ask(Kind::Fun);
    table.game.players = {alice};
    table.match.lineupAnswered(1, "");

    CHECK(table.game.countdowns.empty());
    CHECK(table.game.said("The players have changed"));
}

TEST_CASE("without an answer the rules of the league are those it said last, else the usual ones")
{
    Table usual;
    usual.game.limit = 600;
    usual.ask(Kind::Fun);
    usual.match.lineupAnswered(1, "");
    CHECK(usual.game.countdowns.empty());
    CHECK(usual.game.said("15:00"));

    Table known;
    json answer = json::parse(example("lineup-answer.json"));
    answer["rules"]["min_duration_seconds"] = 300;
    known.ask();
    known.match.lineupAnswered(1, answer.dump());
    known.match.cancel(alice);
    known.game.limit = 600;
    known.ask(Kind::Fun);
    known.match.lineupAnswered(2, "");
    CHECK(known.game.countdowns.size() == 2);
}

TEST_CASE("on a server that does not report, a fun match starts at once, and everybody reads that it does not count")
{
    Table table;
    table.match.reportsNothing();
    table.ask(Kind::Fun);

    CHECK(table.game.lineups.empty());
    CHECK(table.game.said("Practice only: this server does not report matches. This fun match does not count."));
    CHECK(table.game.said("Fun match: Red against Green."));
    CHECK(table.game.countdowns == std::vector<int>{10});

    table.match.started();
    table.match.winsChanged(Color::Red, 0, 1);
    table.wait(1800);
    table.match.ended(false);

    CHECK(table.game.reports.empty());
    CHECK(table.game.said("The match is over: Red 1, Green 0. It was for practice and is not reported."));
    CHECK_FALSE(table.game.recording.empty());
    CHECK_FALSE(table.match.isOn());
}

TEST_CASE("on a server that does not report, players can practice an official match, and read that it does not count")
{
    Table table;
    table.match.reportsNothing();
    table.ask(Kind::Official);

    CHECK(table.game.lineups.empty());
    CHECK(table.game.said("Practice only: this server does not report matches. This official match does not count."));
    CHECK(table.game.said("Official match: Red against Green."));
    CHECK(table.game.countdowns == std::vector<int>{10});

    table.match.started();
    table.wait(1800);
    table.match.ended(false);

    CHECK(table.game.reports.empty());
    CHECK(table.game.said("It was for practice and is not reported."));
}

TEST_CASE("on a server that does not report, a match can be as short as the players like")
{
    Table table;
    table.match.reportsNothing();
    table.game.limit = 300;
    table.ask(Kind::Fun);
    REQUIRE(table.game.countdowns.size() == 1);

    table.match.started();
    table.wait(60);
    table.match.finish(alice);

    CHECK(table.game.ended);
    CHECK(table.game.reports.empty());
    CHECK(table.game.said("It was for practice and is not reported."));
}

TEST_CASE("on a server that does not report, players still need a global login")
{
    Table table;
    table.match.reportsNothing();
    table.game.players.push_back(Seat(4, Color::Red, {"", "Guest"}, true));
    table.ask(Kind::Fun);

    CHECK(table.game.countdowns.empty());
    CHECK(table.game.said("Guest"));
}

TEST_CASE("players who change during the question have to ask again")
{
    Table table;
    table.ask();
    table.game.players = {alice};
    table.accept();

    CHECK(table.game.said("The players have changed"));
    CHECK(table.game.countdowns.empty());
}

TEST_CASE("an answer to an older question is ignored")
{
    Table table;
    table.ask();
    table.match.cancel(alice);
    table.ask();
    table.match.lineupAnswered(1, example("lineup-answer.json"));

    CHECK(table.game.countdowns.empty());
}

TEST_CASE("a player without a global login cannot be in a match")
{
    Table table;
    table.game.players.push_back(Seat(4, Color::Red, {"", "Guest"}, true));
    table.ask();

    CHECK(table.game.lineups.empty());
    CHECK(table.game.said("Guest"));
}

TEST_CASE("a match needs players on two colors")
{
    Table table;
    table.game.players = {alice, watcher};
    table.ask();

    CHECK(table.game.lineups.empty());
    CHECK(table.game.said("two colors"));
}

TEST_CASE("observers cannot start or end a match")
{
    Table table;
    table.match.start(watcher, Kind::Fun, 10);
    CHECK(table.game.lineups.empty());

    table.play();
    table.wait(1000);
    table.match.finish(watcher);
    table.match.cancel(watcher);
    CHECK_FALSE(table.game.ended);
}

TEST_CASE("observers can pause a match, for example a referee")
{
    Table table;
    table.play();
    table.match.pause(watcher);
    CHECK(table.game.paused);
    table.match.resume(watcher);
    CHECK_FALSE(table.game.paused);
}

TEST_CASE("a recording that could not be saved is not reported")
{
    Table table;
    table.game.canSave = false;
    table.play();
    table.wait(1800);
    table.match.ended(false);

    CHECK(table.report().count("recording") == 0);
}

TEST_CASE("there is one match at a time")
{
    Table table;
    table.play();
    table.ask(Kind::Fun);

    CHECK(table.game.lineups.size() == 1);
}

TEST_CASE("a time limit below the minimum duration does not start a match")
{
    Table table;
    table.game.limit = 600;
    table.ask();
    table.accept();

    CHECK(table.game.countdowns.empty());
    CHECK(table.game.said("15:00"));
}

TEST_CASE("a time limit the website does not take does not start a match")
{
    Table table;
    table.game.limit = 14401;
    table.ask();
    table.accept();

    CHECK(table.game.countdowns.empty());
    CHECK(table.game.said("240:00"));
}

TEST_CASE("a match that runs to its end is reported as it was announced")
{
    Table table;
    table.play();
    table.match.winsChanged(Color::Red, 0, 1);
    table.wait(1801);
    table.match.ended(false);

    const json report = table.report();
    CHECK(report["type"] == "official");
    CHECK(report["started_at"] == "2026-10-03T18:00:03Z");
    CHECK(report["duration_seconds"] == 1800);
    CHECK(report["map"] == "hix");
    CHECK(report["recording"] == "20261003-1800-official-Red-vs-Maverics.rec");
    CHECK(report["recording"] == table.game.recording);
    CHECK(report["teams"][0]["team_id"].is_null());
    CHECK(report["teams"][0]["score"] == 1);
    CHECK(report["teams"][0]["players"][0]["bzid"] == "800000001");
    CHECK(report["teams"][1]["team_id"] == 7);
    CHECK(table.game.said("Red 1, Maverics 0"));
    CHECK_FALSE(table.match.isOn());
}

TEST_CASE("without a recording the report names none")
{
    Table table;
    table.game.canRecord = false;
    table.play();
    table.wait(1800);
    table.match.ended(false);

    CHECK(table.report().count("recording") == 0);
    CHECK(table.game.recording.empty());
}

TEST_CASE("the name of a recording is safe for every file system")
{
    Table table;
    table.ask();
    json answer = json::parse(example("lineup-answer.json"));
    answer["teams"][1]["team_name"] = "../Die B\xc3\xa4ren & Co/";
    table.match.lineupAnswered(1, answer.dump());
    table.match.started();
    table.wait(1800);
    table.match.ended(false);

    CHECK(table.game.recording.find_first_not_of("abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_-.") == std::string::npos);
    CHECK(table.game.recording.find("..") == std::string::npos);
}

TEST_CASE("finish before the minimum duration lets the match go on")
{
    Table table;
    table.play();
    table.wait(700);
    table.match.finish(bob);

    CHECK_FALSE(table.game.ended);
    CHECK(table.game.said("3:20"));
    CHECK(table.match.isOn());
}

TEST_CASE("finish after the minimum duration reports the time that was played")
{
    Table table;
    table.play(Kind::Fun);
    table.wait(1000);
    table.match.finish(bob);

    CHECK(table.game.ended);
    CHECK(table.report()["type"] == "fun");
    CHECK(table.report()["duration_seconds"] == 1000);
}

TEST_CASE("a pause counts neither for the match nor for its players")
{
    Table table;
    table.play();
    table.wait(200);
    table.match.pause(alice);
    table.wait(5000);
    table.match.resume(bob);
    table.wait(600);
    table.match.finish(alice);
    CHECK_FALSE(table.game.ended);

    table.wait(100);
    table.match.finish(alice);
    CHECK(table.report()["duration_seconds"] == 900);
}

TEST_CASE("cancel throws the match away, whenever it is typed")
{
    SUBCASE("while the website is asked")
    {
        Table table;
        table.ask();
        table.match.cancel(alice);
        table.accept();
        CHECK(table.game.countdowns.empty());
    }
    SUBCASE("during the countdown")
    {
        Table table;
        table.ask();
        table.accept();
        table.match.cancel(alice);
        CHECK(table.game.countdownCancelled);
        CHECK_FALSE(table.match.isOn());
    }
    SUBCASE("in the last minute")
    {
        Table table;
        table.play();
        table.wait(1790);
        table.match.cancel(alice);
        CHECK(table.game.ended);
        CHECK(table.game.reports.empty());
        CHECK(table.game.recording == "20261003-1800-official-Red-vs-Maverics-cancelled.rec");
    }
}

TEST_CASE("a match somebody else ends counts from the minimum duration on")
{
    SUBCASE("too early")
    {
        Table table;
        table.play();
        table.wait(800);
        table.match.ended(true);
        CHECK(table.game.reports.empty());
        CHECK(table.game.said("not reported"));
    }
    SUBCASE("late enough")
    {
        Table table;
        table.play();
        table.wait(950);
        table.match.ended(true);
        CHECK(table.report()["duration_seconds"] == 950);
    }
}

TEST_CASE("a match everybody left is over, and counts from the minimum duration on")
{
    Table early;
    early.play();
    early.wait(800);
    early.match.left(alice);
    CHECK(early.match.isOn());
    early.match.left(bob);
    CHECK(early.game.ended);
    CHECK(early.game.reports.empty());

    Table late;
    late.play();
    late.wait(1740);
    late.match.left(alice);
    late.match.left(bob);
    CHECK(late.game.ended);
    CHECK(late.report()["duration_seconds"] == 1740);
}

TEST_CASE("somebody who comes later plays for the side as it was announced")
{
    Table table;
    table.play();
    table.wait(600);
    table.match.arrived(Seat(6, Color::Green, {"800000009", "Late"}, false));
    table.match.spawned("800000009");
    table.wait(1200);
    table.match.ended(false);

    const json green = table.report()["teams"][1];
    CHECK(green["team_id"] == 7);
    CHECK(green["players"].size() == 2);
}

TEST_CASE("somebody who has played too little is not in the report")
{
    Table table;
    table.play();
    table.wait(1600);
    table.match.arrived(Seat(6, Color::Green, {"800000009", "Late"}, true));
    table.wait(200);
    table.match.ended(false);

    CHECK(table.report()["teams"][1]["players"].size() == 1);
}

TEST_CASE("a color that is no side of the match is not reported")
{
    Table table;
    table.play();
    table.match.arrived(Seat(6, Color::Blue, {"800000009", "Lost"}, true));
    table.wait(1800);
    table.match.ended(false);

    CHECK(table.report()["teams"].size() == 2);
    CHECK(table.game.said("not part of this match"));
}

TEST_CASE("three teams can play a match")
{
    Table table;
    table.game.players.push_back(Seat(6, Color::Blue, {"800000009", "Lisa"}, true));
    table.ask(Kind::Fun);
    json answer = json::parse(example("lineup-answer.json"));
    answer["teams"].push_back({{"color", "blue"}, {"team_id", 9}, {"team_name", "Blues"}});
    table.match.lineupAnswered(1, answer.dump());
    table.match.started();
    table.match.winsChanged(Color::Blue, 0, 1);
    table.wait(1800);
    table.match.ended(false);

    CHECK(table.game.said("Fun match: Red against Maverics (green) against Blues (blue)."));
    CHECK(table.report()["teams"].size() == 3);
    CHECK(table.report()["teams"][2]["score"] == 1);
}

TEST_CASE("a clock that is not ours is left alone")
{
    Table table;
    table.match.started();
    table.wait(1800);
    table.match.ended(false);

    CHECK(table.game.reports.empty());
    CHECK(table.game.recording.empty());
}

TEST_CASE("each match starts at zero")
{
    Table table;
    table.play();
    table.match.winsChanged(Color::Red, 0, 1);
    table.wait(1800);
    table.match.ended(false);
    const std::string first = json::parse(table.game.reports[0])["id"];
    table.game.reports.clear();

    table.play();
    table.wait(1800);
    table.match.ended(false);

    CHECK(table.report()["teams"][0]["score"] == 0);
    CHECK(table.report()["id"] != first);
}

TEST_CASE("the clock can be stopped again while it is about to start")
{
    Table table;
    table.play();
    table.match.pause(alice);
    table.game.resumesAtOnce = false; // the game counts some seconds down first
    table.match.resume(alice);

    table.match.pause(bob);

    CHECK(table.game.paused);
    table.match.pause(bob);
    CHECK(table.game.said("paused already"));
}

TEST_CASE("a match that is running when the plugin stops counts like one that ended early")
{
    Table late;
    late.play();
    late.wait(1200);
    late.match.abandon();

    CHECK(late.report()["duration_seconds"] == 1200);
    CHECK_FALSE(late.game.ended); // the players can go on without us
    CHECK_FALSE(late.match.isOn());

    Table early;
    early.play();
    early.wait(300);
    early.match.abandon();
    CHECK(early.game.reports.empty());
    CHECK(early.game.said("not reported"));

    Table countdown;
    countdown.ask();
    countdown.accept();
    countdown.match.abandon();
    CHECK(countdown.game.countdownCancelled);
}

TEST_CASE("a match is over when the time is, also when the game does not say so")
{
    Table table;
    table.play();
    table.wait(1804);
    table.match.watchTime();
    CHECK(table.match.isOn()); // the game comes first

    table.wait(2);
    table.match.watchTime();
    CHECK(table.game.ended);
    CHECK(table.report()["duration_seconds"] == 1800);
}

TEST_CASE("a side that is empty before the start stops the countdown")
{
    Table table;
    table.ask();
    table.accept();
    table.game.players = {alice, watcher};
    table.match.left(bob);

    CHECK(table.game.countdownCancelled);
    CHECK_FALSE(table.match.isOn());
    CHECK(table.game.said("Maverics"));
}

TEST_CASE("somebody the website was not asked about stops the countdown")
{
    Table table;
    table.ask();
    table.accept();
    const Seat stranger(6, Color::Green, {"800000009", "Mallory"}, false);
    table.game.players.push_back(stranger);
    table.match.arrived(stranger);

    CHECK(table.game.countdownCancelled);
    CHECK_FALSE(table.match.isOn());
    CHECK(table.game.said("Mallory"));

    table.ask();
    CHECK(table.game.lineups.size() == 2);
}

TEST_CASE("a player who changes to the other side stops the countdown")
{
    Table table;
    table.game.players.push_back(Seat(4, Color::Red, {"800000004", "Dave"}, true));
    table.ask();
    table.accept();
    table.match.arrived(Seat(4, Color::Green, {"800000004", "Dave"}, false));

    CHECK(table.game.countdownCancelled);
}

TEST_CASE("an observer, or a player who comes back to their side, does not stop the countdown")
{
    Table table;
    table.game.players.push_back(Seat(4, Color::Green, {"800000004", "Dave"}, true));
    table.ask();
    table.accept();
    table.match.arrived(Seat(7, Color::None, {"800000009", "Mallory"}, false));
    table.match.left(bob);
    table.match.arrived(Seat(8, Color::Green, bob.player, false));

    CHECK_FALSE(table.game.countdownCancelled);
    CHECK(table.match.isOn());
}

TEST_CASE("a side that lost its flag is dead until it comes back")
{
    Table table;
    table.play();
    table.wait(200);
    table.match.captured(Color::Green);
    table.wait(1600);
    table.match.ended(false);

    CHECK(table.report()["teams"][0]["players"].size() == 1);
    CHECK(table.report()["teams"][1]["players"].empty());
}

TEST_CASE("the website gets a name of the map it takes")
{
    const auto reported = [](const std::string &map) {
        Table table;
        table.match.playsOn(map);
        table.play();
        table.wait(1800);
        table.match.ended(false);
        const json report = table.report();
        return report.count("map") > 0 ? report["map"].get<std::string>() : std::string("(none)");
    };

    CHECK(reported("hix") == "hix");
    CHECK(reported(std::string(120, 'x')) == std::string(100, 'x'));
    CHECK(reported("H\xC3\xBCgel \xF0\x9F\x9A\x80") == "H\xC3\xBCgel ");
    CHECK(reported("\xF0\x9F\x9A\x80 ") == "(none)");
    CHECK(reported("   ") == "(none)");
}
