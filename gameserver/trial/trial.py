"""Plays league matches on a real game server and checks what the players read.

Every scenario runs in a container of its own (run.sh). The clock of the game server runs
20 times as fast, so a match of 15 minutes takes 45 seconds."""
import os
import pathlib
import socket
import subprocess
import sys
import time

from player import GREEN, OBSERVER, OWN_TEXT, RED, Player

SPEED = 20
HERE = pathlib.Path(__file__).parent
WORK = pathlib.Path('/tmp/trial')


class Server:
    def __init__(self, *arguments, website='http://web', token=None, game=('-c', '-timemanual'), settings=''):
        (WORK / 'recordings').mkdir(parents=True, exist_ok=True)
        (WORK / 'token').write_text(os.environ['TOKEN'] if token is None else token)
        league = f'WEBSITE = {website}\nTOKEN_FILE = {WORK}/token\nREPORTS = {WORK}/reports\n' if website else ''
        (WORK / 'plugin.cfg').write_text(f'[leagueMatches]\n{league}{settings}\n')
        self.log = open(WORK / 'server.log', 'w+')
        self.process = subprocess.Popen(
            ['bzfs', *game, '-mp', '0,4,4,0,0,8', '-j', '-time', '900', '-p', '5154', '-publictitle', 'trial',
             '-publicaddr', '127.0.0.1:5154', '-publiclist', 'http://127.0.0.1:8001/', '-recdir', str(WORK / 'recordings'),
             '-world', str(HERE / 'small.bzw'), '-set', '_tankSpeed', '100', '-noMasterBanlist',
             '-loadplugin', f'leagueMatches,{WORK}/plugin.cfg', *arguments],
            stdout=self.log, stderr=subprocess.STDOUT,
            env={**os.environ, 'LD_PRELOAD': '/usr/local/lib/fast_clock.so', 'SPEED': str(SPEED), 'OFFSET': '-1700'})

    def text(self):
        return (WORK / 'server.log').read_text(errors='replace')

    def wait_for(self, text, seconds=10):
        end = time.time() + seconds
        while time.time() < end:
            if text in self.text():
                return
            assert self.process.poll() is None, 'the server has stopped:\n' + self.text()[-3000:]
            time.sleep(.1)
        raise AssertionError(f'the log never said "{text}":\n' + self.text()[-3000:])

    def stop(self):
        self.process.terminate()
        code = self.process.wait(20)
        assert code in (0, -15), f'the server crashed ({code}):\n' + self.text()[-3000:]


def reports():
    return list((WORK / 'reports').glob('*.json'))


def minutes(count):
    time.sleep(count * 60 / SPEED)


def join():
    return [Player('Alice', RED, '800000001'), Player('Erin', RED, '800000002'),
            Player('Bob', GREEN, '800000003'), Player('Dave', GREEN, '800000004')]


def kick_off(players, command, website_answers=True):
    """Starts a match. The plugin waits 15 seconds for the website, and the fast clock makes less than
    one of it. A busy computer needs longer now and then, so the players ask again."""
    caller = players[0]
    for _ in range(5):
        caller.chat.clear()
        caller.say(command)
        end = time.time() + 20
        while not (caller.has_read(' against ') or caller.has_read('no official match can start')) and time.time() < end:
            time.sleep(.05)
        if not website_answers or not caller.has_read('does not answer'):
            break
        if caller.has_read(' against '):
            caller.say('/cancel')
            caller.wait_for('It is not reported.')
        time.sleep(1)
    caller.wait_for('The match has started')
    for player in players:
        player.alive = False
        player.spawn()


def website_down():
    subprocess.run(['cp', '/etc/hosts', '/tmp/hosts'], check=True)
    with open('/etc/hosts', 'a') as hosts:
        hosts.write('127.0.0.1 web\n')


def website_up():
    pathlib.Path('/etc/hosts').write_text(pathlib.Path('/tmp/hosts').read_text())


