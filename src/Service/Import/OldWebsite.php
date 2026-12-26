<?php

declare(strict_types=1);

namespace App\Service\Import;

/** One old website: what its database has to look like, and how its data becomes ours. */
interface OldWebsite
{
    /** @return array<string, list<string>> table => every column the import reads */
    public function columns(OldDatabase $old): array;

    /** @return array<string, array<string, list<string>>> table => column => the values the import understands */
    public function values(): array;

    /** Which version of its tables the database has, and which one is supported. */
    public function version(OldDatabase $old): string;

    /** @return list<OldPicture> only of those who keep theirs */
    public function pictures(OldDatabase $old): array;

    /** Writes everything into the open transaction. */
    public function import(OldDatabase $old, ImportReport $report): void;
}
