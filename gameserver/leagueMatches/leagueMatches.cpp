/*
 * Runs league matches on a BZFlag server and reports them to the league website.
 *
 * This file only connects the game with the rules in core/, which are tested without it.
 * Needs BZFlag 2.4.12 or later: before, a plugin could not send its token with a request.
 */
#include "bzfsAPI.h"
#include "plugin_config.h"

#include "core/chat_lines.h"
#include "core/league_match.h"
#include "core/map_file.h"
#include "core/outbox.h"
#include "core/team_names.h"

#include <cstdlib>
#include <fstream>
#include <memory>
#include <set>
#include <vector>

using league::Color;
using league::Kind;
using league::Seat;

namespace
{
const char *const commands[] = {"official", "offi", "fm", "cancel", "finish", "pause", "resume", "spawn", "countdown", "gameover"};
const bz_eTeamType sideTeams[] = {eRedTeam, eGreenTeam, eBlueTeam, ePurpleTeam};
const float defaultTimeLimit = 1800;
// Somebody who joins later than this into a match does not start at their base.
const double freshStartSeconds = 30;

void log(const std::string &text)
{
    bz_debugMessage(0, ("leagueMatches: " + text).c_str());
}

Color colorOf(bz_eTeamType team)
{
    switch (team)
    {
    case eRedTeam:
        return Color::Red;
    case eGreenTeam:
        return Color::Green;
    case eBlueTeam:
        return Color::Blue;
    case ePurpleTeam:
        return Color::Purple;
    default:
        return Color::None;
    }
}

struct FreeRecord
{
    void operator()(bz_BasePlayerRecord *record) const { bz_freePlayerRecord(record); }
};
typedef std::unique_ptr<bz_BasePlayerRecord, FreeRecord> PlayerRecord;

Seat seatOf(const bz_BasePlayerRecord &record)
{
    return Seat(record.playerID, colorOf(record.team), {record.bzID.c_str(), record.callsign.c_str()}, record.spawned);
}

/** "maps/hix.bzw" as "hix". */
std::string nameOfFile(const std::string &path)
{
    const std::string file = path.substr(path.find_last_of("/\\") + 1);

    return file.substr(0, file.rfind('.'));
}

/** One request to the website, from sending it to its answer. */
class Request : public bz_URLHandler_V2
{
public:
    /** What the answer is for. */
    enum Kind { Lineup, Report, Teams };

    Request(Kind kind_, int question_, const std::string &reportId_) : kind(kind_), question(question_), reportId(reportId_), isDone(false) {}

    // The server calls these in the middle of its list of requests. Acting on the answer
    // here could add a request and move that list away under its feet, so it waits for
    // the next tick.
    void URLDone(const char *, const void *data, unsigned int size, bool) override
    {
        answer.assign(static_cast<const char *>(data), size);
        isDone = true;
    }
    void URLTimeout(const char *, int) override { isDone = true; }
    void URLError(const char *, int, const char *) override { isDone = true; }

    const Kind kind;
    const int question;         ///< for a lineup, else 0
    const std::string reportId; ///< for a report, else empty
    bz_APIStringList headers;   ///< the server keeps only a pointer to them
    std::string url;
    std::string answer;
    bool isDone;
};
}

class LeagueMatches : public bz_Plugin, public bz_CustomSlashCommandHandler, public league::Game
{
public:
    LeagueMatches() : isReady(false), match(*this) {}

    const char *Name() override { return "League Matches"; }
    void Init(const char *config) override;
    void Cleanup() override;
    void Event(bz_EventData *data) override;
    bool SlashCommand(int playerID, bz_ApiString command, bz_ApiString message, bz_APIStringList *params) override;

