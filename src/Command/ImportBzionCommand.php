<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Import\BzionWebsite;
use App\Service\Import\Importer;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:import:bzion', description: 'Take over the data of a bzion database.')]
final readonly class ImportBzionCommand
{
    public function __construct(
        private Importer $importer,
        private BzionWebsite $website,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Address of the old database without its password, such as mysql://reader@localhost:3306/old')]
        string $databaseUrl,
        #[Argument(description: 'Address of the old website, for its pictures, such as https://www.example.org')]
        string $website,
    ): int {
        if (preg_match('#^https?://[^/@?\#\s]+(/[^?\#\s]*)?$#i', $website) !== 1) {
            $io->error('Name the address of the old website, such as https://www.example.org.');

            return Command::FAILURE;
        }

        return $this->importer->run($this->website, $databaseUrl, $io, webAddress: rtrim($website, '/'));
    }
}
