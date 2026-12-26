#include "core/captures.h"

namespace league
{
void Captures::winsChanged(Color color, int before, int now)
{
    if (now == before + 1)
        ++captures[color];
}

int Captures::of(Color color) const
{
    const auto found = captures.find(color);

    return found == captures.end() ? 0 : found->second;
}
}