    // league::Game
    void sayToAll(const std::string &text) override;
    void sayTo(int slot, const std::string &text) override;
    std::vector<Seat> seats() const override;
    double now() const override { return bz_getCurrentTime(); }
    std::time_t utc() const override { return std::time(nullptr); }
    double timeLimit() const override { return bz_getTimeLimit(); }
    bool isClockRunning() const override { return bz_isCountDownActive() || bz_isCountDownInProgress(); }
    void askForLineup(int question, const std::string &body) override
    {
        send(Request::Lineup, "/api/v1/matches/lineup", body, question);
    }
    void report(const std::string &id, const std::string &body, std::time_t endedAt, int maxAge) override;
    void startCountdown(int seconds) override { bz_startCountdown(seconds, bz_getTimeLimit(), BZ_SERVERPLAYER); }
    void cancelCountdown() override { bz_cancelCountdown(BZ_SERVERPLAYER); }
    void endGame() override { bz_gameOver(BZ_SERVERPLAYER, eObservers); }
    void pause(const std::string &callsign) override { bz_pauseCountdown(callsign.c_str()); }
    void resume(const std::string &callsign) override { bz_resumeCountdown(callsign.c_str()); }
    bool startRecording() override;
    bool saveRecording(const std::string &name) override;

private:
    /** @return what keeps the plugin from working, or nothing */
    std::string setUp(const std::string &configFile);
    /** @param body empty to read something, else it is sent */
    void send(Request::Kind kind, const std::string &path, const std::string &body, int question = 0, const std::string &reportId = "");
    void nameMap(const std::string &worldFile);
    void tick();
    void chooseTeam(bz_GetAutoTeamEventData_V1 &choice) const;
    void welcome(const bz_BasePlayerRecord &record);
    void startMatch(const Seat &caller, Kind kind, const bz_APIStringList &params);
    void allowToSpawn(const Seat &caller, const bz_APIStringList &params);

    bool isReady;
    std::string website;
    std::string token;
    std::string map;     ///< from the settings, as mapFile
    std::string mapFile;
    bool hasMap = false;
    league::LeagueMatch match;
    std::unique_ptr<league::Outbox> outbox; ///< none on a server that does not report
    bool hasTeamNames = true;
    league::TeamNames teamNames;
    std::vector<std::unique_ptr<Request>> requests;
    double matchStarted = 0;
    /** Slots of those who are really in. The game lists people who are still logging in as well. */
    std::set<int> joined;
};

BZ_PLUGIN(LeagueMatches)

void LeagueMatches::Init(const char *config)
{
    const std::string problem = setUp(config ? config : "");
    if (!problem.empty())
    {
        log("NOT WORKING: " + problem);
        return;
    }

    isReady = true;
    // Loaded later than the server, there are players already.
    const std::unique_ptr<bz_APIIntList> slots(bz_getPlayerIndexList());
    for (unsigned int i = 0; slots && i < slots->size(); ++i)
        joined.insert(slots->get(i));
    for (const bz_eEventType event : {bz_eGetWorldEvent, bz_eGetAutoTeamEvent, bz_ePlayerJoinEvent, bz_ePlayerPartEvent,
             bz_ePlayerSpawnEvent, bz_ePlayerDieEvent, bz_eCaptureEvent, bz_eTeamScoreChanged, bz_eGameStartEvent, bz_eGameEndEvent,
             bz_eGamePauseEvent, bz_eGameResumeEvent, bz_eTickEvent})
        Register(event);
    if (hasTeamNames)
        Register(bz_eGetPlayerMotto);
    for (const char *command : commands)
        bz_registerCustomSlashCommand(command, this);
    MaxWaitTime = 0.5f; // An idle server ticks this often, so an answer does not wait for a player to move.
    log(outbox ? "ready, matches are reported to " + website : "ready, matches are NOT reported (MATCH_REPORTS = off)");
}

std::string LeagueMatches::setUp(const std::string &configFile)
{
    PluginConfig config(configFile);
    if (configFile.empty() || config.errors)
        return "cannot read the settings. Load the plugin with -loadplugin leagueMatches,/path/to/leagueMatches.cfg";

    const auto setting = [&config](const char *name) { return config.item("leagueMatches", name); };

    const bool hasReports = setting("MATCH_REPORTS") != "off";
    // Without reports, only the team names need the website, and only an operator with a token can have them.
    const bool asksWebsite = hasReports || !setting("TOKEN_FILE").empty();
    if (asksWebsite)
    {
        website = setting("WEBSITE");
        while (!website.empty() && website.back() == '/')
            website.erase(website.size() - 1);
        if (website.compare(0, 8, "https://") != 0 && website.compare(0, 7, "http://") != 0)
            return "WEBSITE has to be the address of the league website, such as https://league.example.org";
        if (website.compare(0, 7, "http://") == 0)
            log("WARNING: WEBSITE has no https, so everybody on the way can read the token");

        std::ifstream tokenFile(setting("TOKEN_FILE").c_str());
        if (!(tokenFile >> token))
            return "TOKEN_FILE (" + setting("TOKEN_FILE") + ") cannot be read, or there is no token in it. A league admin gives you one";
    }

    if (!bz_isTimeManualStart())
        return "start the server with -timemanual. Without it, the clock runs as soon as somebody joins";
    if (bz_getGameType() != eCTFGame)
        return "league matches are capture the flag. Start the server with -c";
    if (bz_getTimeLimit() <= 0)
    {
        log("no -time given, a match takes 30 minutes");
        bz_setTimeLimit(defaultTimeLimit);
    }
    if (!bz_getPublic())
        log("WARNING: without -publictitle and -publicaddr nobody has a global login, and a match needs one");

    mapFile = setting("MAP_FILE");
    map = setting("MAP");
    hasTeamNames = asksWebsite && setting("TEAM_NAMES") != "off";
    if (!hasReports)
    {
        match.reportsNothing();
        return "";
    }

    if (setting("REPORTS").empty())
        return "REPORTS has to be a directory for reports the website has not confirmed yet";
    outbox.reset(new league::Outbox(setting("REPORTS")));
    const std::string problem = outbox->open();
    for (const std::string &file : outbox->unreadable())
        log("WARNING: " + file + " in REPORTS cannot be read and is left there");

    return problem;
}

