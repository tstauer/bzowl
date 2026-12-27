<?php

declare(strict_types=1);

// Teams, players, and game servers for the trial (run.sh). Only for its own, empty database.

use App\Entity\ServerEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Kernel;
use App\Service\ServerApiTokenService;
use Symfony\Component\Dotenv\Dotenv;

require '/var/www/html/vendor/autoload.php';

new Dotenv()->bootEnv('/var/www/html/.env');
$kernel = new Kernel('test', false);
$kernel->boot();
$entityManager = $kernel->getContainer()->get('doctrine')->getManager();

$bzid = 800000001;
foreach (['Trial Reds' => ['Alice', 'Erin'], 'Trial Greens' => ['Bob', 'Dave']] as $name => $callsigns) {
    $team = null;
    foreach ($callsigns as $callsign) {
        $player = new UserEntity();
        $player->username = $callsign;
        $player->bzbbId = (string) $bzid++;
        $entityManager->persist($player);
        if ($team === null) {
            $team = new TeamEntity($player);
            $team->name = $name;
            $entityManager->persist($team);
        }
        $player->team = $team;
    }
}

foreach (['whole_match', 'outage', 'unchecked', 'score_limit', 'stopped'] as $port => $name) {
    $server = new ServerEntity();
    $server->name = $name;
    $server->owner = 'trial';
    $server->host = 'trial.example.org';
    $server->port = 5154 + $port;
    $entityManager->persist($server);
}
$entityManager->flush();
