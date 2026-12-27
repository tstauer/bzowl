#include "map_file.h"

#include <fstream>

namespace league
{
std::string mapInFile(const std::string &path)
{
    std::ifstream file(path.c_str());
    std::string name;
    std::getline(file, name);

    const char *const blanks = " \t\r";
    name.erase(name.find_last_not_of(blanks) + 1);
    name.erase(0, name.find_first_not_of(blanks));

    // It can be the file of the map or of its settings. The same map has to have the same name on every server.
    name.erase(0, name.find_last_of('/') + 1);
    for (const std::string ending : {".conf", ".bzw"})
    {
        if (name.size() >= ending.size() && name.compare(name.size() - ending.size(), ending.size(), ending) == 0)
            return name.substr(0, name.size() - ending.size());
    }

    return name;
}
}
