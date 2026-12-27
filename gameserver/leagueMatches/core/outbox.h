#pragma once

#include <ctime>
#include <map>
#include <string>
#include <vector>

namespace league
{
struct OutgoingReport
{
    std::string id;
    std::string body;
};

/**
 * Reports the website has not confirmed yet, as files in one directory. A report must not
 * get lost because the website or the game server is down for a while.
 *
 * Reports the website refuses move to the directory "refused" below it, for the admins.
 */
class Outbox
{
public:
    explicit Outbox(const std::string &directory);

    /** Reads what an earlier run left. Returns the problem when nothing can be stored here, else nothing. */
    std::string open();
    /** The files open() could not make sense of. They stay where they are. */
    const std::vector<std::string> &unreadable() const { return damaged; }

    /**
     * @param maxAge how many seconds after the end of a match the website takes its report
     * @param now    seconds of any clock that never jumps
     * @return false when the file could not be written. The report is sent all the same.
     */
    bool add(const std::string &id, const std::string &body, std::time_t endedAt, int maxAge, double now);

    /** Gives up the reports the website would not take any more. Returns what the operator should know. */
    std::vector<std::string> dropExpired(std::time_t utc);

    /**
     * The next report to send, if one is due. One at a time: the game server sends its requests
     * one by one, and players who want to start a match would wait behind all of them.
     */
    bool next(double now, OutgoingReport &report);

    /**
     * @param body the answer, or nothing when none came
     * @return what the players should know
     */
    std::vector<std::string> answered(const std::string &id, const std::string &body, double now);

private:
    struct Entry
    {
        Entry() : endedAt(0), maxAge(0), dueAt(0), attempts(0), isWaiting(false), needsOperator(false), isStored(false) {}

        std::string body;
        std::time_t endedAt;
        int maxAge;
        double dueAt;
        int attempts;
        bool isWaiting;     ///< for an answer
        bool needsOperator; ///< the website did not let this server in, and the players know
        bool isStored;      ///< as a file
    };

    static bool store(Entry &entry, const std::string &path);
    std::string path(const std::string &id) const;
    std::string refusedPath(const std::string &id) const;
    void refuse(const std::string id); // a copy: the original goes with its entry

    std::string directory;
    std::vector<std::string> damaged;
    std::map<std::string, Entry> entries; ///< by the id of the report
};
}
