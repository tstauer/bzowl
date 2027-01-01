<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Entity\MessageEntity;
use App\Entity\TeamEntity;
use App\Entity\UserEntity;
use LogicException;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

final class MessageEditType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MessageEntity::class,
            // For forms that send a new message, so the same form sent twice delivers it once.
            'with_submission_key' => false,
        ]);
        $resolver->setAllowedTypes('with_submission_key', 'bool');
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['with_submission_key']) {
            SubmissionKeyType::addTo($builder);
        }

        // One "To" field for players and teams. The message keeps them apart
        // (addressedUsers, addressedTeams), so the field is not mapped
        // directly: the listeners below copy between the two.
        $builder
            ->add('recipients', RecipientAutocompleteType::class, [
                'label' => 'message.label.to',
                'help' => 'picker.recipient.hint',
                'mapped' => false,
            ])
            // An empty field stays an empty string, so the check below can
            // name it; null would not fit the message and end in an error page.
            ->add('subject', TextType::class, [
                'label' => 'message.label.subject',
                'attr' => ['maxlength' => 255],
                'empty_data' => '',
                'constraints' => [
                    new NotBlank(message: 'Enter a subject.'),
                    new Length(max: 255, maxMessage: 'Shorten the subject to {{ limit }} characters.'),
                ],
            ])
            ->add('content', TextareaType::class, [
                'label' => 'message.label.text',
                'attr' => ['maxlength' => 65535, 'rows' => 10],
                'empty_data' => '',
                'constraints' => [
                    new NotBlank(message: 'Write your message.'),
                    // The browser counts characters, the database bytes: an umlaut has two.
                    new Length(max: 65535, countUnit: Length::COUNT_BYTES, maxMessage: 'Shorten the text. It is too long to be sent.'),
                ],
            ]);

        // Chosen before the form opens (a reply, a "Send message" link).
        $builder->addEventListener(FormEvents::POST_SET_DATA, static function (FormEvent $event): void {
            $message = $event->getData();
            if ($message instanceof MessageEntity) {
                $event->getForm()->get('recipients')->setData([
                    ...$message->addressedUsers->getValues(),
                    ...$message->addressedTeams->getValues(),
                ]);
            }
        });

        // Chosen in the form.
        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $message = $event->getData();
            if (!$message instanceof MessageEntity) {
                return;
            }

            $message->addressedUsers->clear();
            $message->addressedTeams->clear();
            foreach ($event->getForm()->get('recipients')->getData() ?? [] as $recipient) {
                match (true) {
                    $recipient instanceof UserEntity => $message->addressedUsers->add($recipient),
                    $recipient instanceof TeamEntity => $message->addressedTeams->add($recipient),
                    default => throw new LogicException('A recipient is a player or a team.'),
                };
            }
        });
    }
}
