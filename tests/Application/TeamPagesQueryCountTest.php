<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchParticipationEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\UserRepository;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A page of teams asks the database the same number of questions for a few
 * teams as for many: one query per team, or per member, makes a league's
 * pages slower with every team that joins.
 */
final class TeamPagesQueryCountTest extends WebTestCase
{
    private const int MORE = 5;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    #[TestWith(['/teams', '-3 days', false])]
    #[TestWith(['/teams/inactive', '-60 days', false])]
    #[TestWith(['/teams/deactivated', '-60 days', true])]
    public function testATeamListAsksAsManyQueriesForManyTeamsAsForAFew(string $path, string $lastMatch, bool $deactivated): void
    {
        $this->team(1, $lastMatch, $deactivated);
        $this->logInAs('player1');
        $few = $this->queryCount($path);

        for ($i = 0; $i < self::MORE; $i++) {
            $this->team(2, $lastMatch, $deactivated);
        }

        self::assertSame($few, $this->queryCount($path));
    }

    public function testTheTeamPageAsksAsManyQueriesForManyMembersAsForAFew(): void
    {
        $small = $this->team(1, '-3 days');
        $large = $this->team(1 + self::MORE, '-3 days');

        self::assertSame(
            $this->queryCount(sprintf('/teams/%d/show', $small->id)),
            $this->queryCount(sprintf('/teams/%d/show', $large->id)),
        );
    }

    private function queryCount(string $path): int
    {
        // Entities still in memory would hide the queries that load them.
        $this->entityManager->clear();
        // Only the page's own queries, not those that stored the teams.
        $queries = static::getContainer()->get('doctrine.debug_data_holder');
        $queries->reset();
        $this->client->request('GET', $path);

        self::assertResponseIsSuccessful();

        return count($queries->getData()['default']);
    }

    private function logInAs(string $username): void
    {
        $this->client->loginUser(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]));
    }

    /** A team with a captain, other members, and one rated match all of them played. */
    private function team(int $members, string $lastMatch, bool $deactivated = false): TeamEntity
    {
        $users = [];
        for ($i = 0; $i < $members; $i++) {
            $users[] = $user = new UserEntity();
            $user->username = 'queries-' . bin2hex(random_bytes(6));
            $this->entityManager->persist($user);
        }

        $team = new TeamEntity($deactivated ? null : $users[0]);
        $team->name = 'queries-' . bin2hex(random_bytes(6));
        $team->created = new DateTimeImmutable('-10 years', new DateTimeZone('UTC'));
        $team->isDeactivated = $deactivated;
        if ($deactivated) {
            $team->deactivatedAt = new DateTimeImmutable('-1 day', new DateTimeZone('UTC'));
            $team->deactivatedBy = $users[0];
        }
        $this->entityManager->persist($team);

        $match = new MatchEntity($users[0]);
        $match->timestamp = new DateTimeImmutable($lastMatch, new DateTimeZone('UTC'));
        $result = new MatchResultEntity();
        $result->team = $team;
        $result->newRating = 1250;
        $match->addResult($result);
        foreach ($users as $user) {
            if (!$deactivated) {
                $user->team = $team;
                $team->members->add($user);
            }
            $participation = new MatchParticipationEntity();
            $participation->user = $user;
            $participation->newRating = 1210;
            $result->addParticipation($participation);
        }
        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $team;
    }
}
