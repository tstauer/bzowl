<?php

declare(strict_types=1);

namespace App\Tests\Form\Type;

use App\Form\Type\NewsEditType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;

/**
 * News show no pictures (docs/design/daylight.md "Pictures from other
 * sites"), so the hint under the text does not offer them.
 */
final class NewsEditTypeTest extends KernelTestCase
{
    public function testTheTextHintOffersNoPictures(): void
    {
        $form = static::getContainer()->get(FormFactoryInterface::class)->create(NewsEditType::class);

        $help = (string) $form->get('rawContent')->getConfig()->getOption('help');

        self::assertSame('Markdown formatting is supported: **bold**, *italic*, lists, headings, and links.', $help);
    }
}
