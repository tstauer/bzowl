#pragma once

#include <cstdlib>
#include <fstream>
#include <sstream>
#include <stdexcept>
#include <string>

// The example requests and answers of the match API. The tests of the website read the
// same files, so a change of the format on one side fails on the other.
inline std::string example(const std::string &name)
{
    const char *directory = std::getenv("EXAMPLES");
    std::ifstream file((std::string(directory ? directory : "../tests/fixtures/match-api") + "/" + name).c_str());
    if (!file)
        throw std::runtime_error("There is no example " + name);

    std::stringstream content;
    content << file.rdbuf();
    return content.str();
}