/** Only when a map is loaded: during a match, MAP_FILE may already have the map that comes next. */
void LeagueMatches::nameMap(const std::string &worldFile)
{
    std::string name;
    if (!mapFile.empty())
    {
        name = league::mapInFile(mapFile);
        if (name.empty())
            log("WARNING: MAP_FILE (" + mapFile + ") cannot be read, or its first line has no name");
    }
    if (name.empty())
        name = map.empty() ? nameOfFile(worldFile) : map;

    match.playsOn(name);
    hasMap = true;
    log(name.empty() ? "the map has no name, so reports leave it out" : "the map is " + name);
}

void LeagueMatches::Cleanup()
{
    if (!isReady)
        return;

    if (match.isRunning())
        log("WARNING: stopped during a match");
    match.abandon();
    for (const char *command : commands)
        bz_removeCustomSlashCommand(command);
    Flush();

    for (const std::unique_ptr<Request> &request : requests)
    {
        // When this one is running, the empty one behind it goes as well: see send().
        if (!request->isDone)
            bz_removeURLJob(request->url.c_str());
    }
    requests.clear();
}

void LeagueMatches::Event(bz_EventData *data)
{
    switch (data->eventType)
    {
    case bz_eTickEvent:
        tick();
        break;
    case bz_eGetWorldEvent:
        nameMap(static_cast<bz_GetWorldEventData_V1 *>(data)->worldFile.c_str());
        break;
    case bz_eGetPlayerMotto:
    {
        // Also without a team: nobody should be able to pass a text of their own off as one.
        bz_GetPlayerMottoData_V2 &shown = *static_cast<bz_GetPlayerMottoData_V2 *>(data);
        shown.motto = shown.record ? teamNames.of(shown.record->bzID.c_str()) : "";
        break;
    }
    case bz_eGetAutoTeamEvent:
        chooseTeam(*static_cast<bz_GetAutoTeamEventData_V1 *>(data));
        break;
    case bz_ePlayerJoinEvent:
        if (const bz_BasePlayerRecord *record = static_cast<bz_PlayerJoinPartEventData_V1 *>(data)->record)
        {
            joined.insert(record->playerID);
            welcome(*record);
        }
        break;
    case bz_ePlayerPartEvent:
        if (const bz_BasePlayerRecord *record = static_cast<bz_PlayerJoinPartEventData_V1 *>(data)->record)
        {
            if (joined.erase(record->playerID) > 0)
                match.left(seatOf(*record));
        }
        break;
    case bz_ePlayerSpawnEvent:
        if (const PlayerRecord record{bz_getPlayerByIndex(static_cast<bz_PlayerSpawnEventData_V1 *>(data)->playerID)})
            match.spawned(record->bzID.c_str());
        break;
    case bz_ePlayerDieEvent:
        if (const PlayerRecord record{bz_getPlayerByIndex(static_cast<bz_PlayerDieEventData_V1 *>(data)->playerID)})
            match.died(record->bzID.c_str());
        break;
    case bz_eCaptureEvent:
        match.captured(colorOf(static_cast<bz_CTFCaptureEventData_V1 *>(data)->teamCapped));
        break;
    case bz_eTeamScoreChanged:
    {
        const bz_TeamScoreChangeEventData_V1 &change = *static_cast<bz_TeamScoreChangeEventData_V1 *>(data);
        if (change.element == bz_eWins)
            match.winsChanged(colorOf(change.team), change.lastValue, change.thisValue);
        break;
    }
    case bz_eGameStartEvent:
        match.started();
        matchStarted = now();
        break;
    case bz_eGameEndEvent:
        match.ended(static_cast<bz_GameStartEndEventData_V2 *>(data)->gameOver);
        break;
    case bz_eGamePauseEvent:
        match.paused();
        break;
    case bz_eGameResumeEvent:
        match.resumed();
        break;
    default:
        break;
    }
}

