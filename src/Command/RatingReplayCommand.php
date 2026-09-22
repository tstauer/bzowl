<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\MatchRepository;
use App\Service\MatchRatingService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Recomputes every team rating from the match history.
 *
 * A league-rule change (rounding, K-factor, rating divisor, duration
 * weighting, default rating) only affects matches written afterwards; this
 * command replays the whole chain so the stored old/new ratings reflect the
 * current rules. Ratings are derived data: the replay recomputes them, fun
 * matches keep their null ratings.
 */
#[AsCommand(name: 'app:rating:replay', description: 'Recompute all team ratings from the match history.')]
final readonly class RatingReplayCommand
{
    public function __construct(
        private MatchRatingService $ratingService,
        private MatchRepository $matchRepository,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $first = $this->matchRepository->findFirst();

        if ($first === null) {
            $io->info('No matches recorded — nothing to replay.');

            return Command::SUCCESS;
        }

        $io->note(sprintf(
            'Replaying the rating chain for %d matches, starting at %s (UTC).',
            $this->matchRepository->count([]),
            $first->timestamp->format('Y-m-d H:i:s'),
        ));

        $this->ratingService->replayFrom($first->timestamp);
        $this->entityManager->flush();

        $io->success('All team ratings recomputed.');

        return Command::SUCCESS;
    }
}
