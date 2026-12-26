<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Enum\UserStatusEnum;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The search behind the pickers: /autocomplete/player (match participants)
 * and /autocomplete/recipient (the "To" field of a message, players and teams):
 * who may ask, who can be found, and in which order.
 */
final class PickerAutocompleteTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel for all requests, so the rows written below stay visible
        // to the client and are rolled back on teardown.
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

    public function testVisitorsWithoutLoginGetNoSuggestions(): void
    {
        $this->client->request('GET', '/autocomplete/player?query=player');

        self::assertFalse($this->client->getResponse()->isSuccessful());
        self::assertStringNotContainsString('player2', (string) $this->client->getResponse()->getContent());
    }

    /**
     * The player picker belongs to the match form: players without match
     * rights use the "To" picker of messages instead.
     */
    public function testPlayerSearchIsForMatchEditorsOnly(): void
    {
        $this->logInAsFixturePersona('player1');

        $this->client->request('GET', '/autocomplete/player?query=player');

        self::assertFalse($this->client->getResponse()->isSuccessful());
    }

    public function testExactNameComesFirstThenStartThenContains(): void
    {
        $this->persistPlayer('qpick');
        $this->persistPlayer('xqpick');
        $this->persistPlayer('qpickaxe');
        $this->persistPlayer('aqpick');
        $this->logInAsFixturePersona('referee1');

        self::assertSame(['qpick', 'qpickaxe', 'aqpick', 'xqpick'], $this->playerNames('qpick'));
    }

    public function testOnlyActivePlayersCanBeFound(): void
    {
        $this->persistPlayer('qgone', UserStatusEnum::DELETED);
        $this->persistPlayer('qlocked', UserStatusEnum::LOGIN_DISABLED);
        $this->persistPlayer('qhere');
        $this->logInAsFixturePersona('referee1');

        self::assertSame(['qhere'], array_values(array_filter(
            $this->playerNames('q'),
            static fn(string $name): bool => in_array($name, ['qgone', 'qlocked', 'qhere'], true),
        )));
    }

    public function testUnderscoreInTheSearchIsAnUnderscore(): void
    {
        // In SQL LIKE, "_" stands for any character: "qq_x" must not also
        // find "qqax".
        $this->persistPlayer('qq_x');
        $this->persistPlayer('qqax');
        $this->logInAsFixturePersona('referee1');

        self::assertSame(['qq_x'], $this->playerNames('qq_'));
    }

    public function testPlayerSuggestionsCarryTheirTeam(): void
    {
        $team = $this->persistTeam('Picker Test Squad');
        $member = $this->persistPlayer('qmember');
        $member->team = $team;
        $this->persistPlayer('qloner');
        $this->entityManager->flush();
        $this->logInAsFixturePersona('referee1');

        $results = $this->results('/autocomplete/player?query=qmember');
        self::assertSame('Picker Test Squad', $results[0]['meta']);

        $results = $this->results('/autocomplete/player?query=qloner');
        self::assertSame('no team', $results[0]['meta']);
    }

    /**
     * In a match, the chosen team's members come first, then everyone else
     * (docs/design/daylight.md#pickers, "Groups").
     */
    public function testMembersOfTheChosenTeamComeFirst(): void
    {
        $team = $this->persistTeam('Qgroup Squad', 0);
        foreach (['qgroup-zed' => $team, 'qgroup-amy' => null, 'other-name' => $team] as $name => $of) {
            $this->persistPlayer($name)->team = $of;
        }
        $this->persistPlayer('qgroup-gone', UserStatusEnum::DELETED)->team = $team;
        $this->entityManager->flush();
        $this->logInAsFixturePersona('referee1');

        $results = $this->results('/autocomplete/player?team=' . $team->id . '&query=qgroup');

        self::assertSame(['Members of Qgroup Squad', 'Other players'], array_column($results['optgroups'], 'label'));
        self::assertSame(
            [['qgroup-zed', 'members'], ['qgroup-amy', 'others']],
            array_map(static fn(array $o): array => [$o['text'], $o['group_by']], $results['options']),
        );
    }

    public function testAnEmptyFieldShowsTheMembersAlone(): void
    {
        $team = $this->persistTeam('Qempty Squad', 0);
        $this->persistPlayer('qempty-b')->team = $team;
        $this->persistPlayer('qempty-a')->team = $team;
        $this->entityManager->flush();
        $this->logInAsFixturePersona('referee1');

        self::assertSame(['qempty-a', 'qempty-b'], array_column($this->results('/autocomplete/player?team=' . $team->id . '&query=')['options'], 'text'));
        self::assertSame([], $this->results('/autocomplete/player?query='));
        self::assertSame([], $this->results('/autocomplete/player?team=999999&query='));
        self::assertSame([], $this->results('/autocomplete/player?team[]=1&query='));
    }

    /**
     * The "To" picker: players and teams in one answer, as two groups, each
     * ranked on its own; deactivated teams and inactive players left out.
     */
    public function testRecipientsComeAsPlayersAndTeams(): void
    {
        $this->persistPlayer('qrecipient');
        $this->persistPlayer('qrecipient-gone', UserStatusEnum::DELETED);
        $this->persistTeam('Qrecipient Squad');
        $this->persistTeam('Qrecipient Gone')->isDeactivated = true;
        $this->persistTeam('Qrecipient');
        $this->entityManager->flush();
        $this->logInAsFixturePersona('player1');

        $this->client->request('GET', '/autocomplete/recipient?query=qrecipient');
        self::assertResponseIsSuccessful();
        $results = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['results'];

        self::assertSame(['player', 'team'], array_column($results['optgroups'], 'value'));
        self::assertSame(
            [
                ['player:%d', 'qrecipient', 'player', 'no team'],
                ['team:%d', 'Qrecipient', 'team', '1 member'],
                ['team:%d', 'Qrecipient Squad', 'team', '1 member'],
            ],
            array_map(
                static fn(array $result): array => [
                    preg_replace('/\\d+$/', '%d', $result['value']),
                    $result['text'],
                    $result['group_by'],
                    $result['meta'],
                ],
                $results['options'],
            ),
        );
    }

    public function testViewerIsNotSuggestedAsRecipient(): void
    {
        $this->logInAsFixturePersona('player1');

        $names = array_column($this->recipientOptions('player'), 'text');

        self::assertContains('player2', $names);
        self::assertNotContains('player1', $names);
    }

    public function testTeamsWithoutMembersAreNotSuggested(): void
    {
        $this->persistTeam('Qhollow Crew', 0);
        $this->persistTeam('Qhollow Band');
        $this->logInAsFixturePersona('player1');

        self::assertSame(['Qhollow Band'], array_column($this->recipientOptions('Qhollow'), 'text'));
    }

    public function testOnlyMessageWritersGetRecipientSuggestions(): void
    {
        $this->client->request('GET', '/autocomplete/recipient?query=player');

        self::assertFalse($this->client->getResponse()->isSuccessful());
    }

    /**
     * @return list<array<string, string>>
     */
    private function recipientOptions(string $query): array
    {
        $this->client->request('GET', '/autocomplete/recipient?query=' . urlencode($query));
        self::assertResponseIsSuccessful();
        $results = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['results'];

        return $results['options'] ?? $results;
    }

    /**
     * @return list<string>
     */
    private function playerNames(string $query): array
    {
        return array_column($this->results('/autocomplete/player?query=' . urlencode($query)), 'text');
    }

    /**
     * A plain list of options, or options and the groups they are shown in.
     *
     * @return list<array<string, string>>|array{options: list<array<string, string>>, optgroups: list<array<string, string>>}
     */
    private function results(string $url): array
    {
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR)['results'];
    }

    private function persistPlayer(string $username, UserStatusEnum $status = UserStatusEnum::ACTIVE): UserEntity
    {
        $player = new UserEntity();
        $player->username = $username;
        $player->status = $status;
        $this->entityManager->persist($player);
        $this->entityManager->flush();

        return $player;
    }

    private function persistTeam(string $name, int $members = 1): TeamEntity
    {
        // A player owns at most one team, so every test team gets its own owner.
        $team = new TeamEntity($this->persistPlayer('owner-' . bin2hex(random_bytes(4))));
        $team->name = $name;
        $this->entityManager->persist($team);
        for ($i = 0; $i < $members; ++$i) {
            $member = $this->persistPlayer('member-' . bin2hex(random_bytes(4)));
            $member->team = $team;
            $team->members->add($member);
        }
        $this->entityManager->flush();

        return $team;
    }

    private function logInAsFixturePersona(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
