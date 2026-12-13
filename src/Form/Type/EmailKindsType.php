<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\UserEmailEntity;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** What a player with a confirmed address wants e-mails about. */
final class EmailKindsType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => UserEmailEntity::class]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('kinds', MessageKindsType::class);
    }
}
