#pragma once

#include "core/captures.h"
#include "core/match_data.h"
#include "core/roster.h"

namespace league
{
/** Somebody on the server. */
struct Seat
{
    Seat(int slot_, Color color_, const Player &player_, bool isAlive_)
        : slot(slot_), color(color_), player(player_), isAlive(isAlive_) {}

    int slot;
    Color color;
    Player player; ///< without a BZID when there is no global login
    bool isAlive;
};

/** What a match needs from the game server. The tests play the server themselves. */
class Game
{
public:
    virtual ~Game() {}

    virtual void sayToAll(const std::string &text) = 0;
    virtual void sayTo(int slot, const std::string &text) = 0;

    virtual std::vector<Seat> seats() const = 0;
    virtual double now() const = 0; ///< seconds of a clock that never jumps
    virtual std::time_t utc() const = 0;
    virtual double timeLimit() const = 0;
    virtual bool isClockRunning() const = 0; ///< or counting down, whoever started it

    /** The answer goes to LeagueMatch::lineupAnswered() with the same number. */
    virtual void askForLineup(int question, const std::string &body) = 0;
    virtual void report(const std::string &id, const std::string &body, std::time_t endedAt, int maxAge) = 0;

    virtual void startCountdown(int seconds) = 0;
    virtual void cancelCountdown() = 0;
    virtual void endGame() = 0;
    virtual void pause(const std::string &callsign) = 0;
    virtual void resume(const std::string &callsign) = 0;

    virtual bool startRecording() = 0;
    /** @return whether there is a recording now. The game says so to everyone. */
    virtual bool saveRecording(const std::string &name) = 0;
};

/** One league match after the other: from the command to the report. */
class LeagueMatch
{
public:
    explicit LeagueMatch(Game &game);

    /** The name of the map for the report, or nothing. */
    void playsOn(const std::string &map);
    /** For practice: matches of both kinds, without the website, and as short as the players like. */
    void reportsNothing();

    /** From the question to the website until the end. */
    bool isOn() const;
    bool isRunning() const;

    // Commands of the players.
    void start(const Seat &caller, Kind kind, int countdown);
    void cancel(const Seat &caller);
    void finish(const Seat &caller);
    void pause(const Seat &caller);
    void resume(const Seat &caller);

    /** @param body nothing when no answer came */
    void lineupAnswered(int question, const std::string &body);

    // What happens in the game.
    void started();
    void ended(bool isEarly);
    void paused();
    void resumed();
    void arrived(const Seat &seat);
    void left(const Seat &seat);
    void spawned(const std::string &bzid);
    void died(const std::string &bzid);
    void winsChanged(Color color, int before, int now);

    /** The game tells nobody about the deaths of a side that lost its flag. */
    void captured(Color loser);
    /**
     * To be called often. A website that is slow counts as one that does not answer, and the
     * game does not say that a match is over when a score limit ended it.
     */
    void watchTime();
    /** The plugin has to go, and the players stay. */
    void abandon();

private:
    enum class State { Idle, Asking, Countdown, Running };

    bool mayPlay(const Seat &caller, const std::string &action);
    std::vector<Side> sidesNow() const;
    bool isSide(Color color) const;
    /** Whether the website was asked about this player on this side. */
    bool wasAnnounced(const Seat &seat) const;
    double played() const;
    std::string announcement() const;
    std::string recordingName() const;
    void startCountdown();
    /** Tells everybody the result, and reports it. */
    void close(int seconds, const std::string &recording);

    Game &game;
    std::string map;
    bool hasReports;

    State state;
    Kind kind;
    int question;
    int countdown;
    double askedAt;
    bool isAnswered;  ///< else the match is one nobody has checked
    int minDuration;  ///< as the website said last, like the next one
    int maxReportAge;
    std::vector<Side> sides;

    std::time_t startedAt;
    double runningSince; ///< negative while the match is paused
    bool isResuming;     ///< the game counts down until the clock runs again
    double playedBefore; ///< seconds until the last pause
    bool isRecording;
    std::string cancelledBecause; ///< empty unless the match is thrown away
    Captures captures;
    Roster roster;
};
}
