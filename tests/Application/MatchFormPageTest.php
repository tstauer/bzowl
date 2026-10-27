<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\MatchRepository;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A team plays a match at most once. The new-match form starts with the first
 * team in every row, so a referee who saves too early would store a team
 * against itself and move its rating. The page refuses that at the repeated
 * team, says how to fix it, and saves nothing.
 */
final class MatchFormPageTest extends WebTestCase
{
    private const string MESSAGE = 'Choose a team other than team 1.';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: whatever the test
        // stores lives only inside the transaction rolled back on teardown.
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    public function testSavingTheNewMatchFormAsItOpensIsRefused(): void
    {
        $matches = static::getContainer()->get(MatchRepository::class);
        $before = $matches->count([]);
        $this->logInAs('referee1');

        $form = $this->client->request('GET', '/matches/create')->selectButton('Create Match')->form();
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->errorsOfRow($crawler, 0));
        self::assertSame([self::MESSAGE], $this->errorsOfRow($crawler, 1));
        self::assertSame($before, $matches->count([]));
    }

    public function testChangingAMatchSoATeamPlaysItselfIsRefused(): void
    {
        [$first, $second] = static::getContainer()->get(TeamRepository::class)->findBy([], ['id' => 'ASC'], 2);
        $match = $this->persistMatch($first, $second);
        $this->logInAs('referee1');

        $form = $this->client->request('GET', sprintf('/matches/%d/edit', $match->id))->selectButton('Save Changes')->form();
        $form['match_edit[results][1][team]']->select((string) $first->id);
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([self::MESSAGE], $this->errorsOfRow($crawler, 1));
        // The form wrote the choice into the loaded entity; the database must still hold the old team.
        $stored = $this->entityManager->getConnection()->fetchOne(
            'SELECT team_id FROM bzowl_match_result WHERE match_id = ? ORDER BY id DESC',
            [$match->id],
        );
        self::assertSame($second->id, (int) $stored);
    }

    /** @return list<string> the errors shown inside one team's row */
    private function errorsOfRow(Crawler $crawler, int $row): array
    {
        return $crawler->filter('.match-result-item')->eq($row)->filter('.form-error')->each(
            static fn(Crawler $error): string => trim($error->text()),
        );
    }

    private function persistMatch(TeamEntity $first, TeamEntity $second): MatchEntity
    {
        $match = new MatchEntity($this->persona('referee1'));
        $match->timestamp = new DateTimeImmutable('2027-01-01 12:00:00');
        $match->duration = new DateInterval('PT30M');
        foreach ([$first, $second] as $team) {
            $result = new MatchResultEntity();
            $result->team = $team;
            $match->addResult($result);
        }

        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $match;
    }

    private function persona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s" (DefaultUsersStory).', $username));

        return $user;
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
    }
}
