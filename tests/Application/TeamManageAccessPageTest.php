<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Integration\BZFlag\Bzbb\BzbbAuthenticator;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Managing a team (edit / deactivate / delete) belongs to its captain, not to
 * every verified player. The outsider here gets the roles and permissions a
 * real BZBB login in the VERIFIED group gets, read from the live group
 * mapping, so the test follows config/services.yaml instead of a pinned
 * persona.
 */
final class TeamManageAccessPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: the entities
        // created below live only inside the transaction rolled back on
        // teardown, so the fixture data other tests discover stays untouched.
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

    public function testVerifiedOutsiderCannotEditAnotherTeam(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');
        $this->logInAsVerifiedOutsider();

        $this->client->request('GET', sprintf('/teams/%d/edit', $team->id));

        self::assertResponseStatusCodeSame(403);
    }

    public function testVerifiedOutsiderCannotDeleteAnotherTeam(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');
        $teamId = $team->id;
        $this->logInAsVerifiedOutsider();

        $this->client->request('GET', sprintf('/teams/%d/delete', $teamId));
        self::assertResponseStatusCodeSame(403);

        $this->client->request('POST', sprintf('/teams/%d/delete', $teamId));
        self::assertResponseStatusCodeSame(403);
        self::assertNotNull(static::getContainer()->get(TeamRepository::class)->find($teamId), 'The team still exists');
    }

    public function testVerifiedOutsiderCannotDeactivateAnotherTeam(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');
        $this->persistMatchFor($team);
        $this->logInAsVerifiedOutsider();

        $this->client->request('GET', sprintf('/teams/%d/deactivate', $team->id));

        self::assertResponseStatusCodeSame(403);
    }

    /**
     * The team page must not advertise actions the viewer cannot take.
     */
    public function testVerifiedOutsiderSeesNoManageActionsOnAnotherTeam(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');
        $this->logInAsVerifiedOutsider();

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));

        self::assertResponseIsSuccessful();
        foreach (['edit', 'delete', 'deactivate'] as $action) {
            self::assertCount(0, $crawler->filter(sprintf('a[href="/teams/%d/%s"]', $team->id, $action)), $action);
        }
    }

    public function testCaptainCanStillManageTheirTeam(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');
        $this->logInAs('teamleader1');

        $this->client->request('GET', sprintf('/teams/%d/edit', $team->id));
        self::assertResponseIsSuccessful();

        $this->client->request('GET', sprintf('/teams/%d/delete', $team->id));
        self::assertResponseIsSuccessful();
    }

    public function testAdminCanStillManageAnyTeam(): void
    {
        $team = $this->persistTeamOwnedBy('teamleader1');
        $this->logInAs('admin1');

        $this->client->request('GET', sprintf('/teams/%d/edit', $team->id));
        self::assertResponseIsSuccessful();

        $this->client->request('GET', sprintf('/teams/%d/delete', $team->id));
        self::assertResponseIsSuccessful();
    }

    private function logInAsVerifiedOutsider(): void
    {
        $verified = $this->groupConfiguration()['VERIFIED'];

        $user = new UserEntity();
        $user->username = 'verified-outsider-' . bin2hex(random_bytes(4));
        $user->setRoles($verified['roles']);
        $user->setPermissions($verified['permissions']);
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->logInAs($user->username);
    }

    /**
     * @return array<string, array{roles?: list<string>, permissions?: list<string>}>
     */
    private function groupConfiguration(): array
    {
        $authenticator = static::getContainer()->get(BzbbAuthenticator::class);

        return new \ReflectionProperty($authenticator, 'groupConfiguration')->getValue($authenticator);
    }

    private function persistTeamOwnedBy(string $username): TeamEntity
    {
        $captain = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($captain, sprintf('The test database must contain the fixture persona "%s" (DefaultUsersStory).', $username));

        $team = new TeamEntity($captain);
        $team->name = 'team-manage-test-' . bin2hex(random_bytes(6));

        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    /**
     * One result row is enough for hasMatches() to route to the deactivate page.
     */
    private function persistMatchFor(TeamEntity $team): void
    {
        $match = new MatchEntity($this->entityManager->getRepository(UserEntity::class)->findOneBy(['username' => 'referee1']));
        $result = new MatchResultEntity();
        $result->team = $team;
        $match->addResult($result);

        $this->entityManager->persist($match);
        $this->entityManager->flush();
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
