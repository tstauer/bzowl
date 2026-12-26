<?php

declare(strict_types=1);

namespace App\Service\Import;

/**
 * What the operator learns about an import: how much was found and taken
 * over, and what changed or stayed out. Private messages are nobody's
 * business, so nothing of their text or subject may go in here.
 */
final class ImportReport
{
    /** @var array<string, array{found: int, taken: int}> */
    private(set) array $counts = [];

    /** @var array<string, list<string>> what happened => to whom or what */
    private(set) array $notes = [];

    /** @var list<string> whole sentences for the operator */
    private(set) array $hints = [];

    private string $section = '';
    private int|string|null $oldId = null;

    /** What is being worked on, so a failure can say where it happened. */
    public function at(string $section, int|string|null $oldId = null): void
    {
        $this->section = $section;
        $this->oldId = $oldId;
    }

    public function count(string $what, int $found, int $taken): void
    {
        $this->counts[$what] = ['found' => $found, 'taken' => $taken];
    }

    public function note(string $what, string $which): void
    {
        $this->notes[$what][] = $which;
    }

    public function hint(string $sentence): void
    {
        $this->hints[] = $sentence;
    }

    public function place(): string
    {
        return $this->section . ($this->oldId === null ? '' : ', old number ' . $this->oldId);
    }
}
