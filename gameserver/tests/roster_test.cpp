#include "third_party/doctest.h"

#include "core/captures.h"
#include "core/roster.h"

using namespace league;

namespace
{
const Player alice = {"1", "Alice"};

std::size_t counted(const Roster &roster, Color color)
{
    return roster.playersOf(color).size();
}
} // namespace

TEST_CASE("captures are counted one by one")
{
    Captures captures;
    captures.winsChanged(Color::Red, 0, 1);
    captures.winsChanged(Color::Red, 1, 2);
    captures.winsChanged(Color::Green, 0, 1);

    CHECK(captures.of(Color::Red) == 2);
    CHECK(captures.of(Color::Green) == 1);
    CHECK(captures.of(Color::Blue) == 0);
}

TEST_CASE("a team that leaves and comes back keeps its captures")
{
    Captures captures;
    captures.winsChanged(Color::Red, 0, 1);
    captures.winsChanged(Color::Red, 1, 2);
    captures.winsChanged(Color::Red, 2, 0); // the game starts a team over that was empty
    captures.winsChanged(Color::Red, 0, 1);

    CHECK(captures.of(Color::Red) == 3);
}

TEST_CASE("a player counts from five minutes on")
{
    Roster roster;
    roster.arrive(alice, Color::Red, 0);
    roster.spawn("1", 0);

    Roster early = roster;
    early.leave("1", 299);
    CHECK(counted(early, Color::Red) == 0);

    roster.leave("1", 300);
    CHECK(counted(roster, Color::Red) == 1);
}

TEST_CASE("the time of a player who comes back is added up")
{
    Roster roster;
    roster.arrive(alice, Color::Red, 0);
    roster.spawn("1", 0);
    roster.leave("1", 200);
    roster.arrive(alice, Color::Red, 700);
    roster.spawn("1", 700);
    roster.leave("1", 800);

    CHECK(counted(roster, Color::Red) == 1);
}

TEST_CASE("a player who changed sides counts for the side they played longer on")
{
    Roster roster;
    roster.arrive(alice, Color::Red, 0);
    roster.spawn("1", 0);
    roster.leave("1", 400);
    roster.arrive(alice, Color::Green, 400);
    roster.spawn("1", 400);
    roster.leave("1", 900);

    CHECK(counted(roster, Color::Red) == 0);
    CHECK(counted(roster, Color::Green) == 1);
}

TEST_CASE("a player who never entered the field does not count")
{
    Roster roster;
    roster.arrive(alice, Color::Red, 0);
    roster.leave("1", 900);

    CHECK(counted(roster, Color::Red) == 0);
}

TEST_CASE("time a player waits to come back into the game does not count")
{
    Roster roster;
    roster.arrive(alice, Color::Red, 0);
    roster.spawn("1", 0);
    roster.die("1", 100);
    roster.leave("1", 900);

    CHECK(counted(roster, Color::Red) == 0);
}

TEST_CASE("the usual moment between two lives does count")
{
    Roster roster;
    roster.arrive(alice, Color::Red, 0);
    roster.spawn("1", 0);
    for (int t = 10; t < 300; t += 10)
    {
        roster.die("1", t);
        roster.spawn("1", t + 6);
    }
    roster.leave("1", 300);

    CHECK(counted(roster, Color::Red) == 1);
}

TEST_CASE("at the end everybody who is still there leaves")
{
    Roster roster;
    roster.arrive(alice, Color::Red, 0);
    roster.spawn("1", 0);
    roster.end(900);

    REQUIRE(counted(roster, Color::Red) == 1);
    CHECK(roster.playersOf(Color::Red)[0].callsign == "Alice");
}
