#include "core/team_names.h"

#include "core/chat_lines.h"
#include "core/wire.h"

namespace league
{
namespace
{
const double secondsBetweenLists = 300;
}

bool TeamNames::isDue(double now) const
{
    return !wasAsked || now - askedAt >= secondsBetweenLists;
}

void TeamNames::asked(double now)
{
    wasAsked = true;
    askedAt = now;
}

std::string TeamNames::answered(const std::string &body)
{
    const TeamsAnswer answer = readTeamsAnswer(body);
    std::string news;
    if (answer.result == TeamsAnswer::Listed)
    {
        names = answer.names;
        news = "the league website answers, team names are shown next to the players";
    }
    else
    {
        news = "WARNING: no new team names. ";
        news += answer.result == TeamsAnswer::Refused ? answer.reason : "The league website did not answer.";
    }

    if (news == lastNews)
        return "";
    lastNews = news;

    return news;
}

std::string TeamNames::of(const std::string &bzid) const
{
    const auto name = names.find(bzid);
    if (name == names.end())
        return "";

    // The text next to a callsign can be as long as a line in the chat (MottoLen in include/global.h).
    const std::vector<std::string> lines = chatLines(name->second);

    return lines.empty() ? "" : lines.front();
}
}
