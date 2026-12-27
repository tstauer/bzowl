#include "core/wire.h"

#include "third_party/json.hpp"

#include <algorithm>
#include <cstdio>
#include <limits>
#include <utility>

namespace league
{
namespace
{
using nlohmann::json;

std::string kindCode(Kind kind)
{
    return kind == Kind::Official ? "official" : "fun";
}

std::string text(const json &object)
{
    // File names and maps come from the disk of the operator and can have any bytes.
    return object.dump(-1, ' ', false, json::error_handler_t::replace);
}

json players(const Side &side)
{
    json list = json::array();
    for (const Player &player : side.players)
        list.push_back({{"bzid", player.bzid}, {"callsign", player.callsign}});

    return list;
}

std::string timestamp(std::time_t time)
{
    std::tm utc = std::tm();
    gmtime_r(&time, &utc);
    char buffer[32];
    std::strftime(buffer, sizeof buffer, "%Y-%m-%dT%H:%M:%SZ", &utc);

    return buffer;
}

/** The answer as an object, or null for anything the match API would not say. */
json parse(const std::string &body)
{
    json answer = json::parse(body, nullptr, false);

    return answer.is_object() ? std::move(answer) : json();
}

std::vector<std::string> messagesOf(const json &list)
{
    std::vector<std::string> messages;
    for (const json &entry : list)
        messages.push_back(entry.at("message").get<std::string>());

    return messages;
}

/** Why the website said no: the single problems, or the one sentence when there are none. */
std::vector<std::string> reasonsOf(const json &answer)
{
    if (answer.count("errors") > 0 && !answer.at("errors").empty())
        return messagesOf(answer.at("errors"));

    return {answer.at("message").get<std::string>()};
}

LineupAnswer lineupAnswer(const json &answer, std::size_t sides)
{
    LineupAnswer result;
    if (answer.at("status") == "error")
    {
        // The website had a problem, which says nothing about the players.
        if (answer.at("code") == "server_error")
            return result;

        result.reasons = reasonsOf(answer);
        result.result = LineupAnswer::Refused;

        return result;
    }

    for (const json &team : answer.at("teams"))
        result.teams.push_back(team.at("team_id").is_null()
            ? Team()
            : Team(team.at("team_id").get<long long>(), team.at("team_name").get<std::string>()));
    result.minDurationSeconds = answer.at("rules").at("min_duration_seconds").get<int>();
    result.maxReportAgeSeconds = static_cast<int>(
        std::min<long long>(answer.at("rules").at("max_report_age_seconds").get<long long>(), std::numeric_limits<int>::max()));
    if (answer.at("status") == "ok" && result.teams.size() == sides)
        result.result = LineupAnswer::Accepted;

    return result;
}

ReportAnswer reportAnswer(const json &answer)
{
    ReportAnswer result;
    if (answer.at("status") == "error")
    {
        const std::string code = answer.at("code").get<std::string>();
        result.messages = reasonsOf(answer);
        if (code == "server_error" || code == "report_in_progress")
            result.result = ReportAnswer::TryAgain;
        else if (code == "unauthorized" || code == "forbidden" || code == "not_found")
            result.result = ReportAnswer::WrongSettings;
        else
            result.result = ReportAnswer::Refused;

        return result;
    }

    for (const json &team : answer.at("teams"))
    {
        if (team.at("team_name").is_null() || team.at("old_rating").is_null() || team.at("new_rating").is_null())
            continue;

        const int rating = team.at("new_rating").get<int>();
        char change[64];
        std::snprintf(change, sizeof change, ": rating %d (%+d)", rating, rating - team.at("old_rating").get<int>());
        result.messages.push_back(team.at("team_name").get<std::string>() + change);
    }
    for (const std::string &warning : messagesOf(answer.at("warnings")))
        result.messages.push_back(warning);
    result.messages.push_back(answer.at("url").get<std::string>());
    if (answer.at("status") == "ok")
        result.result = ReportAnswer::Stored;

    return result;
}

TeamsAnswer teamsAnswer(const json &answer)
{
    TeamsAnswer result;
    if (answer.at("status") == "error")
    {
        if (answer.at("code") == "server_error")
            return result;

        result.reason = answer.at("message").get<std::string>();
        result.result = TeamsAnswer::Refused;

        return result;
    }

    for (const json &team : answer.at("teams"))
    {
        const std::string name = team.at("team_name").get<std::string>();
        for (const json &player : team.at("players"))
            result.names[player.at("bzid").get<std::string>()] = name;
    }
    result.result = TeamsAnswer::Listed;

    return result;
}
}

std::string writeLineup(Kind kind, const std::vector<Side> &sides)
{
    json teams = json::array();
    for (const Side &side : sides)
        teams.push_back({{"color", colorCode(side.color)}, {"players", players(side)}});

    return text({{"type", kindCode(kind)}, {"teams", teams}});
}

std::string writeReport(const Report &report)
{
    json teams = json::array();
    for (const Side &side : report.sides)
    {
        json team = {{"color", colorCode(side.color)}, {"score", side.score}, {"players", players(side)}};
        team["team_id"] = side.team.isLeagueTeam ? json(side.team.id) : json();
        teams.push_back(team);
    }

    json written = {
        {"id", report.id},
        {"type", kindCode(report.kind)},
        {"started_at", timestamp(report.startedAt)},
        {"duration_seconds", report.durationSeconds},
        {"teams", teams},
    };
    if (!report.map.empty())
        written["map"] = report.map;
    if (!report.recording.empty())
        written["recording"] = report.recording;

    return text(written);
}

LineupAnswer readLineupAnswer(const std::string &body, std::size_t sides)
{
    try
    {
        return lineupAnswer(parse(body), sides);
    }
    catch (const json::exception &)
    {
        // A field is missing or is something else: an answer nobody can rely on.
        return LineupAnswer();
    }
}

ReportAnswer readReportAnswer(const std::string &body)
{
    try
    {
        return reportAnswer(parse(body));
    }
    catch (const json::exception &)
    {
        return ReportAnswer();
    }
}

TeamsAnswer readTeamsAnswer(const std::string &body)
{
    try
    {
        return teamsAnswer(parse(body));
    }
    catch (const json::exception &)
    {
        return TeamsAnswer();
    }
}
}
