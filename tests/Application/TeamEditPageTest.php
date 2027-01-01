<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\TeamEntity;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Editing a team, as the reference page team-edit draws it
 * (design/daylight/README.md "Team edit").
 */
final class TeamEditPageTest extends WebTestCase
{
    use RefusedAsAWholeAssertions;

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

    public function testTheBreadcrumbLeadsBackToTheTeam(): void
    {
        $crawler = $this->editPage();
        $team = $this->team();

        $crumbs = $crawler->filter('nav.breadcrumb li');
        self::assertSame(['Teams', $team->name, 'Edit'], $crumbs->each(static fn(Crawler $li): string => trim($li->text())));
        self::assertSame(
            ['/teams', sprintf('/teams/%d/show', $team->id)],
            $crawler->filter('nav.breadcrumb a')->each(static fn(Crawler $a): ?string => $a->attr('href')),
        );
        self::assertSame('page', $crumbs->last()->filter('[aria-current]')->attr('aria-current'));
    }

    public function testTheTitleNamesTheTeam(): void
    {
        $crawler = $this->editPage();

        self::assertSame(['Edit ' . $this->team()->name], $crawler->filter('h1')->each(static fn(Crawler $h): string => trim($h->text())));
    }

    public function testTheFormHasTheFourSectionsOfTheReference(): void
    {
        $crawler = $this->editPage();

        self::assertSame(
            ['Team', 'Joining', 'Picture', 'Description'],
            $crawler->filter('form[name="team_edit"] fieldset.form-section > legend')->each(static fn(Crawler $l): string => trim($l->text())),
        );
    }

    /**
     * Each field in its section, with the reference's label and hint; the
     * optional ones say so in words.
     *
     * @return iterable<string, array{string, string, string, ?string}>
     */
    public static function fields(): iterable
    {
        yield 'name' => ['Team', 'team_edit_name', 'Name', 'Up to 50 characters. It appears in the table and in every result.'];
        yield 'captain' => ['Team', 'team_edit_owner', 'Captain', 'Only members can be captain. The previous captain stays on the team as a member; everyone involved gets a message.'];
        yield 'picture' => ['Picture', 'team_edit_avatar', 'Add a picture optional', 'JPEG, PNG or WEBP, up to 2 MB. Square pictures fit best. Pictures are kept on this site, never loaded from another one.'];
        yield 'description' => ['Description', 'team_edit_rawDescription', 'About the team optional', 'Up to 5,000 characters. Markdown works: **bold**, *italic*, lists, # headings, > quotes, links.'];
    }

    #[DataProvider('fields')]
    public function testEachFieldHasTheReferencesLabelAndHint(string $section, string $id, string $label, ?string $hint): void
    {
        $crawler = $this->editPage();

        $fieldset = $crawler->filter('fieldset.form-section')->reduce(static fn(Crawler $f): bool => trim($f->filter('legend')->first()->text()) === $section);
        self::assertCount(1, $fieldset);
        self::assertCount(1, $fieldset->filter('#' . $id), sprintf('%s stands in the section %s', $id, $section));
        self::assertSame($label, trim($crawler->filter(sprintf('label[for="%s"]', $id))->text()));
        if ($hint === null) {
            self::assertCount(0, $crawler->filter(sprintf('#%s_help', $id)));
        } else {
            self::assertSame($hint, trim($crawler->filter(sprintf('#%s_help', $id))->text()));
        }
    }

    public function testThePictureSectionShowsTheCurrentPicture(): void
    {
        $crawler = $this->editPage();

        $section = $crawler->filter('fieldset.form-section')->reduce(static fn(Crawler $f): bool => trim($f->filter('legend')->first()->text()) === 'Picture');
        self::assertCount(1, $section->filter('.picture-field .team-avatar, .picture-field img'));
        self::assertSame('The current picture. Without one, the team’s initials stand in.', trim($section->filter('.picture-field .form-help')->text()));
    }

