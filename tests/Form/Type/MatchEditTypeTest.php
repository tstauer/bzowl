<?php

declare(strict_types=1);

namespace App\Tests\Form\Type;

use App\Entity\MatchEntity;
use App\Entity\UserEntity;
use App\Form\Type\MatchEditType;
use App\Tests\Repository\DefaultTimezoneTrait;
use DateTimeImmutable;
use DateTimeZone;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;

/**
 * Referees enter the match time in UTC, the league time. The field says so, and the
 * stored moment must not move when the server runs with another default zone: a
 * shifted match time is a missed match.
 */
final class MatchEditTypeTest extends KernelTestCase
{
    use DefaultTimezoneTrait;

    private FormFactoryInterface $formFactory;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->formFactory = self::getContainer()->get('form.factory');
    }

    public function testTheEnteredTimeIsStoredAsThatMomentInUtc(): void
    {
        $this->useDefaultTimezone(self::FAR_FROM_UTC);

        $match = new MatchEntity(new UserEntity());
        $form = $this->formFactory->create(MatchEditType::class, $match, ['csrf_protection' => false]);
        // Only the timestamp matters here; the other fields keep their defaults.
        $form->submit(['timestamp' => '2026-09-26T23:30'], false);

        self::assertTrue($form->get('timestamp')->isSynchronized());
        self::assertSame(
            '2026-09-26T23:30:00+00:00',
            $match->timestamp->setTimezone(new DateTimeZone('UTC'))->format('c'),
        );
    }

    public function testTheStoredMomentIsShownBackInUtc(): void
    {
        $this->useDefaultTimezone(self::FAR_FROM_UTC);

        $match = new MatchEntity(new UserEntity());
        // Loaded dates come back in the zone named UTC (DATETIME_UTC_IMMUTABLE).
        $match->timestamp = new DateTimeImmutable('2026-09-26 23:30:00', new DateTimeZone('UTC'));
        $view = $this->formFactory->create(MatchEditType::class, $match, ['csrf_protection' => false])->createView();

        self::assertSame('2026-09-26T23:30', $view['timestamp']->vars['value']);
    }

    public function testAMissingTeamIsAnErrorOfTheTeamsNotOfTheWholeForm(): void
    {
        $form = $this->formFactory->create(MatchEditType::class, new MatchEntity(new UserEntity()), ['csrf_protection' => false]);
        $form->submit(['results' => [['score' => '1']]], false);

        $messages = static fn(iterable $errors): array => array_map(static fn($error) => $error->getMessage(), [...$errors]);
        // The page shows the teams' errors in their group; the whole form's errors it never shows.
        self::assertContains('A match must have exactly 2 teams.', $messages($form->get('results')->getErrors()));
        self::assertNotContains('A match must have exactly 2 teams.', $messages($form->getErrors()));
    }

    public function testTheFieldSaysItIsUtc(): void
    {
        $view = $this->formFactory->create(MatchEditType::class, new MatchEntity(new UserEntity()), ['csrf_protection' => false])->createView();
        $translator = self::getContainer()->get('translator');

        self::assertSame('Date and time (UTC)', $translator->trans($view['timestamp']->vars['label']));
        self::assertStringContainsString('in UTC', $translator->trans($view['timestamp']->vars['help']));
    }
}
