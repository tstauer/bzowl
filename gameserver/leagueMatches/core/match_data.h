#pragma once

#include <ctime>
#include <string>
#include <vector>

/** What the plugin and the website talk about: docs/infrastructure/match-api.md. */
namespace league
{
enum class Kind { Official, Fun };

/** The colors that can be a side of a match. None is everybody else: observers, rogues. */
enum class Color { None, Red, Green, Blue, Purple };

struct Player
{
    std::string bzid;
    std::string callsign;
};

/** The league team that stands on a color, or none. */
struct Team
{
    Team() : isLeagueTeam(false), id(0) {}
    Team(long long id_, const std::string &name_) : isLeagueTeam(true), id(id_), name(name_) {}

    bool isLeagueTeam;
    long long id;
    std::string name;
};

struct Side
{
    explicit Side(Color color_) : color(color_), score(0) {}

    /** What players call this side: the name of its team, or its color. */
    std::string name() const;

    Color color;
    Team team;
    int score;
    std::vector<Player> players;
};

struct Report
{
    Report() : kind(Kind::Fun), startedAt(0), durationSeconds(0) {}

    std::string id;
    Kind kind;
    std::time_t startedAt;
    int durationSeconds;
    std::string map;
    std::string recording;
    std::vector<Side> sides;
};

/** "red", as the website writes it. */
std::string colorCode(Color color);
/** "Red", for people. */
std::string colorName(Color color);
}