    public function testOnlyAPictureThatIsThereCanBeRemoved(): void
    {
        self::assertCount(0, $this->editPage()->filter('#team_edit_removeAvatar'));

        // A request leaves the entities of the one before behind.
        $team = $this->entityManager->find(TeamEntity::class, $this->team()->id);
        self::assertNotNull($team);
        $team->avatarFilename = 'a-team.png';
        $this->entityManager->flush();
        $crawler = $this->editPage();
        self::assertSame('Replace the picture optional', trim($crawler->filter('label[for="team_edit_avatar"]')->text()));
        self::assertSame('Remove the current picture', trim($crawler->filter('label[for="team_edit_removeAvatar"]')->text()));
        self::assertCount(0, $crawler->filter('#team_edit_removeAvatar_help'));
    }

    public function testThereIsNoLogoLink(): void
    {
        // Pictures stay on this site; the logo link went (the user, 2026-10-25).
        $crawler = $this->editPage();

        self::assertCount(0, $crawler->filter('[name="team_edit[logoUrl]"]'));
    }

    /**
     * @return iterable<string, array{bool, string}>
     */
    public static function joining(): iterable
    {
        yield 'public' => [true, 'Public'];
        yield 'invite only' => [false, 'Invite only'];
    }

    #[DataProvider('joining')]
    public function testJoiningIsTwoChoiceCardsWithTheTeamsOwnChecked(bool $public, string $checked): void
    {
        $this->team()->isPubliclyJoinable = $public;
        $this->entityManager->flush();

        $section = $this->section($this->editPage(), 'Joining');

        $cards = $section->filter('label.choice-card');
        self::assertSame(['Public', 'Invite only'], $cards->each(static fn(Crawler $c): string => trim($c->filter('.choice-card__title')->text())));
        self::assertSame(
            ['Any player without a team can join right away.', 'Players join when you invite them. Invitations expire after 14 days.'],
            $cards->each(static fn(Crawler $c): string => trim($c->filter('.choice-card__text')->text())),
        );
        self::assertSame(['radio', 'radio'], $cards->each(static fn(Crawler $c): ?string => $c->filter('input')->attr('type')));
        self::assertSame([$checked], $cards->reduce(static fn(Crawler $c): bool => $c->filter('input[checked]')->count() === 1)
            ->each(static fn(Crawler $c): string => trim($c->filter('.choice-card__title')->text())));
    }

    #[DataProvider('joining')]
    public function testSavingAChoiceSetsHowPlayersJoin(bool $public, string $choice): void
    {
        $this->team()->isPubliclyJoinable = !$public;
        $this->entityManager->flush();
        $crawler = $this->editPage();

        $form = $crawler->filter('form[name="team_edit"]')->form();
        $card = $this->section($crawler, 'Joining')->filter('label.choice-card')
            ->reduce(static fn(Crawler $c): bool => trim($c->filter('.choice-card__title')->text()) === $choice);
        $form['team_edit[isPubliclyJoinable]'] = (string) $card->filter('input')->attr('value');
        $this->client->submit($form);

        self::assertResponseRedirects();
        $saved = $this->entityManager->getRepository(TeamEntity::class)->find($this->team()->id);
        self::assertNotNull($saved);
        $this->entityManager->refresh($saved);
        self::assertSame($public, $saved->isPubliclyJoinable);
    }

    public function testSaveIsTheOneMainActionAndCancelAQuietLink(): void
    {
        $crawler = $this->editPage();

        $actions = $crawler->filter('form[name="team_edit"] .form-actions');
        $primary = $actions->filter('.btn--primary');
        self::assertCount(1, $primary);
        self::assertSame('button', $primary->nodeName());
        self::assertSame('Save', trim($primary->filter('.btn__label')->text()));
        $cancel = $actions->filter('a.btn--quiet');
        self::assertCount(1, $cancel);
        self::assertSame('Cancel', trim($cancel->text()));
        self::assertSame(sprintf('/teams/%d/show', $this->team()->id), $cancel->attr('href'));
        self::assertCount(0, $actions->filter('.btn--secondary'));
    }

