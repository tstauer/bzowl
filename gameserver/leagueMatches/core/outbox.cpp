#include "core/outbox.h"

#include "core/wire.h"
#include "third_party/json.hpp"

#include <algorithm>
#include <cerrno>
#include <cstdio>
#include <cstring>
#include <dirent.h>
#include <fcntl.h>
#include <fstream>
#include <sstream>
#include <sys/stat.h>
#include <unistd.h>

namespace league
{
namespace
{
const std::string extension = ".json";
const double longestWait = 600;

/** Seconds before the next attempt: 30, 60, 120, 240, 480, then 600. */
double waitAfter(int attempts)
{
    return attempts > 5 ? longestWait : std::min(longestWait, 30.0 * (1 << (attempts - 1)));
}

/** Complete or not at all: the server can stop at any moment. */
bool writeFile(const std::string &path, const std::string &content)
{
    const std::string draft = path + ".tmp";
    const int file = ::open(draft.c_str(), O_WRONLY | O_CREAT | O_TRUNC, 0600);
    if (file < 0)
        return false;

    std::size_t written = 0;
    while (written < content.size())
    {
        const ssize_t count = ::write(file, content.data() + written, content.size() - written);
        if (count <= 0)
            break;
        written += static_cast<std::size_t>(count);
    }
    const bool isOnDisk = written == content.size() && ::fsync(file) == 0;

    if (::close(file) == 0 && isOnDisk && std::rename(draft.c_str(), path.c_str()) == 0)
        return true;
    ::unlink(draft.c_str());

    return false;
}

bool makeDirectory(const std::string &path)
{
    struct stat info;

    return ::mkdir(path.c_str(), 0700) == 0 || (errno == EEXIST && ::stat(path.c_str(), &info) == 0 && S_ISDIR(info.st_mode));
}
}

Outbox::Outbox(const std::string &directory_) : directory(directory_) {}

std::string Outbox::open()
{
    if (!makeDirectory(directory) || !makeDirectory(directory + "/refused") || ::access(directory.c_str(), W_OK) != 0)
        return "Cannot store reports in " + directory + ": " + std::strerror(errno);

    DIR *files = ::opendir(directory.c_str());
    if (!files)
        return "Cannot read the reports in " + directory + ": " + std::strerror(errno);

    while (const dirent *file = ::readdir(files))
    {
        const std::string name = file->d_name;
        if (name.size() <= extension.size() || name.compare(name.size() - extension.size(), extension.size(), extension) != 0)
            continue;

        std::stringstream content;
        content << std::ifstream((directory + "/" + name).c_str()).rdbuf();
        const nlohmann::json stored = nlohmann::json::parse(content.str(), nullptr, false);
        try
        {
            Entry entry;
            entry.body = stored.at("report").get<std::string>();
            entry.endedAt = stored.at("ended_at").get<std::time_t>();
            entry.maxAge = stored.at("max_age_seconds").get<int>();
            entry.isStored = true;
            entries[name.substr(0, name.size() - extension.size())] = entry;
        }
        catch (const nlohmann::json::exception &)
        {
            // Not one of ours, or damaged. A person may still read it.
            damaged.push_back(name);
        }
    }
    ::closedir(files);

    return "";
}

bool Outbox::add(const std::string &id, const std::string &body, std::time_t endedAt, int maxAge, double now)
{
    Entry entry;
    entry.body = body;
    entry.endedAt = endedAt;
    entry.maxAge = maxAge;
    entry.dueAt = now;
    const bool isStored = store(entry, path(id));
    entries[id] = entry;

    return isStored;
}

std::vector<std::string> Outbox::dropExpired(std::time_t utc)
{
    std::vector<std::string> messages;
    for (auto entry = entries.begin(); entry != entries.end();)
    {
        const auto current = entry++;
        if (current->second.isWaiting || utc - current->second.endedAt <= current->second.maxAge)
            continue;

        messages.push_back("A match could not be reported in time. The website does not take it any more: " + refusedPath(current->first));
        refuse(current->first);
    }

    return messages;
}

bool Outbox::next(double now, OutgoingReport &report)
{
    for (const auto &entry : entries)
    {
        if (entry.second.isWaiting)
            return false;
    }

    for (auto &entry : entries)
    {
        if (entry.second.dueAt > now)
            continue;

        // The disk was full, for example, and may not be any more.
        if (!entry.second.isStored)
            store(entry.second, path(entry.first));
        entry.second.isWaiting = true;
        ++entry.second.attempts;
        report.id = entry.first;
        report.body = entry.second.body;

        return true;
    }

    return false;
}

std::vector<std::string> Outbox::answered(const std::string &id, const std::string &body, double now)
{
    const auto found = entries.find(id);
    if (found == entries.end())
        return {};

    const ReportAnswer answer = readReportAnswer(body);
    std::vector<std::string> messages;
    switch (answer.result)
    {
    case ReportAnswer::Stored:
        std::remove(path(id).c_str());
        entries.erase(found);
        // The website lets this server in, so whatever kept other reports back is fixed.
        for (auto &entry : entries)
        {
            if (entry.second.needsOperator)
            {
                entry.second.needsOperator = false;
                entry.second.dueAt = now;
            }
        }
        messages.push_back("The match is on the league website.");
        break;
    case ReportAnswer::TryAgain:
        found->second.isWaiting = false;
        found->second.dueAt = now + waitAfter(found->second.attempts);
        if (found->second.attempts > 1)
            return {};

        return {"The league website cannot take the match right now. The game server keeps it and tries again."};
    case ReportAnswer::WrongSettings:
        // Sent again all the same: it may be the website where somebody fixes it.
        found->second.isWaiting = false;
        found->second.dueAt = now + longestWait;
        if (found->second.needsOperator)
            return {};

        found->second.needsOperator = true;
        messages.push_back("The league website does not let this game server in. The match is kept until its operator has fixed that:");
        break;
    case ReportAnswer::Refused:
        refuse(id);
        messages.push_back("The league website did NOT take the match:");
        break;
    }
    messages.insert(messages.end(), answer.messages.begin(), answer.messages.end());

    return messages;
}

bool Outbox::store(Entry &entry, const std::string &path)
{
    entry.isStored = writeFile(path,
        nlohmann::json({{"report", entry.body}, {"ended_at", entry.endedAt}, {"max_age_seconds", entry.maxAge}}).dump());

    return entry.isStored;
}

std::string Outbox::path(const std::string &id) const
{
    return directory + "/" + id + extension;
}

std::string Outbox::refusedPath(const std::string &id) const
{
    return directory + "/refused/" + id + extension;
}

void Outbox::refuse(const std::string id)
{
    const std::string to = refusedPath(id);
    if (std::rename(path(id).c_str(), to.c_str()) != 0)
        store(entries[id], to);
    entries.erase(id);
}
}
