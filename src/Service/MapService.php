<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\MapListEntryViewData;
use App\Entity\MapAliasEntity;
use App\Repository\MapAliasRepository;
use App\Repository\MatchRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

/** The maps of the league: no list of their own, but the names its matches have. */
final readonly class MapService
{
    public function __construct(
        private MatchRepository $matches,
        private MapAliasRepository $aliases,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /** The maps to choose from. Reads names and rules on each call. */
    public function played(): PlayedMaps
    {
        return PlayedMaps::of($this->matches->findMaps(), $this->aliases->rules());
    }

    /** @return list<MapListEntryViewData> by the alphabet */
    public function list(): array
    {
        /** @var array<string, string> $names folded => as written */
        $names = [];
        /** @var array<string, int> $played folded => matches */
        $played = [];
        foreach ($this->matches->countByMap() as ['map' => $name, 'matches' => $matches]) {
            $key = NameFolding::fold($name);
            $names[$key] ??= $name;
            $played[$key] = ($played[$key] ?? 0) + $matches;
        }
        /** @var array<string, int> $ruleIds folded => rule */
        $ruleIds = [];
        $aliases = $this->aliases->findAll();
        foreach ($aliases as $rule) {
            // An alias of an import may have no matches, and must be there to take it back.
            $names[NameFolding::fold($rule->alias)] ??= $rule->alias;
            $names[NameFolding::fold($rule->name)] ??= $rule->name;
            $ruleIds[NameFolding::fold($rule->alias)] = (int) $rule->id;
        }
        ksort($names, SORT_STRING);

        $rules = $this->aliases->rules();
        /** @var array<string, list<string>> $includes folded map => names */
        $includes = [];
        /** @var array<string, int> $total folded map => matches */
        $total = $played;
        foreach ($names as $key => $name) {
            if (isset($ruleIds[$key])) {
                $map = NameFolding::fold($rules->resolve($name));
                $includes[$map][] = $name;
                $total[$map] = ($total[$map] ?? 0) + ($played[$key] ?? 0);
            }
        }

        $list = [];
        foreach ($names as $key => $name) {
            $ruleId = $ruleIds[$key] ?? null;
            $map = $rules->resolve($name);
            $list[] = new MapListEntryViewData(
                $name,
                ($ruleId === null ? $total : $played)[$key] ?? 0,
                $ruleId === null ? null : $names[NameFolding::fold($map)] ?? $map,
                $ruleId,
                $ruleId === null ? $includes[$key] ?? [] : [],
            );
        }

        return $list;
    }

    /** From now on, and for every match so far, one name counts as another. */
    public function countAs(string $alias, string $name): bool
    {
        $this->entityManager->persist(new MapAliasEntity($alias, $name));
        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // Another referee was faster.
            return false;
        }

        return true;
    }

    public function countSeparately(MapAliasEntity $rule): void
    {
        $this->entityManager->remove($rule);
        $this->entityManager->flush();
    }
}
