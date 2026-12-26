#include "third_party/doctest.h"

#include "core/wire.h"
#include "examples.h"
#include "third_party/json.hpp"

using namespace league;
using nlohmann::json;

namespace
{
std::vector<Side> twoSides()
{
    Side red(Color::Red);
    red.players = {{"800000001", "Alice"}, {"800000002", "Anna"}};
    Side green(Color::Green);
    green.players = {{"800000003", "Bob"}, {"800000004", "Ben"}};
    return {red, green};
}

Report exampleReport()
{
    Report report;
    report.id = "6f1c0c1e-2a4b-4c8d-9e0f-1a2b3c4d5e6f";
    report.kind = Kind::Official;
    report.startedAt = 1791050403; // 2026-10-03 18:00:03 UTC
    report.durationSeconds = 1800;
    report.map = "hix";
    report.recording = "20261003-1800-official.rec";
    report.sides = twoSides();
    report.sides[0].team = Team(12, "Test Reds");
    report.sides[0].score = 3;
    report.sides[1].team = Team(7, "Maverics");
    report.sides[1].score = 1;
    return report;
}
} // namespace

TEST_CASE("a lineup is written like the example of the website")
{
    CHECK(json::parse(writeLineup(Kind::Official, twoSides())) == json::parse(example("lineup-request.json")));
}

TEST_CASE("a report is written like the example of the website")
{
    CHECK(json::parse(writeReport(exampleReport())) == json::parse(example("report-request.json")));
}

TEST_CASE("a side without a league team is sent as null")
{
    Report report = exampleReport();
    report.sides[0].team = Team();

    CHECK(json::parse(writeReport(report))["teams"][0]["team_id"].is_null());
}

TEST_CASE("map and recording are left out when there is none")
{
    Report report = exampleReport();
    report.map.clear();
    report.recording.clear();

    const json written = json::parse(writeReport(report));

    CHECK(written.count("map") == 0);
    CHECK(written.count("recording") == 0);
}

TEST_CASE("a name that is no valid text does not stop a report")
{
    Report report = exampleReport();
    report.map = "h\xff\xfeix";

    CHECK(json::parse(writeReport(report))["map"].is_string());
}

TEST_CASE("the answer to a lineup names the teams and the rules")
{
    const LineupAnswer answer = readLineupAnswer(example("lineup-answer.json"), 2);

    REQUIRE(answer.result == LineupAnswer::Accepted);
    CHECK_FALSE(answer.teams[0].isLeagueTeam);
    CHECK(answer.teams[1].isLeagueTeam);
    CHECK(answer.teams[1].id == 7);
    CHECK(answer.teams[1].name == "Maverics");
    CHECK(answer.minDurationSeconds == 900);
    CHECK(answer.maxReportAgeSeconds == 604800);
}

TEST_CASE("a refused lineup says why, player by player")
{
    const LineupAnswer answer = readLineupAnswer(example("lineup-rejected-answer.json"), 2);

    CHECK(answer.result == LineupAnswer::Refused);
    CHECK(answer.reasons == std::vector<std::string>{"Mallory has no account on the league website."});
}

TEST_CASE("a refusal without single problems gives its message")
{
    const LineupAnswer answer = readLineupAnswer(example("unauthorized-answer.json"), 2);

    CHECK(answer.result == LineupAnswer::Refused);
    CHECK(answer.reasons == std::vector<std::string>{"The server token is not valid."});
}

TEST_CASE("an answer that is not JSON counts as no answer")
{
    for (const std::string body : {"", "<html><body>502 Bad Gateway</body></html>", "{", "[]", "null", "{\"status\":\"ok\"}", "{\"status\":7}"})
    {
        CAPTURE(body);
        CHECK(readLineupAnswer(body, 2).result == LineupAnswer::NoAnswer);
        CHECK(readReportAnswer(body).result == ReportAnswer::TryAgain);
    }
}

TEST_CASE("an answer about another number of teams counts as no answer")
{
    CHECK(readLineupAnswer(example("lineup-answer.json"), 3).result == LineupAnswer::NoAnswer);
}

TEST_CASE("the answer to a report has the result and the ratings")
{
    const ReportAnswer answer = readReportAnswer(example("report-answer.json"));

    REQUIRE(answer.result == ReportAnswer::Stored);
    CHECK(answer.messages == std::vector<std::string>{
        "Test Reds: rating 1212 (+12)",
        "Maverics: rating 1198 (-12)",
        "Mallory has no account on the league website and was not recorded.",
        "https://league.example/matches/4711/show",
    });
}

TEST_CASE("a match without ratings has nothing to say about them")
{
    json body = json::parse(example("report-answer.json"));
    body["teams"][0]["old_rating"] = body["teams"][0]["new_rating"] = nullptr;
    body["teams"][1]["old_rating"] = body["teams"][1]["new_rating"] = nullptr;
    body["warnings"] = json::array();

    CHECK(readReportAnswer(body.dump()).messages.size() == 1);
}

TEST_CASE("the code of an error decides what happens to a report")
{
    const auto result = [](const std::string &code) {
        return readReportAnswer("{\"status\":\"error\",\"code\":\"" + code + "\",\"message\":\"Because.\"}").result;
    };

    CHECK(result("server_error") == ReportAnswer::TryAgain);
    CHECK(result("report_in_progress") == ReportAnswer::TryAgain);
    // The report is fine, the settings of the server are not: it waits for the operator.
    CHECK(result("unauthorized") == ReportAnswer::WrongSettings);
    CHECK(result("forbidden") == ReportAnswer::WrongSettings);
    CHECK(result("not_found") == ReportAnswer::WrongSettings);
    CHECK(result("validation_failed") == ReportAnswer::Refused);
    CHECK(result("report_conflict") == ReportAnswer::Refused);
    CHECK(result("match_deleted") == ReportAnswer::Refused);
    CHECK(result("a_code_of_a_later_version") == ReportAnswer::Refused);
}

TEST_CASE("a league without a limit for the age of a report gets every report")
{
    const LineupAnswer answer = readLineupAnswer("{\"status\":\"ok\",\"teams\":[],\"rules\":"
        "{\"min_duration_seconds\":900,\"max_report_age_seconds\":99999999999}}", 0);

    CHECK(answer.maxReportAgeSeconds == 2147483647);
}
