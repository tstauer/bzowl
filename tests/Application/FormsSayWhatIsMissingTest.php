<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\MatchEntity;
use App\Entity\MatchResultEntity;
use App\Entity\NewsEntity;
use App\Entity\ServerEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The website checks a form, not the browser: every problem at once, at its
 * field, in words that name the fix (docs/design/daylight.md "Errors at the
 * field"). So a field the browser used to ask for needs a check and a message
 * of its own here.
 */
final class FormsSayWhatIsMissingTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // One kernel across requests, so a save that slips through is rolled back.
        $this->client->disableReboot();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->entityManager->beginTransaction();
        $this->client->request('GET', '/login/test/admin1');
    }

    protected function tearDown(): void
    {
        $this->entityManager->rollback();
        $this->entityManager->close();
        parent::tearDown();
    }

    /** @return iterable<string, array{string, string}> */
    public static function pages(): iterable
    {
        yield 'new team' => ['/teams/create', 'team_create'];
        yield 'team' => ['/teams/{team}/edit', 'team_edit'];
        yield 'delete a team' => ['/teams/{team}/delete', 'team_delete'];
        yield 'new message' => ['/messages/create', 'message_edit'];
        yield 'player' => ['/users/{player}/edit', 'user_edit'];
        yield 'ban' => ['/users/{player}/ban', 'user_ban'];
        yield 'new entry' => ['/news/add', 'news_edit'];
        yield 'entry' => ['/news/{news}/edit', 'news_edit'];
        yield 'new server' => ['/servers/add', 'server_edit'];
        yield 'server' => ['/servers/{server}/edit', 'server_edit'];
        yield 'new match' => ['/matches/create', 'match_edit'];
        yield 'match' => ['/matches/{match}/edit', 'match_edit'];
        yield 'new page' => ['/pages/add', 'static_page_name'];
    }

    #[DataProvider('pages')]
    public function testTheBrowserLeavesTheCheckToTheWebsite(string $path, string $form): void
    {
        $crawler = $this->client->request('GET', $this->path($path));

        self::assertResponseIsSuccessful();
        self::assertSame('novalidate', $crawler->filter(sprintf('form[name="%s"]', $form))->attr('novalidate'));
    }

    /** @return iterable<string, array{string, string, array<string, string>, array<string, list<string>>}> */
    public static function refusedValues(): iterable
    {
        $date = ['timestamp' => ['Enter the date and time.']];
        yield 'new match without its date' => ['/matches/create', 'match_edit', ['timestamp' => ''], $date];
        yield 'match without its date' => ['/matches/{match}/edit', 'match_edit', ['timestamp' => ''], $date];
        yield 'score below zero' => ['/matches/{match}/edit', 'match_edit', ['results][0][score' => '-3'], ['results_0_score' => ['Use 0 or more.']]];
        yield 'score the database cannot hold' => ['/matches/{match}/edit', 'match_edit', ['results][0][score' => '99999999999'], ['results_0_score' => ['Use a smaller number.']]];
        foreach (['a part' => '1.5', 'twenty digits' => str_repeat('9', 20)] as $name => $score) {
            yield 'score of ' . $name => ['/matches/{match}/edit', 'match_edit', ['results][0][score' => $score], ['results_0_score' => ['Use a whole number, such as 4.']]];
        }
        $server = [
            'name' => ['Enter a name.'],
            'owner' => ['Enter the owner.'],
            'host' => ['Enter the host.'],
            'port' => ['Use a number from 1 to 65535.'],
        ];
        $empty = ['name' => ' ', 'owner' => '', 'host' => '', 'port' => ''];
        yield 'new server, empty' => ['/servers/add', 'server_edit', $empty, $server];
        yield 'server, emptied' => ['/servers/{server}/edit', 'server_edit', $empty, $server];
        yield 'port too high' => ['/servers/{server}/edit', 'server_edit', ['port' => '65536'], ['port' => ['Use a number from 1 to 65535.']]];
        yield 'port with a part' => ['/servers/{server}/edit', 'server_edit', ['port' => '1.5'], ['port' => ['Use a number from 1 to 65535.']]];
        $news = ['title' => ['Enter a title.'], 'rawContent' => ['Write the text.']];
        yield 'new entry, empty' => ['/news/add', 'news_edit', ['title' => '', 'rawContent' => ''], $news];
        yield 'entry, emptied' => ['/news/{news}/edit', 'news_edit', ['title' => '', 'rawContent' => ' '], $news];
        yield 'new team, empty' => ['/teams/create', 'team_create', ['name' => '', 'owner' => ''], [
            'name' => ['A team needs a name.'],
            'owner' => ['Choose a captain.'],
        ]];
        yield 'ban without a reason' => ['/users/{player}/ban', 'user_ban', ['length' => 'date', 'lastDay' => '9999-12-31'], [
            'reason' => ['Give a reason.'],
            'lastDay' => ['That is too far ahead. Choose “No end” instead.'],
        ]];
    }

    /**
     * @param array<string, string>       $values
     * @param array<string, list<string>> $errors the end of a field's id => its messages
     */
    #[DataProvider('refusedValues')]
    public function testARefusedFieldNamesTheFix(string $path, string $formName, array $values, array $errors): void
    {
        $form = $this->client->request('GET', $this->path($path))->filter(sprintf('form[name="%s"]', $formName))->form();
        foreach ($values as $field => $value) {
            $form[sprintf('%s[%s]', $formName, $field)] = $value;
        }

        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        foreach ($errors as $field => $messages) {
            $id = $formName . '_' . $field;
            self::assertSame('true', $crawler->filter('#' . $id)->attr('aria-invalid'), $id);
            self::assertSame($messages, $crawler->filter(sprintf('[id^="%s_error"]', $id))->each(static fn(Crawler $error): string => trim($error->text())), $id);
            self::assertCount(1, $crawler->filter(sprintf('#%s_errors a[href="#%s"]', $formName, $id)), 'the summary leads to ' . $id);
        }
    }

    /** What the database cannot hold ended on an error page. @return iterable<string, array{string, string, string, string, string}> */
    public static function tooLong(): iterable
    {
        $description = 'Shorten the text to 5,000 characters.';
        yield 'text of a new team' => ['/teams/create', 'team_create', 'rawDescription', str_repeat('a', 5001), $description];
        yield 'text of a team' => ['/teams/{team}/edit', 'team_edit', 'rawDescription', str_repeat('a', 5001), $description];
        yield 'subject' => ['/messages/create', 'message_edit', 'subject', str_repeat('ü', 256), 'Shorten the subject to 255 characters.'];
        yield 'title' => ['/news/add', 'news_edit', 'title', str_repeat('ü', 257), 'Shorten the title to 256 characters.'];
        yield 'author' => ['/news/add', 'news_edit', 'authorOverride', str_repeat('ü', 256), 'Shorten the name to 255 characters.'];
        // The database counts bytes here, and an umlaut has two.
        yield 'message' => ['/messages/create', 'message_edit', 'content', str_repeat('ü', 32768), 'Shorten the text. It is too long to be sent.'];
    }

    #[DataProvider('tooLong')]
    public function testATextTooLongToStoreIsRefusedAtItsField(string $path, string $formName, string $field, string $value, string $message): void
    {
        $form = $this->client->request('GET', $this->path($path))->filter(sprintf('form[name="%s"]', $formName))->form();
        $form[sprintf('%s[%s]', $formName, $field)] = $value;

        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$message], $crawler->filter(sprintf('[id^="%s_%s_error"]', $formName, $field))->each(static fn(Crawler $error): string => trim($error->text())));
    }

    #[TestWith([['name'], 'server_edit_name', 'Another server has this name. Choose another name.'])]
    #[TestWith([['host', 'port'], 'server_edit_host', 'Another server has this host and port. Change one of them.'])]
    public function testWhatAnotherServerHasIsRefusedAtItsField(array $fields, string $id, string $message): void
    {
        $other = $this->server();
        $path = $this->path('/servers/{server}/edit');
        $form = $this->client->request('GET', $path)->filter('form[name="server_edit"]')->form();
        foreach ($fields as $field) {
            $form[sprintf('server_edit[%s]', $field)] = (string) $other->{$field};
        }

        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$message], $crawler->filter('.form-error')->each(static fn(Crawler $error): string => trim($error->text())));
        self::assertCount(1, $crawler->filter('#' . $id . '_error1'));
    }

    /** The label the page shows, also in the summary: without a picture there is nothing to replace. */
    #[TestWith(['/teams/{team}/edit', 'team_edit'])]
    #[TestWith(['/users/{player}/edit', 'user_edit'])]
    public function testARefusedPictureIsNamedByTheLabelOfItsField(string $path, string $formName): void
    {
        $crawler = $this->sendATextAsPicture($this->path($path), $formName);

        self::assertResponseStatusCodeSame(422);
        $message = 'Choose a JPEG, PNG or WEBP picture.';
        self::assertStringStartsWith('Add a picture', trim($crawler->filter(sprintf('label[for="%s_avatar"]', $formName))->text()));
        self::assertSame(
            ['Add a picture: ' . $message],
            $crawler->filter(sprintf('#%s_errors a', $formName))->each(static fn(Crawler $link): string => trim($link->text())),
        );
    }

    public function testARefusedPictureOfANewTeamNamesTheKindsToo(): void
    {
        $crawler = $this->sendATextAsPicture('/teams/create', 'team_create');

        self::assertSame(['Choose a JPEG, PNG or WEBP picture.'], $crawler->filter('[id^="team_create_avatar_error"]')->each(static fn(Crawler $error): string => trim($error->text())));
    }

    private function sendATextAsPicture(string $path, string $formName): Crawler
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'picture');
        file_put_contents($file, 'No picture.');
        $form = $this->client->request('GET', $path)->filter(sprintf('form[name="%s"]', $formName))->form();
        $values = $form->getPhpValues();

        try {
            return $this->client->request('POST', $path, $values, [$formName => ['avatar' => new UploadedFile($file, 'notes.txt', 'text/plain', test: true)]]);
        } finally {
            @unlink($file);
        }
    }

    private function path(string $pattern): string
    {
        return preg_replace_callback('/\{(\w+)}/', fn(array $found): string => (string) match ($found[1]) {
            'team' => $this->team()->id,
            'player' => $this->persona('player1')->id,
            'match' => $this->match()->id,
            'server' => $this->server()->id,
            'news' => $this->news()->id,
            default => self::fail('No such row: ' . $found[1]),
        }, $pattern);
    }

    private function team(): TeamEntity
    {
        $captain = new UserEntity();
        $captain->username = 'captain-' . bin2hex(random_bytes(4));
        $this->entityManager->persist($captain);
        $team = new TeamEntity($captain);
        $team->name = 'Form test ' . bin2hex(random_bytes(4));
        $captain->team = $team;
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function match(): MatchEntity
    {
        $match = new MatchEntity($this->persona('referee1'));
        $match->timestamp = new DateTimeImmutable('2027-01-01 12:00:00');
        $match->duration = new DateInterval('PT30M');
        $teams = static::getContainer()->get(TeamRepository::class)->findBy([], ['id' => 'ASC'], 2);
        self::assertCount(2, $teams);
        foreach ($teams as $team) {
            $result = new MatchResultEntity();
            $result->team = $team;
            $match->addResult($result);
        }
        $this->entityManager->persist($match);
        $this->entityManager->flush();

        return $match;
    }

    private function server(): ServerEntity
    {
        $server = new ServerEntity();
        $server->name = 'Form test ' . bin2hex(random_bytes(4));
        $server->owner = 'league';
        $server->host = bin2hex(random_bytes(4)) . '.example.org';
        $this->entityManager->persist($server);
        $this->entityManager->flush();

        return $server;
    }

    private function news(): NewsEntity
    {
        $news = new NewsEntity();
        $news->title = 'Form test';
        $news->rawContent = 'A text.';
        $this->entityManager->persist($news);
        $this->entityManager->flush();

        return $news;
    }

    private function persona(string $username): UserEntity
    {
        $user = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => $username]);
        self::assertNotNull($user);

        return $user;
    }
}
