#include "third_party/doctest.h"

#include "core/map_file.h"

#include <cstdio>
#include <fstream>
#include <string>

using league::mapInFile;

namespace
{
/** What the plugin takes from a file with this content. */
std::string mapIn(const std::string &content)
{
    const std::string path = "/tmp/league-map-file";
    std::ofstream(path.c_str(), std::ios::binary) << content;
    const std::string map = mapInFile(path);
    std::remove(path.c_str());

    return map;
}
}

TEST_CASE("the first line of the file is the name of the map")
{
    CHECK(mapIn("hix\n") == "hix");
    CHECK(mapIn("hix") == "hix");
    CHECK(mapIn("Two Bases\nbabel\n") == "Two Bases");
    CHECK(mapIn("  hix \r\n") == "hix");
}

TEST_CASE("the name of a file with a map becomes the name of the map")
{
    CHECK(mapIn("hix.conf\n") == "hix");
    CHECK(mapIn("/srv/maps/hix.bzw\n") == "hix");
    CHECK(mapIn("hix 2.1\n") == "hix 2.1");
    CHECK(mapIn(".conf\n") == "");
}

TEST_CASE("a file without a name gives none")
{
    CHECK(mapIn("") == "");
    CHECK(mapIn("\nhix\n") == "");
    CHECK(mapIn(" \t\r\n") == "");
    CHECK(mapInFile("/no/such/file") == "");
    CHECK(mapInFile("/tmp") == "");
}