    public function testATakenNameIsListedOnTopAsALinkToTheFieldWithItsLabelAndItsOwnMessage(): void
    {
        $taken = $this->otherTeam()->name;
        $form = $this->editPage()->filter('form[name="team_edit"]')->form();
        $form['team_edit[name]'] = $taken;
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        $summary = $crawler->filter('form[name="team_edit"] .alert--error');
        self::assertCount(1, $summary);
        self::assertSame('1 problem needs your attention', trim($summary->filter('.alert__title')->text()));
        $message = trim($crawler->filter('#team_edit_name_error1')->text());
        self::assertSame(sprintf('“%s” is already a team. Choose another name.', $taken), $message);
        $links = $summary->filter('a');
        self::assertSame(['Name: ' . $message], $links->each(static fn(Crawler $a): string => trim($a->text())));
        self::assertSame('#team_edit_name', $links->attr('href'));
    }

    public function testARefusedNameStaysInItsFieldAndThePageKeepsTheTeamsOwn(): void
    {
        $taken = $this->otherTeam()->name;
        $form = $this->editPage()->filter('form[name="team_edit"]')->form();
        $form['team_edit[name]'] = $taken;
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        $own = $this->entityManager->getConnection()->fetchOne('SELECT name FROM bzowl_team WHERE id = ?', [$this->team()->id]);
        self::assertNotSame($taken, $own);
        self::assertSame('Edit ' . $own, trim($crawler->filter('h1')->text()));
        self::assertStringContainsString('Edit ' . $own, $crawler->filter('title')->text());
        self::assertSame($own, trim($crawler->filter('nav.breadcrumb li')->eq(1)->text()));
        self::assertSame($taken, $crawler->filter('#team_edit_name')->attr('value'));
    }

    public function testARefusedNameLeavesTheTeamsOwnInitialsInThePictureBox(): void
    {
        $crawler = $this->editPage();
        $initials = trim($crawler->filter('.picture-field .team-avatar')->text());
        self::assertNotSame('', $initials);
        $form = $crawler->filter('form[name="team_edit"]')->form();
        $form['team_edit[name]'] = '';
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($initials, trim($crawler->filter('.picture-field .team-avatar')->text()));
    }

    public function testAFormRefusedAsAWholeSaysSoOnTop(): void
    {
        // The check that the form comes from this website refuses a send from elsewhere.
        $form = $this->editPage()->filter('form[name="team_edit"]')->form();
        $crawler = $this->client->submit($form, [], ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(422);
        self::assertRefusedAsAWhole($crawler, 'team_edit');
    }

    private function otherTeam(): TeamEntity
    {
        $team = new TeamEntity();
        $team->name = 'Taken ' . bin2hex(random_bytes(4));
        $this->entityManager->persist($team);
        $this->entityManager->flush();

        return $team;
    }

    private function section(Crawler $crawler, string $legend): Crawler
    {
        $section = $crawler->filter('fieldset.form-section')->reduce(static fn(Crawler $f): bool => trim($f->filter('legend')->first()->text()) === $legend);
        self::assertCount(1, $section);

        return $section;
    }

    private ?TeamEntity $team = null;

    private function editPage(): Crawler
    {
        $this->client->request('GET', '/login/test/teamleader1');
        self::assertResponseRedirects('/');

        $crawler = $this->client->request('GET', sprintf('/teams/%d/edit', $this->team()->id));
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * A team of teamleader1's own, with them as its captain and member.
     */
    private function team(): TeamEntity
    {
        if ($this->team === null) {
            $captain = static::getContainer()->get(UserRepository::class)->findOneBy(['username' => 'teamleader1']);
            self::assertNotNull($captain, 'The test database must contain the fixture persona "teamleader1".');
            $this->team = new TeamEntity($captain);
            $this->team->name = 'team-edit-page-' . bin2hex(random_bytes(4));
            $this->team->members->add($captain);
            $captain->team = $this->team;
            $this->entityManager->persist($this->team);
            $this->entityManager->flush();
        }

        return $this->team;
    }
}
