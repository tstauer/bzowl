<?php

declare(strict_types=1);

namespace App\Tests\Form\Type;

use App\Form\Type\SubmissionKeyType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Validator\ValidatorExtension;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\Validator\Validation;

/**
 * What a form stores is its one-time key together with what was sent: the
 * same form sent again with the same content is a repeat, while a form
 * changed after sending (restored with Back) is a new entry.
 */
final class SubmissionKeyTypeTest extends TestCase
{
    private const string KEY = '0123456789abcdef0123456789abcdef';

    private FormFactoryInterface $formFactory;

    protected function setUp(): void
    {
        $this->formFactory = Forms::createFormFactoryBuilder()
            ->addExtension(new ValidatorExtension(Validation::createValidator()))
            ->getFormFactory();
    }

    public function testTheSameKeyAndContentStoreTheSameKey(): void
    {
        $first = $this->storedKey(['submissionKey' => self::KEY, 'title' => 'Final']);
        $again = $this->storedKey(['submissionKey' => self::KEY, 'title' => 'Final']);

        self::assertSame($first, $again);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $first);
    }

    /** The CSRF token can change on every send; it is not what was entered. */
    public function testTheCsrfTokenDoesNotCount(): void
    {
        self::assertSame(
            $this->storedKey(['submissionKey' => self::KEY, 'title' => 'Final', '_token' => 'one']),
            $this->storedKey(['submissionKey' => self::KEY, 'title' => 'Final', '_token' => 'two']),
        );
    }

    /**
     * A form the browser sends itself writes line breaks as CR LF; sent by
     * script (before and after the scripts have loaded), they arrive as LF.
     * The same text must still be the same text.
     */
    public function testLineBreaksCountTheSameHoweverTheBrowserSendsThem(): void
    {
        self::assertSame(
            $this->storedKey(['submissionKey' => self::KEY, 'title' => "First line\r\nSecond line"]),
            $this->storedKey(['submissionKey' => self::KEY, 'title' => "First line\nSecond line"]),
        );
    }

    public function testOtherContentStoresAnotherKey(): void
    {
        self::assertNotSame(
            $this->storedKey(['submissionKey' => self::KEY, 'title' => 'Final']),
            $this->storedKey(['submissionKey' => self::KEY, 'title' => 'Semifinal']),
        );
    }

    public function testAnotherFormWithTheSameContentStoresAnotherKey(): void
    {
        self::assertNotSame(
            $this->storedKey(['submissionKey' => self::KEY, 'title' => 'Final']),
            $this->storedKey(['submissionKey' => str_repeat('ab', 16), 'title' => 'Final']),
        );
    }

    public function testAMalformedKeyIsRefused(): void
    {
        $form = $this->form();
        $form->submit(['submissionKey' => 'not a key', 'title' => 'Final']);

        self::assertFalse($form->isValid());
    }

    public function testEveryNewFormGetsItsOwnKey(): void
    {
        $one = $this->form()->createView()['submissionKey']->vars['value'];
        $two = $this->form()->createView()['submissionKey']->vars['value'];

        self::assertMatchesRegularExpression('/\A[0-9a-f]{32}\z/', $one);
        self::assertNotSame($one, $two);
    }

    /** @param array<string, string> $sent */
    private function storedKey(array $sent): string
    {
        $form = $this->form();
        $form->submit($sent);
        self::assertTrue($form->get('submissionKey')->isValid());

        return (string) $form->get('submissionKey')->getData();
    }

    private function form(): FormInterface
    {
        $builder = $this->formFactory->createBuilder(FormType::class, null, ['allow_extra_fields' => true]);
        $builder->add('title', TextType::class);
        SubmissionKeyType::addTo($builder);

        return $builder->getForm();
    }
}
