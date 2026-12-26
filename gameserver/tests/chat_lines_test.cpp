#include "third_party/doctest.h"

#include "core/chat_lines.h"

using league::chatLines;

TEST_CASE("a short sentence stays one line")
{
    CHECK(chatLines("Match saved.") == std::vector<std::string>{"Match saved."});
}

TEST_CASE("a long ban reason is split into lines of at most 127 bytes")
{
    std::string reason = "Mallory is banned:";
    for (int i = 0; i < 60; ++i)
        reason += " because";

    const std::vector<std::string> lines = chatLines(reason);

    REQUIRE(lines.size() > 3);
    std::string all;
    for (const std::string &line : lines)
    {
        CHECK(line.size() <= 127);
        CHECK(line.front() != ' ');
        all += (all.empty() ? "" : " ") + line;
    }
    CHECK(all == reason);
}

TEST_CASE("a word longer than a line is cut between two characters")
{
    std::string word;
    for (int i = 0; i < 100; ++i)
        word += "\xc3\xa4"; // ä

    const std::vector<std::string> lines = chatLines(word);

    REQUIRE(lines.size() == 2);
    CHECK(lines[0].size() == 126);
    CHECK(lines[0] + lines[1] == word);
}

TEST_CASE("line breaks in a text become new lines, empty ones are left out")
{
    CHECK(chatLines("one\n\ntwo\r\n") == std::vector<std::string>{"one", "two"});
    CHECK(chatLines("").empty());
}