def settings():
    """What is missing is said in the log, and the server runs on without the plugin."""
    for problem, arguments in {
        'start the server with -timemanual': {'game': ('-c',)},
        'TOKEN_FILE': {'token': ''},
        'league matches are capture the flag': {'game': ('-timemanual',)},
        'WEBSITE has to be the address': {'website': 'league.example.org'},
        'WEBSITE has to': {'website': None},
        'TOKEN_FILE (/no/such/file)': {'website': None, 'settings': 'WEBSITE = http://web\nTOKEN_FILE = /no/such/file\nMATCH_REPORTS = off'},
    }.items():
        server = Server(**arguments)
        server.wait_for('NOT WORKING: ' + problem)
        time.sleep(.5)
        assert server.process.poll() is None
        server.stop()


def whole_match():
    """An official match from the command to the match list."""
    WORK.mkdir(parents=True, exist_ok=True)
    (WORK / 'map').write_text('hix.conf\n')
    server = Server(settings=f'MAP_FILE = {WORK}/map')
    server.wait_for('leagueMatches: the map is hix\n')
    server.wait_for('leagueMatches: the league website answers')
    (WORK / 'map').write_text('next.conf\n')
    alice, erin, bob, dave = players = join()

    guest = Player('Guest', RED)
    time.sleep(.5)
    assert guest.texts == {'Alice': 'Trial Reds', 'Erin': 'Trial Reds', 'Bob': 'Trial Greens', 'Dave': 'Trial Greens', 'Guest': ''}, guest.texts
    guest.say('/official')
    guest.wait_for('You may not use /official')
    alice.say('/official')
    alice.wait_for('A league match needs a global login')
    guest.leave()
    time.sleep(.5)
    alice.say('/countdown')
    alice.wait_for('Please use /official or /fm')

    kick_off(players, '/official')
    bob.wait_for('Official match: Trial Reds (red) against Trial Greens (green).')

    guest = Player('Guest', RED)
    guest.wait_for('Without a global login you can watch it')
    assert guest.team == OBSERVER, guest.team

    late = Player('Mallory', GREEN, '800000009')
    alice.capture(1, RED)
    time.sleep(1)
    for player in (bob, dave):
        player.spawn()
    late.spawn()
    alice.say('/finish')
    alice.wait_for('A match counts from 15:00 minutes on')

    bob.say('/pause')
    bob.wait_for('paused')
    minutes(5)
    bob.say('/resume')
    bob.wait_for('Countdown resumed')

    bob.wait_for('The match is over: Trial Reds 1, Trial Greens 0.', 80)
    bob.wait_for('The match is on the league website.')
    bob.wait_for('Trial Reds: rating 12')
    bob.wait_for('Mallory has no account on the league website')
    assert reports() == []
    recordings = [file.name for file in (WORK / 'recordings').iterdir()]
    assert len(recordings) == 1 and recordings[0].endswith('-official-Trial_Reds-vs-Trial_Greens.rec'), recordings

    late.leave()
    time.sleep(.5)
    kick_off(players, '/fm')
    alice.say('/cancel')
    bob.wait_for('Fun match cancelled by Alice. It is not reported.')
    server.stop()


def outage():
    """The website goes away during a match. The report survives that and a restart of the server."""
    server = Server()
    server.wait_for('leagueMatches: ready')
    players = join()
    kick_off(players, '/fm')
    website_down()
    players[2].wait_for('The match is over: Trial Reds 0, Trial Greens 0.', 80)
    players[2].wait_for('The game server keeps it and tries again.', 30)
    assert len(reports()) == 1
    for player in players:
        player.leave()
    server.stop()
    assert len(reports()) == 1

    website_up()
    server = Server()
    server.wait_for('The match is on the league website.', 20)
    assert reports() == []
    server.stop()


def unchecked():
    """The website is down at the start. A fun match is played all the same, and reported once it is back."""
    website_down()
    server = Server()
    server.wait_for('leagueMatches: ready')
    players = join()
    players[0].say('/official')
    players[2].wait_for('so no official match can start')
    kick_off(players, '/fm', website_answers=False)
    players[2].wait_for('The fun match starts anyway and is reported later.')
    players[2].wait_for('Fun match: Red against Green.')
    website_up()
    players[2].wait_for('The match is over: Red 0, Green 0.', 80)
    players[2].wait_for('The match is on the league website.', 30)
    assert reports() == []
    server.stop()


