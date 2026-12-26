#include "core/chat_lines.h"

#include <sstream>

namespace league
{
namespace
{
// MessageLen in include/global.h of the game, without its closing zero.
const std::size_t maxBytes = 127;

/** How many bytes to take from the start of a word without cutting a character in UTF-8. */
std::size_t cut(const std::string &word)
{
    std::size_t length = maxBytes;
    // Bytes after the first one of a character look like 10xxxxxx.
    while (length > 0 && (static_cast<unsigned char>(word[length]) & 0xC0) == 0x80)
        --length;

    return length > 0 ? length : maxBytes;
}
}

std::vector<std::string> chatLines(const std::string &text)
{
    std::vector<std::string> lines;
    std::istringstream paragraphs(text);
    std::string paragraph;
    while (std::getline(paragraphs, paragraph))
    {
        std::istringstream words(paragraph);
        std::string line, word;
        while (words >> word)
        {
            if (!line.empty() && line.size() + 1 + word.size() > maxBytes)
            {
                lines.push_back(line);
                line.clear();
            }
            line += (line.empty() ? "" : " ") + word;
            while (line.size() > maxBytes)
            {
                const std::size_t length = cut(line);
                lines.push_back(line.substr(0, length));
                line.erase(0, length);
            }
        }
        if (!line.empty())
            lines.push_back(line);
    }

    return lines;
}
}
