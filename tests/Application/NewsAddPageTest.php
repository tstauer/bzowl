<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\NewsEntity;
use App\Entity\UserEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;

/**
 * The same new-entry form sent twice (a double click, a retry after a lost
 * answer) stores the entry once: the list would show it twice otherwise.
 */
final class NewsAddPageTest extends WebTestCase
{
    use RefusedAsAWholeAssertions;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel (and DBAL connection) across requests: the entries created
        // below live only inside the transaction rolled back on teardown.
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

    /** The labels were the names of the properties ("Raw content", "Author override"). */
    public function testTheFieldsSayWhatTheyAreFor(): void
    {
        $this->logInAs('admin1');
        $page = $this->client->request('GET', '/news/add');

        self::assertSame(
            ['Title', 'Text', 'Author optional'],
            $page->filter('form[name="news_edit"] label')->each(static fn(Crawler $label): string => trim((string) preg_replace('/\s+/', ' ', $label->text()))),
        );
        self::assertSame('Shown as the author. Without it, the callsign of whoever added the entry.', trim($page->filter('#news_edit_authorOverride_help')->text()));
    }

    public function testAddingTheSameEntryTwiceStoresItOnce(): void
    {
        $this->logInAs('admin1');
        $form = $this->newEntryForm('Added once');

        $this->client->submit($form);
        self::assertResponseRedirects('/news');
        $this->client->submit($form);

        self::assertResponseRedirects('/news');
        self::assertSame(1, $this->countEntries('Added once'));
    }

    /**
     * A page restored with Back still holds the key it was sent with. With a
     * new text it is no repeat: that entry is added, once.
     */
    public function testTheSameFormWithANewTextAddsTheNewEntry(): void
    {
        $this->logInAs('admin1');
        $form = $this->newEntryForm('Added, then changed');
        $this->client->submit($form);

        $form['news_edit[rawContent]'] = 'A second thought.';
        $this->client->submit($form);
        $this->client->submit($form);

        self::assertResponseRedirects('/news');
        self::assertSame(2, $this->countEntries('Added, then changed'));
    }

    public function testEachNewEntryFormStoresItsOwnEntry(): void
    {
        $this->logInAs('admin1');
        $one = $this->newEntryForm('Added twice on purpose');
        $two = $this->newEntryForm('Added twice on purpose');

        $this->client->submit($one);
        $this->client->submit($two);

        self::assertSame(2, $this->countEntries('Added twice on purpose'));
    }

    /**
     * Two requests with the same form at the same moment both look before
     * either has stored. The database keeps one.
     */
    public function testTheSameEntrySentAtTheSameMomentIsStoredOnce(): void
    {
        $this->logInAs('admin1');
        $form = $this->newEntryForm('Added at the same moment');
        $other = OtherRequestStoresFirst::before($this->entityManager, NewsEntity::class, 'bzowl_news', [
            'title' => 'Added at the same moment',
            'author_id' => $this->persona('admin1')->id,
            'content' => '<p>Added by the other request.</p>',
            'raw_content' => 'Added by the other request.',
            'page' => 'news',
            'created_at' => '2027-02-01 12:00:00',
        ]);

        $this->client->submit($form);

        self::assertNotNull($other->id, 'The other request must have stored its entry.');
        self::assertResponseRedirects('/news');
        self::assertSame(1, $this->countEntries('Added at the same moment'));
    }

    public function testEditingAnEntryNeitherShowsNorChangesItsKey(): void
    {
        $news = new NewsEntity();
        $news->title = 'Edited entry';
        $news->rawContent = 'Before.';
        $news->submissionKey = str_repeat('cd', 16);
        $this->entityManager->persist($news);
        $this->entityManager->flush();
        $this->logInAs('admin1');

        $form = $this->client->request('GET', sprintf('/news/%d/edit', $news->id))->filter('form[name="news_edit"]')->form();
        self::assertFalse($form->has('news_edit[submissionKey]'));
        $form['news_edit[rawContent]'] = 'After.';
        $this->client->submit($form);

        self::assertResponseRedirects('/news');
        self::assertSame(str_repeat('cd', 16), $this->entityManager->getConnection()->fetchOne(
            'SELECT submission_key FROM bzowl_news WHERE id = ?',
            [$news->id],
        ));
    }

    /**
     * The whole-form error was Symfony's "This value should not be blank." in
     * a list; now it is the summary on top, once (Daylight "Refused as a whole").
     */
    public function testAMalformedKeyIsExplainedOnceAtTheTop(): void
    {
        $this->logInAs('admin1');
        $values = $this->newEntryForm('Refused at first')->getPhpValues();
        unset($values['news_edit']['submissionKey']);

        $crawler = $this->client->request('POST', '/news/add', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertRefusedAsAWhole($crawler, 'news_edit');
        self::assertCount(1, $crawler->filter('.alert--error'));
        self::assertStringNotContainsString('This value should not be blank.', $crawler->text());
        self::assertSame(0, $this->countEntries('Refused at first'));
    }

    /**
     * Symfony marks the pages of logged-in users private already; this guards
     * the HTTP caching planned for later.
     */
    public function testTheNewEntryFormIsNotForSharedCaches(): void
    {
        $this->logInAs('admin1');

        $this->client->request('GET', '/news/add');

        self::assertResponseIsSuccessful();
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('private'));
    }

    private function newEntryForm(string $title): Form
    {
        $form = $this->client->request('GET', '/news/add')->filter('form[name="news_edit"]')->form();
        $form['news_edit[title]'] = $title;
        $form['news_edit[rawContent]'] = 'Sent by this request.';

        return $form;
    }

    private function countEntries(string $title): int
    {
        return (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM bzowl_news WHERE title = ?',
            [$title],
        );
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
