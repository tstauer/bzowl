#include "third_party/doctest.h"

#include "core/uuid.h"

#include <regex>
#include <set>

TEST_CASE("an id has the form of a UUID")
{
    CHECK(std::regex_match(league::newUuid(), std::regex("[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}")));
}

TEST_CASE("every match gets its own id")
{
    std::set<std::string> ids;
    for (int i = 0; i < 1000; ++i)
        ids.insert(league::newUuid());

    CHECK(ids.size() == 1000);
}
