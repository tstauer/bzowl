<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Repository\MapAliasRepository;
use App\Repository\MatchRepository;
use App\Service\MapName;
use App\Service\MapRules;
use App\Service\NameFolding;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\DataMapperInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Traversable;

/**
 * The map of a match, or null: a list that fills itself from the maps of
 * earlier matches, so nobody has to maintain it, and a text field for a new
 * one. The page shows the text field only with "Another map…" (match.scss).
 */
final class MatchMapType extends AbstractType implements DataMapperInterface
{
    /** The answer "Another map…". No map is called so: MapName::clean() leaves no slash. */
    public const string ANOTHER = '/';

    public function __construct(
        private readonly MatchRepository $matches,
        private readonly MapAliasRepository $aliases,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // Required, or the name would say "optional" where it must be filled in.
        $resolver->setDefaults(['label' => false, 'required' => true]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'match.label.map_name',
                'help' => 'match.help.map_name',
                // A phone's keyboard leaves the name as it is typed.
                'attr' => ['autocapitalize' => 'none', 'autocorrect' => 'off', 'spellcheck' => 'false'],
                'constraints' => [
                    new Length(max: MapName::MAX_LENGTH, maxMessage: 'A map name can have at most {{ limit }} characters (this one has {{ value_length }}).'),
                    new Callback(self::validateNotForgotten(...)),
                ],
            ])
            ->setDataMapper($this)
            // PRE_SET_DATA, as the list also offers the map the match has.
            ->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event): void {
                $map = $event->getData();
                $rules = $this->aliases->rules();
                $event->getForm()->add('known', ChoiceType::class, [
                    'label' => 'match.label.map_field',
                    'required' => false,
                    'placeholder' => 'match.label.not_known',
                    'choices' => [...$this->names(is_string($map) ? $map : null, $rules), self::ANOTHER],
                    'choice_label' => fn(string $name): string => $name === self::ANOTHER ? $this->translator->trans('match.label.map_another') : $rules->resolve($name),
                    'choice_translation_domain' => false,
                ]);
            })
            ->addEventListener(FormEvents::PRE_SUBMIT, self::readAnswer(...));
    }

    public static function validateNotForgotten(?string $name, ExecutionContextInterface $context): void
    {
        $field = $context->getObject();
        assert($field instanceof FormInterface);
        if ($name === null && $field->getParent()?->get('known')->getData() === self::ANOTHER) {
            $context->addViolation('Enter the name of the map, or choose “Not known”.');
        }
    }

    /**
     * Each map once, however it is written, by the alphabet. The match keeps its
     * own spelling, or a name that counts as another (MapRules), so saving the
     * form unchanged changes nothing.
     *
     * @return list<string>
     */
    private function names(?string $own, MapRules $rules): array
    {
        $names = [];
        foreach ($this->matches->findMaps() as $name) {
            $name = $rules->resolve($name);
            $names[NameFolding::fold($name)] = $name;
        }
        if ($own !== null) {
            $names[NameFolding::fold($rules->resolve($own))] = $own;
        }
        ksort($names, SORT_STRING);

        return array_values($names);
    }

    private static function readAnswer(FormEvent $event): void
    {
        $sent = $event->getData();
        $known = is_array($sent) ? $sent['known'] ?? '' : null;
        $name = is_array($sent) ? $sent['name'] ?? '' : null;
        if (!is_string($known) || !is_string($name)) {
            // The fields' own checks refuse it.
            return;
        }

        $offered = $event->getForm()->get('known')->getConfig()->getOption('choices');
        $event->setData(match (true) {
            // Cleaned before its length is checked.
            $known === self::ANOTHER => ['known' => $known, 'name' => MapName::clean($name)],
            // A text left in the hidden field counts for nothing, and must not stop the saving.
            $known === '' || in_array($known, $offered, true) => ['known' => $known, 'name' => ''],
            // Its last match was corrected since the page was opened: still what the referee chose.
            default => ['known' => self::ANOTHER, 'name' => MapName::clean($known)],
        });
    }

    public function mapDataToForms(mixed $viewData, Traversable $forms): void
    {
        iterator_to_array($forms)['known']->setData($viewData);
    }

    public function mapFormsToData(Traversable $forms, mixed &$viewData): void
    {
        $forms = iterator_to_array($forms);
        $known = $forms['known']->getData();
        $viewData = $known === self::ANOTHER ? $forms['name']->getData() : $known;
    }
}
