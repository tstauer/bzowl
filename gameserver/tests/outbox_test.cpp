#include "third_party/doctest.h"

#include "core/outbox.h"
#include "examples.h"

#include <cstdlib>
#include <dirent.h>
#include <fstream>
#include <sys/stat.h>
#include <unistd.h>

using namespace league;

namespace
{
const std::time_t ended = 1791052203;
const int week = 604800;

std::string newDirectory()
{
    char name[] = "/tmp/outbox-XXXXXX";
    REQUIRE(mkdtemp(name) != nullptr);
    return std::string(name) + "/reports";
}

std::size_t files(const std::string &directory)
{
    std::size_t count = 0;
    if (DIR *dir = opendir(directory.c_str()))
    {
        while (const dirent *entry = readdir(dir))
            count += std::string(entry->d_name).find(".json") != std::string::npos ? 1 : 0;
        closedir(dir);
    }
    return count;
}

struct Opened
{
    explicit Opened(const std::string &directory) : outbox(directory) { REQUIRE(outbox.open().empty()); }
    Outbox outbox;
};

const std::string busy = "{\"status\":\"error\",\"code\":\"server_error\",\"message\":\"Try again later.\"}";
const std::string refused = "{\"status\":\"error\",\"code\":\"validation_failed\",\"message\":\"The request is not valid.\"}";
} // namespace

TEST_CASE("a report without an answer is still there after a restart")
{
    const std::string directory = newDirectory();
    {
        Opened before(directory);
        before.outbox.add("a", "the report", ended, week, 0);
        OutgoingReport report;
        REQUIRE(before.outbox.next(0, ended, report));
    }

    Opened after(directory);
    OutgoingReport report;
    REQUIRE(after.outbox.next(0, ended + 60, report));
    CHECK(report.id == "a");
    CHECK(report.body == "the report");
}

TEST_CASE("a report the website has stored is gone")
{
    const std::string directory = newDirectory();
    Opened opened(directory);
    opened.outbox.add("a", "the report", ended, week, 0);
    CHECK(files(directory) == 1);
    OutgoingReport report;
    REQUIRE(opened.outbox.next(0, ended, report));

    const std::vector<std::string> messages = opened.outbox.answered("a", example("report-answer.json"), 1);

    CHECK(files(directory) == 0);
    CHECK_FALSE(opened.outbox.next(99999, ended, report));
    CHECK(messages.front() == "The match is on the league website.");
}

TEST_CASE("a report is sent once at a time, and again after a while")
{
    Opened opened(newDirectory());
    opened.outbox.add("a", "the report", ended, week, 100);
    OutgoingReport report;
    REQUIRE(opened.outbox.next(100, ended, report));
    CHECK_FALSE(opened.outbox.next(5000, ended, report)); // still waiting for the answer

    CHECK(opened.outbox.answered("a", "", 5000).size() == 1);
    CHECK_FALSE(opened.outbox.next(5029, ended, report));
    REQUIRE(opened.outbox.next(5030, ended, report));

    // The players know by now. Nobody has to read it every few minutes.
    CHECK(opened.outbox.answered("a", busy, 5030).empty());
    CHECK_FALSE(opened.outbox.next(5089, ended, report));
    CHECK(opened.outbox.next(5090, ended, report));
}

TEST_CASE("the wait between two attempts never gets longer than ten minutes")
{
    Opened opened(newDirectory());
    opened.outbox.add("a", "the report", ended, week, 0);
    OutgoingReport report;
    double now = 0;
    for (int i = 0; i < 50; ++i)
    {
        REQUIRE(opened.outbox.next(now, ended, report));
        opened.outbox.answered("a", busy, now);
        now += 600;
    }
}

TEST_CASE("one report that has to wait does not hold up the others")
{
    Opened opened(newDirectory());
    opened.outbox.add("a", "first", ended, week, 0);
    opened.outbox.add("b", "second", ended, week, 0);
    OutgoingReport report;
    REQUIRE(opened.outbox.next(0, ended, report));
    opened.outbox.answered(report.id, busy, 0);

    const std::string first = report.id;
    REQUIRE(opened.outbox.next(0, ended, report));
    CHECK(report.id != first);
}

TEST_CASE("a refused report is kept for the admins, but not sent again")
{
    const std::string directory = newDirectory();
    Opened opened(directory);
    opened.outbox.add("a", "the report", ended, week, 0);
    OutgoingReport report;
    REQUIRE(opened.outbox.next(0, ended, report));

    const std::vector<std::string> messages = opened.outbox.answered("a", refused, 0);

    CHECK(messages.front() == "The league website did NOT take the match:");
    CHECK_FALSE(opened.outbox.next(99999, ended, report));
    CHECK(files(directory) == 0);
    CHECK(files(directory + "/refused") == 1);
}

TEST_CASE("with a wrong token a report waits for the operator and the next start")
{
    const std::string directory = newDirectory();
    OutgoingReport report;
    {
        Opened opened(directory);
        opened.outbox.add("a", "the report", ended, week, 0);
        REQUIRE(opened.outbox.next(0, ended, report));
        CHECK(opened.outbox.answered("a", example("unauthorized-answer.json"), 0).size() > 1);
        CHECK_FALSE(opened.outbox.next(99999, ended, report));
    }

    Opened again(directory);
    CHECK(again.outbox.next(0, ended, report));
}

TEST_CASE("a report the website would not take any more is not sent")
{
    const std::string directory = newDirectory();
    Opened opened(directory);
    opened.outbox.add("a", "the report", ended, week, 0);

    OutgoingReport report;
    CHECK_FALSE(opened.outbox.next(0, ended + week + 1, report));
    CHECK(files(directory + "/refused") == 1);
}

TEST_CASE("a broken file is left alone")
{
    const std::string directory = newDirectory();
    REQUIRE(mkdir(directory.c_str(), 0700) == 0);
    std::ofstream(directory + "/broken.json") << "{";

    Opened opened(directory);

    OutgoingReport report;
    CHECK_FALSE(opened.outbox.next(0, ended, report));
    CHECK(files(directory) == 1);
}

TEST_CASE("only the operator can read the reports")
{
    const std::string directory = newDirectory();
    Opened opened(directory);
    opened.outbox.add("a", "the report", ended, week, 0);

    struct stat info;
    REQUIRE(stat((directory + "/a.json").c_str(), &info) == 0);
    CHECK((info.st_mode & 077) == 0);
}

TEST_CASE("a place nobody can write to is noticed at the start")
{
    CHECK_FALSE(Outbox("/proc/reports").open().empty());
}

TEST_CASE("a report that cannot be written is sent all the same")
{
    const std::string directory = newDirectory();
    Opened opened(directory);
    REQUIRE(rmdir((directory + "/refused").c_str()) == 0);
    REQUIRE(rmdir(directory.c_str()) == 0);

    CHECK_FALSE(opened.outbox.add("a", "the report", ended, week, 0));

    OutgoingReport report;
    CHECK(opened.outbox.next(0, ended, report));
}
