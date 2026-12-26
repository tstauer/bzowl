<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Form\Type\TeamNameType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormFactoryInterface;

/** After the players: a team names its captain, and only then the members can name their team. */
final readonly class TeamImport
{
    private const int DESCRIPTION_MAX_LENGTH = 5000;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private FormFactoryInterface $formFactory,
    ) {
    }

    /**
     * @param iterable<OldTeam>     $teams   the first of two with one name keeps it
     * @param array<int, list<int>> $members team => players
     *
     * @return int how many
     */
    public function import(iterable $teams, array $members, ImportReport $report): int
    {
        $names = new UniqueNames(TeamEntity::NAME_MAX_LENGTH);
        /** @var array<int, list<int>> $joining */
        $joining = [];
        $taken = 0;
        foreach ($teams as $old) {
            $name = $names->take($old->name, $old->id);
            if ($name !== $old->name) {
                $report->note('Teams with another name', $old->name . ' → ' . $name);
            }
            if (!$this->formFactory->create(TeamNameType::class)->submit($name)->isValid()) {
                $report->note('Teams with a name the team form refuses', $name);
            }

            $team = new TeamEntity();
            $team->id = $old->id;
            $team->name = $name;
            $team->created = $old->createdAt ?? $this->clock->now();
            $team->isPubliclyJoinable = $old->isJoinable;
            $team->rawDescription = mb_substr($old->description, 0, self::DESCRIPTION_MAX_LENGTH);
            if ($team->rawDescription !== $old->description) {
                $report->note(sprintf('Team descriptions cut to %d characters', self::DESCRIPTION_MAX_LENGTH), $name);
            }

            $players = $members[$old->id] ?? [];
            $team->isDeactivated = $old->isGone || $players === [];
            if (!$team->isDeactivated) {
                $joining[$old->id] = $players;
                if (in_array($old->leader, $players, true)) {
                    $team->owner = $this->entityManager->getReference(UserEntity::class, $old->leader);
                } else {
                    $report->note('Teams without a captain: an admin has to choose one', $name);
                }
            } elseif (!$old->isGone) {
                $report->note('Teams without members, deactivated', $name);
            }
            $this->entityManager->persist($team);
            ++$taken;
        }
        $this->entityManager->flush();
        $this->entityManager->clear();

        $join = $this->entityManager->createQuery(sprintf('UPDATE %s p SET p.team = :team WHERE p.id IN (:players)', UserEntity::class));
        foreach ($joining as $team => $players) {
            $join->execute(['team' => $team, 'players' => $players]);
        }

        return $taken;
    }
}
