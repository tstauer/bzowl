<?php

declare(strict_types=1);

namespace App\Tests\Form\Type;

use App\Form\Type\TeamCreateType;
use App\Form\Type\TeamEditType;
use App\Repository\TeamRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

/**
 * A description shows no pictures (docs/design/daylight.md "Pictures from
 * other sites"), so the hint under it offers none; it says the limit first and
 * shows what to type, as the reference's team edit page does.
 */
final class TeamDescriptionHintTest extends KernelTestCase
{
    private const string HINT = 'Up to 5,000 characters. Markdown works: **bold**, *italic*, lists, ### headings, > quotes, links.';

    public function testCreatingATeamTheHintOffersNoPictures(): void
    {
        $form = $this->forms()->create(TeamCreateType::class);

        self::assertSame(self::HINT, $this->hint($form));
    }

    public function testEditingATeamTheHintOffersNoPictures(): void
    {
        // A team from the fixtures: the captain's choices need a saved team.
        $team = static::getContainer()->get(TeamRepository::class)->findOneBy([]);
        self::assertNotNull($team, 'The test database must contain a team.');

        $form = $this->forms()->create(TeamEditType::class, $team);

        self::assertSame(self::HINT, $this->hint($form));
    }

    private function forms(): FormFactoryInterface
    {
        return static::getContainer()->get(FormFactoryInterface::class);
    }

    private function hint(FormInterface $form): string
    {
        return (string) $form->get('rawDescription')->getConfig()->getOption('help');
    }
}
