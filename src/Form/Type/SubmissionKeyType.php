<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Form\Extension\FieldErrorAttributesExtension;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * A one-time key for a form that creates something. Every form the server
 * hands out gets a new key. The same form sent twice (a double click, a retry
 * after an answer got lost) sends the same key and the same content, so the
 * second one is known as a repeat and stores nothing.
 *
 * What the entry stores is a hash of the key and what was sent (addTo()). A
 * page restored with Back still holds the key it was sent with; changed and
 * sent again, it is a new entry, not a repeat. Common practice compares the
 * content too, but refuses a changed request (the IETF draft answers 422,
 * section 2.7). A page restored with Back cannot ask for a new key, so here
 * the changed form is stored as a new entry instead.
 *
 * @link https://datatracker.ietf.org/doc/draft-ietf-httpapi-idempotency-key-header/
 * @link https://docs.stripe.com/api/idempotent_requests
 */
final class SubmissionKeyType extends AbstractType
{
    // 32 hex characters, as newKey() and addTo() write them, so it fits the column.
    private const string PATTERN = '/\A[0-9a-f]{32}\z/';

    /**
     * Adds the key to a form, as the field `submissionKey`, and makes it stand
     * for what was sent with it. Not for forms with a file field: an uploaded
     * file cannot be part of the hash.
     */
    public static function addTo(FormBuilderInterface $builder): void
    {
        $builder->add('submissionKey', self::class);
        $builder->addEventListener(FormEvents::PRE_SUBMIT, self::combineWithWhatWasSent(...));
    }

    private static function combineWithWhatWasSent(FormEvent $event): void
    {
        $sent = $event->getData();
        $key = is_array($sent) ? ($sent['submissionKey'] ?? null) : null;
        if (!is_string($key) || preg_match(self::PATTERN, $key) !== 1) {
            // The field's own check refuses it.
            return;
        }

        // The CSRF token may change on every send; it is not what was entered.
        // The CSRF check usually takes it out before this runs, but not in every order.
        $entered = $sent;
        unset($entered['submissionKey'], $entered[$event->getForm()->getConfig()->getOption('csrf_field_name', '_token')]);
        // A browser sending the form itself writes line breaks as CR LF, a script
        // as LF: a double click before and after the scripts loaded sends both.
        array_walk_recursive($entered, static function (mixed &$value): void {
            if (is_string($value)) {
                $value = str_replace(["\r\n", "\r"], "\n", $value);
            }
        });

        $sent['submissionKey'] = substr(hash('sha256', $key . serialize($entered)), 0, 32);
        $event->setData($sent);
    }

    public function getParent(): string
    {
        return HiddenType::class;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // A malformed key refuses the form instead of ending on an error page.
        // Every way it can be wrong means the same to the user (Daylight
        // "Refused as a whole"); the error goes to the summary on top.
        $resolver->setDefaults([
            'constraints' => [
                new NotBlank(message: FieldErrorAttributesExtension::REFUSED),
                new Regex(self::PATTERN, message: FieldErrorAttributesExtension::REFUSED),
            ],
            'invalid_message' => FieldErrorAttributesExtension::REFUSED,
        ]);
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            if ($event->getData() === null) {
                $event->setData(self::newKey());
            }
        });
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        // A refused key comes back as a new one, so sending the form again
        // works: a form opened before the key existed, for example.
        $key = $form->getData();
        if (!is_string($key) || preg_match(self::PATTERN, $key) !== 1) {
            $view->vars['value'] = self::newKey();
        }
    }

    private static function newKey(): string
    {
        return bin2hex(random_bytes(16));
    }
}
