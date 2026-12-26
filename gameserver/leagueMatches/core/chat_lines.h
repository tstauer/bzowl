#pragma once

#include <string>
#include <vector>

namespace league
{
/** Splits a text into lines the game shows in full. It cuts longer ones without a word. */
std::vector<std::string> chatLines(const std::string &text);
}
