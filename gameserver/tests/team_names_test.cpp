#include "third_party/doctest.h"

#include "core/team_names.h"
#include "examples.h"

using league::TeamNames;

TEST_CASE("a player of a league team has its name, everybody else has none")
{
    TeamNames names;
    names.answered(example("teams-answer.json"));

    CHECK(names.of("800000003") == "Maverics");
    CHECK(names.of("800000004") == "Maverics");
    CHECK(names.of("800000001").empty());
    CHECK(names.of("").empty());
}

TEST_CASE("a new list replaces the one before")
{
    TeamNames names;
    names.answered(example("teams-answer.json"));
    names.answered("{\"status\":\"ok\",\"teams\":[{\"team_id\":2,\"team_name\":\"Owls\",\"players\":[{\"bzid\":\"800000003\"}]}]}");

    CHECK(names.of("800000003") == "Owls");
    CHECK(names.of("800000004").empty());
}

TEST_CASE("without a usable answer the names stay as they were")
{
    TeamNames names;
    names.answered(example("teams-answer.json"));

    for (const std::string &answer : {std::string(), std::string("<html>"), std::string("{\"status\":\"ok\"}"),
             std::string("{\"status\":\"ok\",\"teams\":[{\"team_id\":2,\"team_name\":null,\"players\":[]}]}"),
             example("unauthorized-answer.json")})
    {
        CAPTURE(answer);
        names.answered(answer);
        CHECK(names.of("800000003") == "Maverics");
    }
}

TEST_CASE("the website is asked at the start and every five minutes, also when it does not answer")
{
    TeamNames names;
    CHECK(names.isDue(100));
    names.asked(100);
    CHECK_FALSE(names.isDue(399));
    CHECK(names.isDue(400));
}

TEST_CASE("the operator reads once whether the website lets the server in")
{
    TeamNames names;
    CHECK(names.answered(example("unauthorized-answer.json")).find("The server token is not valid.") != std::string::npos);
    CHECK(names.answered(example("unauthorized-answer.json")).empty());
    CHECK(names.answered("").find("did not answer") != std::string::npos);
    CHECK(names.answered("").empty());
    CHECK(names.answered(example("teams-answer.json")).find("answers") != std::string::npos);
    CHECK(names.answered(example("teams-answer.json")).empty());
}

TEST_CASE("a name longer than the game can show is not cut inside a character")
{
    std::string longName;
    for (int i = 0; i < 50; ++i)
        longName += "\xF0\x9F\xA6\x89"; // an owl, 4 bytes
    TeamNames names;
    names.answered("{\"status\":\"ok\",\"teams\":[{\"team_id\":2,\"team_name\":\"" + longName + "\",\"players\":[{\"bzid\":\"1\"}]}]}");

    CHECK(names.of("1").size() == 124);
}
