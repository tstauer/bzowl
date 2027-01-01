<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Editing the own profile (design/daylight README "Edit your profile", page
 * player-edit): a breadcrumb, three sections whose fields each say
 * "optional" and why they are there, the current picture, "Save", and a
 * quiet Cancel link back to the own page.
 */
final class UserProfileEditPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel across requests: what a test saves lives only inside the
        // transaction rolled back on teardown.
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

    public function testThePlayerEditsTheirProfileInThreeSections(): void
    {
        $player = $this->persona('player1');
        $this->client->request('GET', '/login/test/player1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/edit', $player->id));

        self::assertResponseIsSuccessful();
        self::assertSame(['Players', 'player1', 'Edit'], $crawler->filter('nav.breadcrumb li')->each(fn (Crawler $li): string => $this->squash($li->text())));
        self::assertSame(sprintf('/users/%d/show', $player->id), $crawler->filter('nav.breadcrumb a')->eq(1)->attr('href'));
        self::assertSame('Edit your profile', $this->squash($crawler->filter('main h1')->text()));
        self::assertSame(['Where you are', 'Picture', 'About you'], $crawler->filter('form fieldset.form-section > legend')->each(fn (Crawler $l): string => $this->squash($l->text())));

        self::assertSame('Country optional', $this->label($crawler, 'user_edit_country'));
        self::assertSame('Shown with its flag on your profile, in your team’s roster, and in the player list.', $this->help($crawler, 'user_edit_country'));
        self::assertSame('Time zone optional', $this->label($crawler, 'user_edit_timezone'));
        self::assertSame('Others see your local time on your profile, so they know when to write to you.', $this->help($crawler, 'user_edit_timezone'));
        self::assertSame('Add a picture optional', $this->label($crawler, 'user_edit_avatar'));
        self::assertSame('JPEG, PNG or WEBP, up to 2 MB. Square pictures fit best.', $this->help($crawler, 'user_edit_avatar'));
        self::assertCount(0, $crawler->filter('#user_edit_removeAvatar'), 'no picture, nothing to remove');
        self::assertSame('Profile text optional', $this->label($crawler, 'user_edit_description'));
        self::assertSame('Plain text, shown as you type it. What you play, when you are around, what you are looking for.', $this->help($crawler, 'user_edit_description'));
        self::assertSame('The current picture. Without one, your initial stands in.', $this->squash($crawler->filter('.picture-field .form-help')->text()));

        self::assertSame('Save', $this->squash($crawler->filter('.form-actions button[type="submit"] .btn__label')->text()));
        $cancel = $crawler->filter('.form-actions a.btn--quiet');
        self::assertSame('Cancel', $this->squash($cancel->text()));
        self::assertSame(sprintf('/users/%d/show', $player->id), $cancel->attr('href'));
        self::assertCount(0, $crawler->filter('[name="user_edit[username]"], [name="user_edit[status]"], [name="user_edit[adminComments]"]'), 'no admin fields for a player');
    }

    public function testAPictureThatIsThereCanBeRemoved(): void
    {
        $player = $this->persona('player1');
        $player->avatarFilename = 'a-player.png';
        $this->entityManager->flush();
        $this->client->request('GET', '/login/test/player1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/edit', $player->id));

        self::assertSame('Replace the picture optional', $this->label($crawler, 'user_edit_avatar'));
        self::assertSame('Remove the current picture', $this->label($crawler, 'user_edit_removeAvatar'));
    }

    public function testAnAdminSeesTheirOwnSectionFirst(): void
    {
        $player = $this->persona('player1');
        $this->client->request('GET', '/login/test/admin1');

        $crawler = $this->client->request('GET', sprintf('/users/%d/edit', $player->id));

        self::assertResponseIsSuccessful();
        self::assertSame('Edit player', $this->squash($crawler->filter('main h1')->text()));
        self::assertSame(['Admin', 'Where you are', 'Picture', 'About you'], $crawler->filter('form fieldset.form-section > legend')->each(fn (Crawler $l): string => $this->squash($l->text())));
        $admin = $crawler->filter('form fieldset.form-section')->first();
        self::assertSame('Only admins see and change these fields.', $this->squash($admin->filter('.section-lede')->text()));

        self::assertSame('Username', $this->label($crawler, 'user_edit_username'));
        self::assertSame('Changing this will desync it from BZBB if locked.', $this->help($crawler, 'user_edit_username'));
        self::assertSame('Account status', $this->label($crawler, 'user_edit_status'));
        self::assertSame('With login disabled, the player cannot log in; their page and results stay.', $this->help($crawler, 'user_edit_status'));
        // Deleting has its own page, which asks first.
        self::assertSame(['Active', 'Login disabled'], $crawler->filter('#user_edit_status option')->each(fn (Crawler $o): string => $o->text()));
        self::assertSame('Admin comments optional', $this->label($crawler, 'user_edit_adminComments'));
        self::assertSame('6', $crawler->filter('#user_edit_adminComments')->attr('rows'));
        self::assertSame('Notes for other admins, such as earlier names.', $this->help($crawler, 'user_edit_adminComments'));
    }

    public function testTheProfileTextCanBeLeftEmpty(): void
    {
        $player = $this->persona('player1');
        $player->description = 'Plays in the evening.';
        $this->entityManager->flush();
        $this->client->request('GET', '/login/test/player1');
        $form = $this->client->request('GET', sprintf('/users/%d/edit', $player->id))->filter('form[name="user_edit"]')->form();
        $form['user_edit[description]'] = '';

        $this->client->submit($form);

        self::assertResponseRedirects(sprintf('/users/%d/show', $player->id));
        $this->entityManager->clear();
        self::assertSame('', $this->persona('player1')->description);
    }

    private function label(Crawler $crawler, string $id): string
    {
        return $this->squash($crawler->filter(sprintf('label[for="%s"]', $id))->text());
    }

    private function help(Crawler $crawler, string $id): string
    {
        $describedBy = (string) $crawler->filter('#' . $id)->attr('aria-describedby');
        self::assertNotSame('', $describedBy, $id . ' points to its hint');

        return $this->squash($crawler->filter('#' . explode(' ', $describedBy)[0])->text());
    }

    private function persona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertInstanceOf(UserEntity::class, $user);

        return $user;
    }

    private function squash(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
