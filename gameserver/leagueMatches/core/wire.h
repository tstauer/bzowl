#pragma once

#include "core/match_data.h"

#include <map>

/** Writes the requests of the match API and reads its answers. */
namespace league
{
std::string writeLineup(Kind kind, const std::vector<Side> &sides);
std::string writeReport(const Report &report);

struct LineupAnswer
{
    enum Result
    {
        Accepted,
        Refused,
        NoAnswer, ///< nothing, or something else than an answer of the match API
    };

    LineupAnswer() : result(NoAnswer), minDurationSeconds(0), maxReportAgeSeconds(0) {}

    Result result;
    std::vector<Team> teams; ///< in the order of the request
    int minDurationSeconds;
    int maxReportAgeSeconds;
    std::vector<std::string> reasons; ///< for the players, when the lineup is refused
};

/** @param sides how many sides the request had */
LineupAnswer readLineupAnswer(const std::string &body, std::size_t sides);

struct ReportAnswer
{
    enum Result
    {
        Stored,
        TryAgain,      ///< later: no answer, or the website had a problem
        WrongSettings, ///< the token or the address: an operator or an admin has to act, then the report can go out
        Refused,       ///< for good
    };

    ReportAnswer() : result(TryAgain) {}

    Result result;
    std::vector<std::string> messages; ///< for the players
};

ReportAnswer readReportAnswer(const std::string &body);

struct TeamsAnswer
{
    enum Result
    {
        Listed,
        Refused,
        NoAnswer, ///< nothing, or something else than an answer of the match API
    };

    TeamsAnswer() : result(NoAnswer) {}

    Result result;
    std::map<std::string, std::string> names; ///< of the team, by the BZID of a player
    std::string reason;                       ///< when the website refuses
};

TeamsAnswer readTeamsAnswer(const std::string &body);
}
