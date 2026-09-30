<?php

declare(strict_types=1);

namespace App\Form\Autocomplete;

use Doctrine\ORM\QueryBuilder;

/**
 * The search behind the player and team pickers: finds names that contain the
 * typed text and ranks them the way people expect. The exact name comes first,
 * then names that start with the text, then the rest, each alphabetical.
 * Typing "k" finds "Kreuzfeuer" before "tankgirl".
 */
final readonly class NameSearchFilter
{
    public function __construct(
        private string $field,
        private int $maxResults,
    ) {
    }

    public function __invoke(QueryBuilder $queryBuilder, string $query): void
    {
        $name = $queryBuilder->getRootAliases()[0] . '.' . $this->field;
        $queryBuilder->setMaxResults($this->maxResults);

        $query = mb_strtolower(trim($query));
        if ($query === '') {
            $queryBuilder->orderBy($name, 'ASC');

            return;
        }

        // "%" and "_" are wildcards in LIKE; a callsign such as "nth_degree"
        // must match its own underscore, not any character. "!" marks them as
        // plain text; MySQL and SQLite both accept it as the escape character.
        $pattern = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query);

        $queryBuilder
            ->andWhere("LOWER($name) LIKE :nameContains ESCAPE '!'")
            ->addSelect("CASE WHEN LOWER($name) = :nameExact THEN 0 WHEN LOWER($name) LIKE :namePrefix ESCAPE '!' THEN 1 ELSE 2 END AS HIDDEN nameRank")
            ->setParameter('nameContains', '%' . $pattern . '%')
            ->setParameter('nameExact', $query)
            ->setParameter('namePrefix', $pattern . '%')
            ->orderBy('nameRank', 'ASC')
            ->addOrderBy($name, 'ASC');
    }
}
