<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Import\BzionWebsite;
use App\Service\Import\Importer;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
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
    ): int {
        return $this->importer->run($this->website, $databaseUrl, $io);
    }
}
