<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\MatchRepository;
use App\Repository\MatchResultRepository;
use App\Service\EloCalculator;
use App\Service\MatchService;
use PHPUnit\Framework\TestCase;

class MatchServiceTest extends TestCase
{
    public function testGetViewDataExposesParticipants(): void
    {
        // 1. Mock dependencies
        $matchRepository = $this->createStub(MatchRepository::class);
        $matchResultRepository = $this->createStub(MatchResultRepository::class);

        // 2. Setup Data
        $playerA = new UserEntity();
        $playerA->id = 10;
        $playerA->username = 'alpha';
        $playerB = new UserEntity();
        $playerB->id = 11;
        $playerB->username = 'bravo';

        $teamRed = new TeamEntity(new UserEntity());
        $teamRed->id = 1;
        $teamRed->name = 'Red Team';
        $teamBlue = new TeamEntity(new UserEntity());
        $teamBlue->id = 2;
        $teamBlue->name = 'Blue Team';

        $match = new MatchEntity();
        $match->id = 42;

        $resultRed = new MatchResultEntity();
        $resultRed->team = $teamRed;
        $resultRed->score = 3;
        $resultRed->addParticipant($playerA);
        $resultRed->addParticipant($playerB);
        $match->addResult($resultRed);

        $resultBlue = new MatchResultEntity();
        $resultBlue->team = $teamBlue;
        $resultBlue->score = 1;
        $match->addResult($resultBlue);

        // 3. Execute
        $service = new MatchService(new EloCalculator(), $matchRepository, $matchResultRepository);
        $viewData = $service->getViewData($match);

        // 4. Assert: participants are optional and mapped per team side
        $this->assertCount(2, $viewData->matchResults[0]->participants);
        $this->assertSame(10, $viewData->matchResults[0]->participants[0]->id);
        $this->assertSame('alpha', $viewData->matchResults[0]->participants[0]->name);
        $this->assertSame(11, $viewData->matchResults[0]->participants[1]->id);
        $this->assertSame('bravo', $viewData->matchResults[0]->participants[1]->name);
        $this->assertSame([], $viewData->matchResults[1]->participants);
    }

    public function testAddParticipantIsIdempotent(): void
    {
        $player = new UserEntity();
        $player->username = 'alpha';

        $result = new MatchResultEntity();
        $result->addParticipant($player);
        $result->addParticipant($player);

        $this->assertCount(1, $result->participants);

        $result->removeParticipant($player);
        $this->assertCount(0, $result->participants);
    }
}
