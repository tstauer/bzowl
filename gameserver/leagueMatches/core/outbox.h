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

    /**
     * @param maxAge how many seconds after the end of a match the website takes its report
     * @param now    seconds of any clock that never jumps
     * @return false when the file could not be written. The report is sent all the same.
     */
    bool add(const std::string &id, const std::string &body, std::time_t endedAt, int maxAge, double now);

    /** The next report to send, if one is due. It is not due again before it was answered. */
    bool next(double now, std::time_t utc, OutgoingReport &report);

    /**
     * @param body the answer, or nothing when none came
     * @return what the players should know
     */
    std::vector<std::string> answered(const std::string &id, const std::string &body, double now);

private:
    struct Entry
    {
        Entry() : endedAt(0), maxAge(0), dueAt(0), attempts(0), isWaiting(false) {}

        std::string body;
        std::time_t endedAt;
        int maxAge;
        double dueAt;
        int attempts;
        bool isWaiting; ///< for an answer, or for the operator
    };

    std::string path(const std::string &id) const;
    void refuse(const std::string &id);

    std::string directory;
    std::map<std::string, Entry> entries; ///< by the id of the report
};
}
