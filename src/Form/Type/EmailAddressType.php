<?php

declare(strict_types=1);

namespace App\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Sequentially;

/** The address a confirmation link goes to. */
final class EmailAddressType extends AbstractType
{
    private const string MESSAGE = 'Enter a full e-mail address, like name@example.org.';

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => 'email.label.address',
            'help' => 'email.help.address',
            'attr' => ['autocomplete' => 'email'],
            'constraints' => [new Sequentially([
                new NotBlank(message: self::MESSAGE),
                new Length(max: 254, maxMessage: self::MESSAGE),
                // The browser's rule, then the mail library's: neither covers the other.
                new Email(message: self::MESSAGE, mode: Email::VALIDATION_MODE_HTML5),
                new Email(message: self::MESSAGE, mode: Email::VALIDATION_MODE_STRICT),
            ])],
        ]);
    }

    public function getParent(): string
    {
        return EmailType::class;
    }
}
