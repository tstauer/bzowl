<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use League\Flysystem\FilesystemOperator;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A team shows the picture uploaded on this site, else its initials; the
 * picture stands alone in its 64 x 64 box with an empty alt text, as the
 * team's name stands beside it, so a picture that does not load shows the
 * browser's own sign there (docs/design/daylight.md "Team pictures";
 * design/daylight/README.md "Team picture: the order"). The edit page shows
 * the current picture the same way.
 */
final class TeamPicturePageTest extends WebTestCase
{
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

    public function testWithoutAPictureTheTeamPageShowsTheInitials(): void
    {
        $team = $this->persistTeam('Treutel-Olson ' . bin2hex(random_bytes(3)), null);
        $this->logInAs('teamleader1');

        $head = $this->head(sprintf('/teams/%d/show', $team->id));

        $initials = $head->filter('.team-avatar.team-avatar--large');
        self::assertCount(1, $initials);
        self::assertSame('TO', $initials->text());
        self::assertSame('true', $initials->attr('aria-hidden'));
        self::assertCount(0, $head->filter('img'));
    }

    public function testWithAPictureTheTeamPageShowsItAlone(): void
    {
        $team = $this->persistTeam('Picture team ' . bin2hex(random_bytes(3)), 'team-picture.png');
        $this->logInAs('teamleader1');

        $head = $this->head(sprintf('/teams/%d/show', $team->id));

        $picture = $head->filter('img.team-head__avatar');
        self::assertCount(1, $picture);
        self::assertSame('/uploads/avatars/team-picture.png', $picture->attr('src'));
        self::assertSame('', $picture->attr('alt'));
        self::assertSame(['64', '64'], [$picture->attr('width'), $picture->attr('height')]);
        self::assertCount(0, $head->filter('.team-avatar'));
    }

    public function testTheEditPageShowsTheCurrentPicture(): void
    {
        $team = $this->persistTeam('Picture team ' . bin2hex(random_bytes(3)), 'team-picture.png');
        $this->logInAs('teamleader1');

        $field = $this->pictureField($team);

        $picture = $field->filter('img.picture-field__image');
        self::assertCount(1, $picture);
        self::assertSame('/uploads/avatars/team-picture.png', $picture->attr('src'));
        self::assertSame('', $picture->attr('alt'));
        self::assertSame(['64', '64'], [$picture->attr('width'), $picture->attr('height')]);
        self::assertCount(0, $field->filter('.team-avatar'));
        self::assertSame("The current picture. Without one, the team\u{2019}s initials stand in.", $field->filter('.form-help, .field__hint')->text());
    }

    public function testWithoutAPictureTheEditPageShowsTheInitials(): void
    {
        $team = $this->persistTeam('Night Shift ' . bin2hex(random_bytes(3)), null);
        $this->logInAs('teamleader1');

        $field = $this->pictureField($team);

        self::assertSame('NS', $field->filter('.team-avatar.team-avatar--large')->text());
        self::assertCount(0, $field->filter('img'));
    }

    public function testDeletingATeamDeletesItsPictureFile(): void
    {
        $storage = static::getContainer()->get('avatar.storage');
        self::assertInstanceOf(FilesystemOperator::class, $storage);
        $picture = 'team-test-' . bin2hex(random_bytes(6)) . '.png';
        $storage->write($picture, 'picture');

        try {
            $team = $this->persistTeam('Picture team ' . bin2hex(random_bytes(3)), $picture);
            $this->logInAs('teamleader1');

            $this->client->request('GET', sprintf('/teams/%d/delete', $team->id));
            self::assertTrue($storage->fileExists($picture), 'asking first deletes nothing');

            $this->client->submitForm('Delete');
            self::assertResponseRedirects('/teams');
            self::assertFalse($storage->fileExists($picture));
        } finally {
            $storage->delete($picture);
        }
    }

    private function pictureField(TeamEntity $team): Crawler
    {
        $crawler = $this->client->request('GET', sprintf('/teams/%d/edit', $team->id));
        self::assertResponseIsSuccessful();
        $field = $crawler->filter('.picture-field');
        self::assertCount(1, $field);
        // Right before the upload field it describes.
        self::assertCount(1, $crawler->filter('.picture-field + * input[type="file"], .picture-field ~ * input[type="file"]'));

        return $field;
    }

    private function head(string $url): Crawler
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $crawler->filter('.team-head__id');
    }

    private function persistTeam(string $name, ?string $picture): TeamEntity
    {
        $captain = $this->fixtureUser('teamleader1');
        $team = new TeamEntity($captain);
        $team->name = $name;
        $team->avatarFilename = $picture;
        $captain->team = $team;
        $team->members->add($captain);
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function logInAs(string $username): void
    {
        $this->client->request('GET', '/login/test/' . $username);
        self::assertResponseRedirects('/');
        $this->client->followRedirect();
    }

    private function fixtureUser(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user, sprintf('The test database must contain the fixture persona "%s".', $username));

        return $user;
    }
}
