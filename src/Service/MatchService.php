<?php

namespace App\Service;

use App\Dto\MatchResultViewData;
use App\Dto\MatchViewData;
use App\Entity\MatchEntity;
use App\Repository\MatchRepository;

final readonly class MatchService
{
    public function __construct(
        private MatchRepository $repository,
    ) {
    }

    public function getViewData(MatchEntity $matchEntity): MatchViewData
    {
        $matchResults = [];
        foreach ($matchEntity->results as $matchResultEntity) {
            $matchResults[] = new MatchResultViewData(
                $matchResultEntity->team->id,
                $matchResultEntity->team->name,
                $matchResultEntity->score,
                $matchResultEntity->teamColor,
            );
        }

        return new MatchViewData(
            $matchEntity->id,
            $matchEntity->timestamp,
            $matchEntity->duration,
            $matchResults
        );
    }

    public function getListViewData(): array
    {
        $matchResults = $this->repository->getMatches(50, 0);

        return array_map(
            fn(MatchEntity $match) => $this->getViewData($match),
            $matchResults
        );
    }
}
