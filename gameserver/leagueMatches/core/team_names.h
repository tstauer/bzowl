#pragma once

#include <map>
#include <string>

namespace league
{
/**
 * The league team of each player, for the text the game shows next to a callsign.
 *
 * The game wants that text at the moment somebody joins, too early to ask the website
 * about them. So the names of all teams are here before.
 */
class TeamNames
{
public:
    TeamNames() : wasAsked(false), askedAt(0) {}

    bool isDue(double now) const;
    void asked(double now);
    /** @return news for the operator, or nothing when it is the same as last time */
    std::string answered(const std::string &body);
    /** Nothing for somebody without a team. */
    std::string of(const std::string &bzid) const;

private:
    std::map<std::string, std::string> names;
    std::string lastNews;
    bool wasAsked;
    double askedAt;
};
}
