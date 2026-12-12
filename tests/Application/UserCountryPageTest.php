<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Entity\UserPresenceEntity;
use App\Repository\UserRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * A player picks their country from a list, stored as a two-letter ISO code
 * ("DK"). The profile and the team roster show its flag and name. The Danish
 * flag used to be a blank white image, so Denmark is the example here.
 */
final class UserCountryPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: the changes below
        // live only inside the transaction rolled back on teardown.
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

    public function testTheNoCountryChoiceIsHereBeDragons(): void
    {
        $referee = $this->fixturePersona('referee1');
        $this->logInAsFixturePersona('referee1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/edit', $referee->id));

        self::assertResponseIsSuccessful();
        $firstOption = $crawler->filter('select[name="user_edit[country]"] option')->first();
        self::assertSame('', $firstOption->attr('value'));
        self::assertSame('Here be dragons', $firstOption->text());
    }

    public function testPickingDenmarkShowsTheDanishFlagOnTheProfile(): void
    {
        $referee = $this->fixturePersona('referee1');
        $this->logInAsFixturePersona('referee1');

        $this->saveCountry($referee, 'DK');

        self::assertSame('DK', $this->fixturePersona('referee1')->country);
        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $referee->id));
        $flag = $crawler->filter('h1 img.country-flag');
        self::assertCount(1, $flag);
        self::assertMatchesRegularExpression('#/flags/dk-[\w-]+\.svg$#', (string) $flag->attr('src'));
        // Alone in the head the flag names the country, not "Denmark flag", and
        // keeps a fixed box (docs/design/daylight.md "Flags").
        self::assertSame('Denmark', $flag->attr('alt'));
        self::assertSame(['28', '21'], [$flag->attr('width'), $flag->attr('height')]);
        self::assertSame('Denmark', $crawler->filter('dt:contains("Country") + dd')->text());
    }

    public function testHereBeDragonsStoresNoCountry(): void
    {
        $referee = $this->fixturePersona('referee1');
        $referee->country = 'DK';
        $this->entityManager->flush();
        $this->logInAsFixturePersona('referee1');

        $this->saveCountry($referee, '');

        $this->entityManager->clear();
        self::assertNull($this->fixturePersona('referee1')->country);
        $crawler = $this->client->request('GET', sprintf('/users/%d/show', $referee->id));
        self::assertCount(0, $crawler->filter('img.country-flag'));
        self::assertCount(0, $crawler->filter('dt:contains("Country")'));
    }

    public function testTheRosterShowsTheMembersFlagAndCountryName(): void
    {
        $captain = $this->fixturePersona('teamleader1');
        $captain->country = 'DK';
        $team = new TeamEntity($captain);
        $team->name = 'country-test-' . bin2hex(random_bytes(6));
        $captain->team = $team;
        $team->members->add($captain);
        $this->entityManager->persist($team);
        $this->entityManager->flush();
        $this->logInAsFixturePersona('teamleader1');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/show', $team->id));

        self::assertResponseIsSuccessful();
        // Country is the first of the columns wide screens add (col-wide).
        $cell = $crawler->filter('table.roster tbody tr')->first()->filter('td.col-wide')->first();
        self::assertCount(1, $cell);
        self::assertSame('Country', trim($crawler->filter('table.roster thead th.col-wide')->first()->text()));
        self::assertSame('Denmark', $cell->text());
        $flag = $cell->filter('img.country-flag');
        self::assertMatchesRegularExpression('#/flags/dk-[\w-]+\.svg$#', (string) $flag->attr('src'));
        // Beside the country name: empty alt text, so it is not heard twice;
        // 20 x 15 as in lists (docs/design/daylight.md "Flags").
        self::assertSame('', $flag->attr('alt'));
        self::assertSame(['20', '15'], [$flag->attr('width'), $flag->attr('height')]);
        self::assertStringContainsString('country-flag--small', (string) $flag->attr('class'));
    }

    public function testThePlayerListNamesTheCountryBesideItsFlag(): void
    {
        $referee = $this->fixturePersona('referee1');
        $referee->country = 'DK';
        $this->entityManager->flush();
        // Just seen, so on the first page.
        $this->entityManager->getRepository(UserPresenceEntity::class)->touch($referee, new DateTimeImmutable());
        $this->logInAsFixturePersona('referee1');

        $crawler = $this->client->request('GET', '/users');

        self::assertResponseIsSuccessful();
        $row = $crawler->filter(sprintf('table tbody tr:has(a[href="/users/%d/show"])', $referee->id));
        self::assertCount(1, $row);
        $flag = $row->filter('img.country-flag');
        self::assertCount(1, $flag);
        // The name stands beside it, as in the roster (design/daylight README
        // "Players: the country with its flag"), so the flag's alt text is empty.
        self::assertSame('', $flag->attr('alt'));
        self::assertSame('Denmark', trim($row->filter('td.col-country')->text()));
        self::assertSame(['20', '15'], [$flag->attr('width'), $flag->attr('height')]);
    }

    private function saveCountry(UserEntity $user, string $country): void
    {
        $crawler = $this->client->request('GET', sprintf('/users/%d/edit', $user->id));
        $form = $crawler->filter('form[name="user_edit"]')->form();
        $form['user_edit[country]']->select($country);
        $this->client->submit($form);

        self::assertResponseRedirects(sprintf('/users/%d/show', $user->id));
    }

    private function fixturePersona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s" (DefaultUsersStory).', $username));

        return $user;
    }

    private function logInAsFixturePersona(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }
}
