<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\UserEmailEntity;
use App\Entity\UserEntity;
use App\Service\MailServer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;

/**
 * The pages about e-mail for private messages (docs/domain/messaging.md), with
 * a mail server set up. E-mails go to the null transport, which keeps them for
 * the assertions.
 */
abstract class EmailNotificationsTestCase extends WebTestCase
{
    protected const string PAGE = '/email-notifications';

    protected KernelBrowser $client;
    protected EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: the entities
        // created below live only inside the transaction rolled back on teardown.
        $this->client->disableReboot();
        static::getContainer()->set(MailServer::class, new MailServer('smtp://mail.test'));
        static::getContainer()->get('cache.rate_limiter')->clear();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    protected function persistUser(string $prefix = 'mail'): UserEntity
    {
        $user = new UserEntity();
        $user->username = $prefix . bin2hex(random_bytes(5));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }

    protected function logInAs(UserEntity $user): void
    {
        $this->client->request('GET', '/login/test/' . $user->username);
    }

    protected function emailOf(UserEntity $user): ?UserEmailEntity
    {
        $this->entityManager->clear();

        return $this->entityManager->find(UserEmailEntity::class, $user->id);
    }

    /** @param list<string> $kinds */
    protected function askForLink(string $address, array $kinds = ['personal', 'team', 'automatic']): Crawler
    {
        $form = $this->client->request('GET', self::PAGE)->selectButton('Send confirmation link')->form();

        return $this->client->request('POST', self::PAGE, [
            'email_start' => [
                'address' => $address,
                'kinds' => $kinds,
                '_token' => $form['email_start[_token]']->getValue(),
            ],
        ]);
    }

    /** The only e-mail the last request sent. */
    protected function sentEmail(): Email
    {
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }
}
