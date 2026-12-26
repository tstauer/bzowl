#pragma once

#include <string>

namespace league
{
/** A random id (UUID version 4). The website knows a match by it, however often it is reported. */
std::string newUuid();
}
