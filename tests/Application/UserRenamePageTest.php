<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Only an admin changes a username, so an inappropriate name can be fixed.
 * Players still edit the rest of their own profile. The next forum login sets
 * the name back, unless an admin disables the login.
 */
final class UserRenamePageTest extends WebTestCase
{
    private const string USERNAME_FIELD = 'user_edit[username]';
    private const string TOO_LONG = 'xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx';

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: the changes below
        // live only inside the transaction rolled back on teardown.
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

    public function testAPlayerGetsNoUsernameFieldOnTheirOwnForm(): void
    {
        $player = $this->fixturePersona('player1');
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/edit', $player->id));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter(sprintf('input[name="%s"]', self::USERNAME_FIELD)));
        // The rest of the profile stays theirs to edit.
        self::assertCount(1, $crawler->filter('select[name="user_edit[country]"]'));
    }

    public function testAPlayerCannotRenameThemselfByPostingAUsername(): void
    {
        $player = $this->fixturePersona('player1');
        $this->logInAsFixturePersona('player1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/edit', $player->id));
        $form = $crawler->filter('form[name="user_edit"]')->form();
        // A hand-made request that adds the field the page does not show.
        $values = $form->getPhpValues();
        $values['user_edit']['username'] = 'player1-renamed';
        $this->client->request($form->getMethod(), $form->getUri(), $values, $form->getPhpFiles());

        self::assertResponseStatusCodeSame(422);
        $this->entityManager->clear();
        self::assertSame('player1', $this->entityManager->find(UserEntity::class, $player->id)?->username);
    }

    public function testAnAdminCanRenameAPlayer(): void
    {
        $player = $this->fixturePersona('player1');
        $this->logInAsFixturePersona('admin1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/edit', $player->id));

        self::assertResponseIsSuccessful();
        $field = $crawler->filter(sprintf('input[name="%s"]', self::USERNAME_FIELD));
        self::assertCount(1, $field);
        self::assertSame(
            'Changing this will desync it from BZBB if locked.',
            $field->closest('.form-group')?->filter('.form-help')->text(),
        );

        $form = $crawler->filter('form[name="user_edit"]')->form();
        $form[self::USERNAME_FIELD] = 'player1-renamed';
        $this->client->submit($form);

        self::assertResponseRedirects(sprintf('/users/%d/show', $player->id));
        $this->entityManager->clear();
        self::assertSame('player1-renamed', $this->entityManager->find(UserEntity::class, $player->id)?->username);
    }

    /** The database holds none of these: without a check the page would break. */
    #[TestWith(['', 'A player needs a username.'])]
    #[TestWith(['admin1', '“admin1” is already taken. Choose another name.'])]
    #[TestWith([self::TOO_LONG, 'A username can have at most 180 characters (this one has 181).'])]
    public function testANameThatCannotBeStoredIsRefusedAtItsField(string $name, string $message): void
    {
        $player = $this->fixturePersona('player1');
        $this->logInAsFixturePersona('admin1');
        $form = $this->client->request('GET', sprintf('/users/%d/edit', $player->id))->filter('form[name="user_edit"]')->form();
        $form[self::USERNAME_FIELD] = $name;

        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($message, trim($crawler->filter('#user_edit_username_error1')->text()));
        self::assertCount(1, $crawler->filter('.form-error'));
        // The picture box stays the player's own, like the title trail.
        self::assertSame('P', trim($crawler->filter('.picture-field .avatar')->text()));
        $this->entityManager->clear();
        self::assertSame('player1', $this->entityManager->find(UserEntity::class, $player->id)?->username);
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