bool LeagueMatches::SlashCommand(int playerID, bz_ApiString commandName, bz_ApiString, bz_APIStringList *params)
{
    const PlayerRecord record(bz_getPlayerByIndex(playerID));
    if (!record)
        return true;

    const std::string command = commandName.c_str();
    if (!record->verified || !bz_hasPerm(playerID, "spawn"))
    {
        sayTo(playerID, "You may not use /" + command + ". It needs a global login and the right to play here.");
        return true;
    }

    const Seat caller = seatOf(*record);
    if (command == "official" || command == "offi")
        startMatch(caller, Kind::Official, *params);
    else if (command == "fm")
        startMatch(caller, Kind::Fun, *params);
    else if (command == "cancel")
        match.cancel(caller);
    else if (command == "finish")
        match.finish(caller);
    else if (command == "pause")
        match.pause(caller);
    else if (command == "resume")
        match.resume(caller);
    else if (command == "spawn")
        allowToSpawn(caller, *params);
    else if (command == "countdown")
        sayTo(playerID, "Please use /official or /fm to start a match, and /pause, /resume, or /cancel after that.");
    else if (command == "gameover")
        sayTo(playerID, "Please use /finish to end and report a match, or /cancel to throw it away.");

    return true;
}

void LeagueMatches::sayToAll(const std::string &text)
{
    for (const std::string &line : league::chatLines(text))
    {
        bz_sendTextMessage(BZ_SERVER, BZ_ALLUSERS, line.c_str());
        // The operator has to know as well: after a restart nobody is there to read it.
        log(line);
    }
}

void LeagueMatches::sayTo(int slot, const std::string &text)
{
    for (const std::string &line : league::chatLines(text))
        bz_sendTextMessage(BZ_SERVER, slot, line.c_str());
}

std::vector<Seat> LeagueMatches::seats() const
{
    std::vector<Seat> seats;
    for (const int slot : joined)
    {
        if (const PlayerRecord record{bz_getPlayerByIndex(slot)})
            seats.push_back(seatOf(*record));
    }

    return seats;
}

void LeagueMatches::report(const std::string &id, const std::string &body, std::time_t endedAt, int maxAge)
{
    // It goes out with the next tick.
    if (!outbox->add(id, body, endedAt, maxAge, now()))
        log("WARNING: the report " + id + " could not be written to REPORTS. It is lost if the server stops now: " + body);
}

bool LeagueMatches::startRecording()
{
    if (bz_startRecBuf())
        return true;

    log("WARNING: this match has no recording. Something else records already (-recbuf, or another plugin), or -recdir is wrong");

    return false;
}

bool LeagueMatches::saveRecording(const std::string &name)
{
    const bool isSaved = bz_saveRecBuf(name.c_str(), 0);
    if (!isSaved)
        log("WARNING: the recording " + name + " could not be written. Is there a directory for it (-recdir)?");
    bz_stopRecBuf();

    return isSaved;
}

void LeagueMatches::send(Request::Kind kind, const std::string &path, const std::string &body, int question, const std::string &reportId)
{
    std::unique_ptr<Request> request(new Request(kind, question, reportId));
    request->url = website + path;
    request->headers.push_back(std::string("Content-Type: application/json"));
    request->headers.push_back(std::string("Accept: application/json"));
    request->headers.push_back("Authorization: Bearer " + token);
    if (!bz_addURLJob(request->url.c_str(), request.get(), nullptr, body.c_str(), &request->headers))
        request->isDone = true;
    // When the server removes the running request, it takes the next one off its list as well,
    // and crashes when there is none. So an empty one, for nobody, stands right behind each of
    // ours: else unloading this plugin could cost another plugin its request.
    // Seen in URLFetchHandler::removeJob(), src/bzfs/bzfsAPI.cxx of BZFlag 2.4.
    bz_addURLJob("");
    requests.push_back(std::move(request));
}