def names_off():
    """An operator can switch the team names off. Players keep the text they chose themselves."""
    server = Server(token='x', settings='TEAM_NAMES = off\nMAP_FILE = /no/such/file')
    server.wait_for('leagueMatches: ready')
    server.wait_for('WARNING: MAP_FILE (/no/such/file) cannot be read')
    server.wait_for('leagueMatches: the map is small\n')
    alice = Player('Alice', RED, '800000001')
    time.sleep(1)
    assert alice.texts == {'Alice': OWN_TEXT}, alice.texts
    assert 'team names' not in server.text()
    server.stop()


def practice():
    """A server that reports nothing needs no website and no token. Players read that a match does not count."""
    server = Server('-time', '120', website=None, token='', settings='MATCH_REPORTS = off')
    server.wait_for('leagueMatches: ready, matches are NOT reported')
    alice, erin, bob, dave = players = join()
    kick_off(players, '/official')
    bob.wait_for('Practice only: this server does not report matches. This official match does not count.')
    assert alice.texts['Alice'] == OWN_TEXT, alice.texts
    alice.capture(1, RED)
    bob.wait_for('The match is over: Red 1, Green 0. It was for practice and is not reported.', 30)
    assert not (WORK / 'reports').exists()
    assert len(list((WORK / 'recordings').iterdir())) == 1
    server.stop()


def score_limit():
    """The game stops at a score limit and tells nobody. The match still ends in time and is reported."""
    server = Server('-mts', '1')
    server.wait_for('leagueMatches: ready')
    alice, _, bob, _ = players = join()
    kick_off(players, '/fm')
    alice.capture(1, RED)
    bob.wait_for('The match is over: Trial Reds 1, Trial Greens 0.', 80)
    bob.wait_for('The match is on the league website.')
    server.stop()


def stopped():
    """The server stops during a match that is long enough to count. The next start reports it."""
    server = Server('-time', '1800')
    server.wait_for('leagueMatches: ready')
    alice, *_ = players = join()
    kick_off(players, '/fm')
    alice.capture(1, RED)
    time.sleep(1)
    for player in players[2:]:
        player.spawn()  # until then, the captured side counts as dead
    minutes(16)
    server.stop()
    assert len(reports()) == 1, server.text()[-2000:]
    assert len(list((WORK / 'recordings').iterdir())) == 1

    server = Server()
    server.wait_for('The match is on the league website.', 20)
    assert reports() == []
    server.stop()


def wrong_token():
    """Without access no match starts, and everybody reads why."""
    server = Server(token='0' * 64)
    server.wait_for('leagueMatches: ready')
    server.wait_for('WARNING: no new team names. The server token is not valid.')
    players = join()
    players[0].say('/official')
    players[2].wait_for('The match does not start:')
    players[2].wait_for('The server token is not valid.')
    assert '0' * 64 not in server.text(), 'the token is in the log'
    server.stop()


def silence():
    """The website takes requests and never answers. The players do not wait for long, and the plugin can go."""
    listener = socket.create_server(('127.0.0.1', 8002))
    server = Server('-passwd', 'trial', website='http://127.0.0.1:8002')
    server.wait_for('leagueMatches: ready')
    players = join()
    players[0].say('/official')
    players[2].wait_for('so no official match can start')

    players[0].say('/password trial')
    players[0].wait_for('administrator')
    players[0].say('/fm')
    time.sleep(.5)
    players[0].say('/unloadplugin leagueMatches')
    players[0].wait_for('unloaded.', 5)
    time.sleep(1)
    players[0].say('Still here?')
    players[2].wait_for('Still here?')
    server.stop()
    listener.close()


if __name__ == '__main__':
    subprocess.Popen([sys.executable, str(HERE / 'login_server.py')])
    time.sleep(.5)
    scenario = globals()[sys.argv[1]]
    started = time.time()
    scenario()
    print(f'ok  {sys.argv[1]} ({time.time() - started:.0f} s): {scenario.__doc__.splitlines()[0]}')
