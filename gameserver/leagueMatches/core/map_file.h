#pragma once

#include <string>

namespace league
{
/**
 * The name of the map, from the first line of a file. On a server that changes its maps,
 * whatever changes them writes it there.
 *
 * @return nothing when the file cannot be read, or has no name in its first line
 */
std::string mapInFile(const std::string &path);
}
