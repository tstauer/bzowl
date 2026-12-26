#pragma once

#include "core/match_data.h"

#include <map>

namespace league
{
/**
 * Who has played, for how long, and on which side. All times are seconds of the match,
 * so a pause does not count.
 */
class Roster
{
public:
    void arrive(const Player &player, Color color, double time);
    void leave(const std::string &bzid, double time);
    void spawn(const std::string &bzid, double time);
    void die(const std::string &bzid, double time);
    /** A side lost its flag, and all its tanks with it. */
    void dieAll(Color color, double time);
    /** The match is over: everybody leaves. */
    void end(double time);

    bool isEmpty() const;
    /** Those who played long enough, each on the side they were on longer. */
    std::vector<Player> playersOf(Color color) const;

private:
    struct Entry
    {
        Entry() : color(Color::None), since(0), waitingSince(0), isWaiting(true), hasSpawned(false) {}

        Player player;
        Color color; ///< None when the player is not there
        double since;
        double waitingSince;
        bool isWaiting; ///< for the next life
        bool hasSpawned;
        std::map<Color, double> played;
    };

    Entry *present(const std::string &bzid);
    static void stopWaiting(Entry &entry, double time);

    std::map<std::string, Entry> entries; ///< by BZID
};
}
