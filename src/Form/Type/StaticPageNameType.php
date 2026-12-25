<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Dto\StaticPageViewData;
use App\Service\StaticPageAddressChecker;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** The name and the address of a page the league writes itself (App\Controller\StaticPageController). */
final class StaticPageNameType extends AbstractType
{
    private const int MAX_LENGTH = 100;

    public function __construct(private readonly StaticPageAddressChecker $addressChecker)
    {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            // The page to rename, null for a new one.
            'page' => null,
            // Else the browser offers the admin's own name and postal address.
            'attr' => ['class' => 'sectioned-form', 'novalidate' => 'novalidate', 'autocomplete' => 'off'],
        ]);
        $resolver->setAllowedTypes('page', [StaticPageViewData::class, 'null']);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $page = $options['page'];
        $isFixed = $page?->isFixed() ?? false;
        $builder->add('title', TextType::class, [
            'label' => 'common.label.name',
            'help' => $isFixed ? 'static_page.help.name_fixed' : 'static_page.help.name',
            'help_translation_parameters' => $isFixed ? ['address' => $page->address] : [],
            'data' => $page?->title,
            'constraints' => [
                new NotBlank(message: 'A page needs a name.'),
                new Length(max: self::MAX_LENGTH, maxMessage: 'A page name can have at most {{ limit }} characters (this one has {{ value_length }}).'),
            ],
        ]);
        if ($isFixed) {
            return;
        }

        $own = $page === null ? null : self::withoutSlashes($page->address);
        $builder->add('address', TextType::class, [
            'label' => 'static_page.label.address',
            'help' => $page === null ? 'static_page.help.address' : 'static_page.help.address_change',
            'help_translation_parameters' => $page === null ? [] : ['address' => $page->address],
            'data' => $own,
            'constraints' => [new Callback(
                fn(string $address, ExecutionContextInterface $context) => $this->checkAddress($address, $own, $context),
            )],
        ]);
        // The slashes at the ends are ours to add, but typing them is no mistake.
        $builder->get('address')->addModelTransformer(new CallbackTransformer(
            static fn(?string $address): string => $address ?? '',
            static fn(?string $typed): string => self::withoutSlashes($typed ?? ''),
        ));
    }

    private function checkAddress(string $address, ?string $own, ExecutionContextInterface $context): void
    {
        // One of the old website may have characters a new one may not.
        if ($address === $own) {
            return;
        }
        $length = mb_strlen($address);
        $error = match (true) {
            $address === '' => 'A page needs an address.',
            $length > self::MAX_LENGTH => sprintf('An address can have at most %d characters (this one has %d).', self::MAX_LENGTH, $length),
            preg_match('/^[a-z0-9][a-z0-9-]*$/iD', $address) !== 1 => 'Use only letters from A to Z, digits, and hyphens, such as “Map-list”.',
            $this->addressChecker->isTaken($address, $own) => sprintf('“%s” is already an address of this website. Choose another one.', $address),
            default => null,
        };
        if ($error !== null) {
            $context->addViolation($error);
        }
    }

    private static function withoutSlashes(string $address): string
    {
        return trim($address, '/ ');
    }
}
