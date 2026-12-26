#pragma once

#include "core/match_data.h"

#include <map>

namespace league
{
/**
 * The captures of each side. The game has a counter of its own, but starts a team over
 * when all its players leave and somebody comes back, and says so to nobody.
 */
class Captures
{
public:
    /** The game says a color has a new number of wins. Only one more is a capture. */
    void winsChanged(Color color, int before, int now);
    int of(Color color) const;

private:
    std::map<Color, int> captures;
};
}
