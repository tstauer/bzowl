#include "core/roster.h"

#include <algorithm>

namespace league
{
namespace
{
const double minSecondsPlayed = 300;
// The game blows a tank up for 5 seconds. Whoever waits longer than this is not playing.
const double usualWait = 7.5;
}

void Roster::arrive(const Player &player, Color color, double time)
{
    leave(player.bzid, time);

    Entry &entry = entries[player.bzid];
    entry.player = player;
    entry.color = color;
    entry.since = entry.waitingSince = time;
    entry.isWaiting = true;
}

void Roster::leave(const std::string &bzid, double time)
{
    Entry *entry = present(bzid);
    if (!entry)
        return;

    stopWaiting(*entry, time);
    entry->played[entry->color] += time - entry->since;
    entry->color = Color::None;
}

void Roster::spawn(const std::string &bzid, double time)
{
    if (Entry *entry = present(bzid))
    {
        stopWaiting(*entry, time);
        entry->hasSpawned = true;
    }
}

void Roster::die(const std::string &bzid, double time)
{
    Entry *entry = present(bzid);
    if (entry && !entry->isWaiting)
    {
        entry->isWaiting = true;
        entry->waitingSince = time;
    }
}

void Roster::dieAll(Color color, double time)
{
    for (const auto &entry : entries)
    {
        if (entry.second.color == color)
            die(entry.first, time);
    }
}

void Roster::end(double time)
{
    for (const auto &entry : entries)
        leave(entry.first, time);
}

bool Roster::isEmpty() const
{
    return std::none_of(entries.begin(), entries.end(), [](const std::pair<const std::string, Entry> &entry) {
        return entry.second.color != Color::None;
    });
}

std::vector<Player> Roster::playersOf(Color color) const
{
    std::vector<Player> players;
    for (const auto &item : entries)
    {
        const Entry &entry = item.second;
        double total = 0;
        double longest = 0;
        Color side = Color::None;
        for (const auto &played : entry.played)
        {
            total += played.second;
            if (played.second > longest)
            {
                longest = played.second;
                side = played.first;
            }
        }
        if (side == color && entry.hasSpawned && total >= minSecondsPlayed)
            players.push_back(entry.player);
    }

    return players;
}

Roster::Entry *Roster::present(const std::string &bzid)
{
    const auto found = entries.find(bzid);

    return found == entries.end() || found->second.color == Color::None ? nullptr : &found->second;
}

void Roster::stopWaiting(Entry &entry, double time)
{
    if (entry.isWaiting)
        entry.since += std::max(0.0, time - entry.waitingSince - usualWait);
    entry.isWaiting = false;
}
}
