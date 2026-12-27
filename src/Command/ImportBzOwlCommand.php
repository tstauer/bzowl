<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Import\BzOwlWebsite;
use App\Service\Import\Importer;
use DateTimeZone;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:import:bz-owl', description: 'Take over the data of a bz-owl database.')]
final readonly class ImportBzOwlCommand
{
    public function __construct(
        private Importer $importer,
        private BzOwlWebsite $website,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Address of the old database without its password, such as mysql://reader@localhost:3306/old')]
        string $databaseUrl,
        #[Option(description: 'Time zone in the settings of the old website, such as Europe/Berlin')]
        ?string $timezone = null,
        #[Option(description: 'Number of the account under which game servers reported matches, if they did')]
        ?int $gameServerAccount = null,
    ): int {
        // Without it every match would be some hours off, and nobody would notice.
        if (!in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            $io->error('Name the time zone in the settings of the old website, such as --timezone=Europe/Berlin.');

            return Command::FAILURE;
        }

        return $this->importer->run($this->website, $databaseUrl, $io, new DateTimeZone($timezone), gameServerAccount: $gameServerAccount);
    }
}
