<?php

declare(strict_types=1);

namespace App\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;

/** Another address in place of the one entered before. */
final class EmailChangeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('address', EmailAddressType::class, [
            'label' => 'email.label.new_address',
            'help' => 'email.help.new_address',
        ]);
    }
}