void LeagueMatches::tick()
{
    // Loaded later than the server, the plugin was not there when the map was.
    if (!hasMap)
        nameMap("");

    match.watchTime();

    // Taken off the list first: what happens next can send another request.
    std::vector<std::unique_ptr<Request>> answered;
    for (auto request = requests.begin(); request != requests.end();)
    {
        if ((*request)->isDone)
        {
            answered.push_back(std::move(*request));
            request = requests.erase(request);
        }
        else
            ++request;
    }

    for (const std::unique_ptr<Request> &request : answered)
    {
        switch (request->kind)
        {
        case Request::Lineup:
            match.lineupAnswered(request->question, request->answer);
            break;
        case Request::Report:
            for (const std::string &message : outbox->answered(request->reportId, request->answer, now()))
                sayToAll(message);
            break;
        case Request::Teams:
            const std::string news = teamNames.answered(request->answer);
            if (!news.empty())
                log(news);
            break;
        }
    }

    if (outbox)
    {
        for (const std::string &message : outbox->dropExpired(utc()))
            log("WARNING: " + message);
        league::OutgoingReport report;
        if (outbox->next(now(), report))
            send(Request::Report, "/api/v1/matches", report.body, 0, report.id);
    }

    // Last, and only when nothing else is asked: matches come first.
    if (hasTeamNames && requests.empty() && teamNames.isDue(now()))
    {
        teamNames.asked(now());
        send(Request::Teams, "/api/v1/teams", "");
    }
}

void LeagueMatches::chooseTeam(bz_GetAutoTeamEventData_V1 &choice) const
{
    if (choice.team == eObservers)
        return;

    // Nobody without a BZID can be reported, so they watch while a match is on.
    const PlayerRecord record(bz_getPlayerByIndex(choice.playerID));
    if (match.isOn() && (!record || record->bzID.size() == 0))
    {
        choice.team = eObservers;
        choice.handled = true;
        return;
    }

    // A color this server does not have: the smallest side that is open.
    if (bz_getTeamPlayerLimit(choice.team) > 0)
        return;
    bz_eTeamType smallest = eNoTeam;
    for (const bz_eTeamType team : sideTeams)
    {
        if (bz_getTeamPlayerLimit(team) > 0 && (smallest == eNoTeam || bz_getTeamCount(team) < bz_getTeamCount(smallest)))
            smallest = team;
    }
    if (smallest != eNoTeam)
    {
        choice.team = smallest;
        choice.handled = true;
    }
}

void LeagueMatches::welcome(const bz_BasePlayerRecord &record)
{
    const Seat seat = seatOf(record);
    if (match.isOn() && seat.color == Color::None)
    {
        sayTo(seat.slot, seat.player.bzid.empty()
            ? "A league match is on. Without a global login you can watch it. Please do not disturb the players."
            : "A league match is on. Please do not disturb the players.");
        return;
    }

    match.arrived(seat);
    if (match.isRunning() && now() - matchStarted >= freshStartSeconds)
        bz_setPlayerSpawnAtBase(seat.slot, false);
}

void LeagueMatches::startMatch(const Seat &caller, Kind kind, const bz_APIStringList &params)
{
    int countdown = params.size() > 0 ? std::atoi(params.get(0).c_str()) : 10;
    if (countdown < 10 || countdown > 60)
    {
        sayTo(caller.slot, "The countdown can take 10 to 60 seconds. It takes 10 now.");
        countdown = 10;
    }

    match.start(caller, kind, countdown);
}

void LeagueMatches::allowToSpawn(const Seat &caller, const bz_APIStringList &params)
{
    if (!bz_hasPerm(caller.slot, "ban"))
    {
        sayTo(caller.slot, "You may not use /spawn.");
        return;
    }
    if (params.size() == 0)
    {
        sayTo(caller.slot, "/spawn <player id or callsign>");
        return;
    }

    const PlayerRecord player(bz_getPlayerBySlotOrCallsign(params.get(0).c_str()));
    if (!player)
    {
        sayTo(caller.slot, std::string("There is no player ") + params.get(0).c_str() + ".");
        return;
    }
    bz_grantPerm(player->playerID, "spawn");
    bz_sendTextMessage(BZ_SERVER, eAdministrators,
        (caller.player.callsign + " lets " + player->callsign.c_str() + " play.").c_str());
}
