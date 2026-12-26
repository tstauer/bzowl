<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\MessageRepository;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * The regular upkeep, in one command, so an operator schedules one thing.
 *
 * It only removes what nobody can reach any more, so running it often, or
 * never, changes nothing a visitor sees.
 */
#[AsCommand(name: 'app:maintenance', description: 'Run the regular upkeep: delete what nobody can reach any more.')]
final readonly class MaintenanceCommand
{
    public function __construct(
        private MessageRepository $messageRepository,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        // Counts only: private messages are nobody's business, the operator's included.
        $io->success(sprintf(
            'Messages nobody holds any more: %d deleted.',
            $this->messageRepository->deleteOrphanedMessages(),
        ));

        return Command::SUCCESS;
    }
}
