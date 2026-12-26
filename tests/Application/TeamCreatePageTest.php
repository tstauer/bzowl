<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Repository\TeamRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A new team is entered in the same sections as it is edited later
 * (design/daylight page team-edit; TeamEditPageTest).
 */
final class TeamCreatePageTest extends WebTestCase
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

    public function testTheHeadAndTheSections(): void
    {
        $crawler = $this->page();

        self::assertSame('/teams', $crawler->filter('nav.breadcrumb a')->attr('href'));
        self::assertSame('New team', trim($crawler->filter('nav.breadcrumb [aria-current="page"]')->text()));
        self::assertSame('Create a team', trim($crawler->filter('main h1')->text()));
        self::assertSame(
            ['Team', 'Joining', 'Picture', 'Description'],
            $crawler->filter('form[name="team_create"] fieldset.form-section > legend')->each(static fn(Crawler $l): string => trim($l->text())),
        );
    }

    /** @return iterable<string, array{string, string, string, ?string}> */
    public static function fields(): iterable
    {
        yield 'name' => ['Team', 'name', 'Name', 'Up to 50 characters. It appears in the table and in every result.'];
        yield 'captain' => ['Team', 'owner', 'Captain', null];
        yield 'picture' => ['Picture', 'avatar', 'Team picture optional', 'JPEG, PNG or WEBP, up to 2 MB. Square pictures fit best. Pictures are kept on this site, never loaded from another one.'];
        yield 'description' => ['Description', 'rawDescription', 'About the team optional', 'Up to 5,000 characters. Markdown works: **bold**, *italic*, lists, ### headings, > quotes, links.'];
    }

    #[DataProvider('fields')]
    public function testEachFieldHasItsLabelAndHint(string $section, string $field, string $label, ?string $hint): void
    {
        $crawler = $this->page();
        $id = 'team_create_' . $field;

        $fieldset = $crawler->filter('fieldset.form-section')->reduce(static fn(Crawler $f): bool => trim($f->filter('legend')->first()->text()) === $section);
        self::assertCount(1, $fieldset->filter('#' . $id));
        self::assertSame($label, trim($crawler->filter(sprintf('label[for="%s"]', $id))->text()));
        self::assertSame($hint === null ? [] : [$hint], $crawler->filter(sprintf('#%s_help', $id))->each(static fn(Crawler $h): string => trim($h->text())));
    }

    /**
     * The name starts empty, so nobody founds "think of a good name" by
     * accident; the old default stays as the field's placeholder (the user,
     * 2026-12-17).
     */
    public function testTheNameStartsEmptyWithItsPlaceholder(): void
    {
        $name = $this->page()->filter('#team_create_name');

        self::assertSame('', (string) $name->attr('value'));
        self::assertSame('think of a good name', $name->attr('placeholder'));
    }

    /** Pictures stay on this site, as when editing (the user, 2026-10-25). */
    public function testThereIsNoLogoLink(): void
    {
        self::assertCount(0, $this->page()->filter('[name="team_create[logoUrl]"]'));
    }

    /** Before, the box had to be ticked, so a browser refused every invite-only team. */
    public function testANewTeamCanBeInviteOnly(): void
    {
        $crawler = $this->page();
        self::assertSame(['Public', 'Invite only'], $crawler->filter('.choice-card .choice-card__title')->each(static fn(Crawler $t): string => trim($t->text())));
        self::assertSame('public', $crawler->filter('.choice-card input[checked]')->attr('value'));

        $name = 'create-page-' . bin2hex(random_bytes(6));
        $form = $crawler->selectButton('Create team')->form();
        $form['team_create[name]'] = $name;
        $form['team_create[isPubliclyJoinable]'] = 'invite';
        $this->client->submit($form);

        $team = static::getContainer()->get(TeamRepository::class)->findOneBy(['name' => $name]);
        self::assertNotNull($team);
        self::assertFalse($team->isPubliclyJoinable);
        self::assertSame(static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'teamleader1'])?->id, $team->owner?->id, 'whoever creates it is the captain unless they pick another');
    }

    private function page(): Crawler
    {
        $this->client->request('GET', '/login/test/teamleader1');
        $crawler = $this->client->request('GET', '/teams/create');
        self::assertResponseIsSuccessful();

        return $crawler;
    }
}
