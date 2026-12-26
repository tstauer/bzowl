#include "core/match_data.h"

namespace league
{
std::string colorCode(Color color)
{
    switch (color)
    {
    case Color::Red:
        return "red";
    case Color::Green:
        return "green";
    case Color::Blue:
        return "blue";
    case Color::Purple:
        return "purple";
    case Color::None:
        break;
    }

    return "none";
}

std::string colorName(Color color)
{
    std::string name = colorCode(color);
    name[0] = static_cast<char>(name[0] - 'a' + 'A');

    return name;
}

std::string Side::name() const
{
    return team.isLeagueTeam ? team.name : colorName(color);
}
}
