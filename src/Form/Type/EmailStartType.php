<?php

declare(strict_types=1);

namespace App\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;

/** A player without an address enters one, and says what they want e-mails about. */
final class EmailStartType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('address', EmailAddressType::class)
            ->add('kinds', MessageKindsType::class);
    }
}
