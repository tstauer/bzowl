<?php

declare(strict_types=1);

namespace App\Integration\BZFlag;

// Bzfutils.php
// based on bzfquery.php
// based on bzflist.php
//
// original by D. John <g33k@despammed.com>
// php native code by Tim Riker <Tim@Rikers.org>
// updated by blast007 <blast007@users.sourceforge.net>
//
// Copyright (c) 1993-2026 Tim Riker
//
// This package is free software; you can redistribute it and/or
// modify it under the terms of the GNU Lesser General Public License
// Version 2.1 as published by the Free Software Foundation.
//
// THIS PACKAGE IS PROVIDED ``AS IS'' AND WITHOUT ANY EXPRESS OR
// IMPLIED WARRANTIES, INCLUDING, WITHOUT LIMITATION, THE IMPLIED
// WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE.
//
// This is a simple script that reports current public servers
// and creates links to server stats.


////////////////////////////////////
//  THIS IS THE FUNCTION YOU RUN  //
/////////////////////////////////////////////////////////
//
//  Run this function like this:
//    $utils = new Bzfutils();
//    $data = $utils->query('someserver.com', 5154);
//  where 'someserver.com' is the server address and 5154 is the server port.
//  This will return an array that contains a list of server settings, players,
//  player scores, and team scores.

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class Bzfutils
{
    private const int BZFLAG_STANDARD_PORT = 5154;

    private const string BZFLAG_PROTOCOL_KIND = 'tcp';

    private const int MSG_QUERY_GAME = 0x7167;         // 'qg'
    private const int MSG_QUERY_PLAYERS = 0x7170;      // 'qp'
    private const int MSG_TEAM_UPDATE = 0x7475;        // 'tu'
    private const int MSG_ADD_PLAYER = 0x6170;         // 'ap'

    private LoggerInterface|NullLogger|null $logger;

    public function __construct(?LoggerInterface $logger = null)
    {
        if (!$logger) {
            $logger = new NullLogger();
        }

        $this->logger = $logger;
    }

    public function query(string $host, ?int $port): array
    {
        $server = [];
        $server['host'] = $host;
        $server['port'] = $port ?? null;

        $protocol = self::BZFLAG_PROTOCOL_KIND;
        $get_prot = getprotobyname($protocol);
        // if protocol not found
        if ($get_prot === -1 || $get_prot === false) {
            $server['error'] = 'Invalid Protocol';

            return $server;
        }

        if (is_null($server['port'])) {
            $server['port'] = self::BZFLAG_STANDARD_PORT;
        } elseif (!ctype_digit($server['port'])) {
            $server['port'] = getservbyname($server['port'], $protocol);
        }
        $server['ip'] = gethostbyname($server['host']);

        $fp = @stream_socket_client("{$protocol}://{$server['host']}:{$server['port']}", $errno, $errstr, 5);
        if (!$fp) {
            $server['error'] = $errstr;

            return $server;
        }

        fwrite($fp, "BZFLAG\r\n\r\n");

        $buffer = fread($fp, 9);
        if (strlen($buffer) !== 9) {
            $server['error'] = "not a bzflag server";
            fclose($fp);

            return $server;
        }

        $header = unpack("a4magic/a4protocol/Cid", $buffer);
        if ($header === false) {
            $server['error'] = "not a bzflag server";
            fclose($fp);

            return $server;
        }
        $server += $header;

        if ($server['magic'] !== 'BZFS') {
            $server['error'] = "not a bzflag server";
            fclose($fp);

            return $server;
        }

        if ($server['protocol'] !== '0221') {
            $server['error'] = "incompatible version";
            fclose($fp);

            return $server;
        }

        # MsgQueryGame + MsgQueryPlayers
        $request = pack("n2", 0, self::MSG_QUERY_GAME);
        $request .= pack("n2", 0, self::MSG_QUERY_PLAYERS);
        fwrite($fp, $request);

        $loop = 0;
        $have = [
            'QueryGame' => false,
            'QueryPlayers' => false,
            'TeamUpdate' => false,
            'AllAddPlayer' => false,
        ];

        while (in_array(false, $have, true) && $loop < 64) {
            $packet = $this->readPacket($fp);
            if ($packet === false) {
                break;
            }

            $this->logger->debug("Packet", [
                'Length' => $packet['len'],
                'Code' => $packet['code'].' ('.dechex($packet['code']).') ['.chr(
                        hexdec(substr(dechex($packet['code']), 0, 2))
                    ).chr(hexdec(substr(dechex($packet['code']), 2, 2))).']',
                'Data' => $packet['data'],
            ]);

            switch ($packet['code']) {
                case self::MSG_QUERY_GAME:
                    $server += unpack(
                        "ngameStyle/ngameOptions/nmaxPlayers/nmaxShots/nrogueSize/nredSize/ngreenSize/nblueSize/npurpleSize/nobserverSize/nrogueMax/nredMax/ngreenMax/nblueMax/npurpleMax/nobserverMax/nshakeWins/nshakeTimeout/nmaxPlayerScore/nmaxTeamScore/nmaxTime/ntimeElapsed",
                        $packet['data']
                    );
                    $have['QueryGame'] = true;
                    break;
                case self::MSG_QUERY_PLAYERS:
                    $server += unpack("nnumTotalTeams/nnumPlayers", $packet['data']);
                    unset($server['numTotalTeams']);
                    $have['QueryPlayers'] = true;
                    if ($server['numPlayers'] === 0) {
                        $have['AllAddPlayer'] = true;
                    }
                    break;
                case self::MSG_TEAM_UPDATE:
                    $server += unpack("CnumTeams", $packet['data']);
                    $packet['data'] = substr($packet['data'], 1);
                    for ($team = 0; $team < $server['numTeams']; $team++) {
                        $server['team'][$team] = unpack("nnum/nsize/nwon/nlost", $packet['data']);
                        $packet['data'] = substr($packet['data'], 8);
                    }
                    $have['TeamUpdate'] = true;
                    break;
                case self::MSG_ADD_PLAYER:
                    $player = unpack("Cid/ntype/nteam/nwon/nlost/ntks/a32sign/a128motto", $packet['data']);
                    $server['player'][$player['id']] = $player;
                    if (count($server['player']) >= $server['numPlayers']) {
                        $have['AllAddPlayer'] = true;
                    }
                    break;
            }
            $loop++;
        }

        fclose($fp);

        return $server;
    }

    private function readPacket($fp): false|array
    {
        $loop = 0;
        $data = '';
        while (strlen($data) < 4 && $loop < 8) {
            $data .= fread($fp, 4 - strlen($data));
            $loop++;
        }

        if (strlen($data) !== 4) {
            return false;
        }

        $return = unpack("nlen/ncode", $data);

        $loop = 0;
        $data = '';
        while (strlen($data) < $return['len'] && $loop < 64) {
            $data .= fread($fp, $return['len'] - strlen($data));
            $loop++;
        }
        $return['data'] = $data;

        return $return;
    }

    public function dump(array $server): void
    {
        if ($server['protocol'] !== '0221') {
            return;
        }

        $styles = ['TeamFFA', 'ClassicCTF', 'OpenFFA', 'RabbitChase'];

        echo $server['host'].":".$server['port']." (".$server['ip'].")\n";
        echo "gameStyle: ".$styles[$server['gameStyle']]."\n";
        echo "gameOptions:";    # must mirror enum GameOptions in global.h
        if ($server['gameOptions'] & 0x0002) {
            echo " flags";
        }
        if ($server['gameOptions'] & 0x0008) {
            echo " jumping";
        }
        if ($server['gameOptions'] & 0x0010) {
            echo " inertia";
        }
        if ($server['gameOptions'] & 0x0020) {
            echo " ricochet";
        }
        if ($server['gameOptions'] & 0x0040) {
            echo " shaking";
        }
        if ($server['gameOptions'] & 0x0080) {
            echo " antidote";
        }
        if ($server['gameOptions'] & 0x0100) {
            echo " handicap";
        }
        if ($server['gameOptions'] & 0x0400) {
            echo " no-team-kills";
        }
        echo "\n";
        echo "maxPlayers: ".$server['maxPlayers']."\n";
        echo "maxShots: ".$server['maxShots']."\n";
        echo "team sizes: ".$server['rogueSize']." ".
            $server['redSize']." ".$server['greenSize']." ".
            $server['blueSize']." ".$server['purpleSize']." ".$server['observerSize'].
            " (rogue red green blue purple observer)\n";
        echo "max sizes:  ".$server['rogueMax']." ".
            $server['redMax']." ".$server['greenMax']." ".
            $server['blueMax']." ".$server['purpleMax']." ".$server['observerMax']."\n";
        if ($server['gameOptions'] & 0x0040) {
            echo "wins to shake bad flag: ".$server['shakeWins']."\n";
            echo "time to shake bad flag: ".$server['shakeTimeout'] / 10 ."\n";
        }
        echo "max player score: ".$server['maxPlayerScore']."\n";
        echo "max team score: ".$server['maxTeamScore']."\n";
        echo "max time: ".$server['maxTime']." seconds\n";
        $teamName = array(
            0 => "Rogue",
            1 => "Red",
            2 => "Green",
            3 => "Blue",
            4 => "Purple",
            5 => "Observer",
            6 => "Rabbit",
        );
        for ($team = 0; $team < $server['numTeams']; $team++) {
            echo $teamName[$team]." team: "
                .$server['team'][$team]['size']." players, "
                ."score: ".($server['team'][$team]['won'] - $server['team'][$team]['lost'])
                ." (".$server['team'][$team]['won']." wins, "
                .$server['team'][$team]['lost']." losses)\n";
        }
        echo "\n";
        $playerType = array(0 => "tank", 1 => "observer", 2 => "robot tank");
        for ($player = 0; $player < $server['numPlayers']; $player++) {
            echo "player ".$server['player'][$player]['sign']
                ." (".$teamName[$server['player'][$player]['team']]
                ." team) is a ".$playerType[$server['player'][$player]['type']].":\n";
            echo "  score: ".($server['player'][$player]['won'] - $server['player'][$player]['lost'])
                ." (".$server['player'][$player]['won']
                ." wins, ".$server['player'][$player]['lost']." losses)\n";
            echo "  ".$server['player'][$player]['motto']."\n";
        }
    }
}

# Local Variables: ***
# mode:php ***
# tab-width: 8 ***
# c-basic-offset: 2 ***
# indent-tabs-mode: t ***
# End: ***
# ex: shiftwidth=2 tabstop=8
