<?php

namespace Vereinshafen\Core\Tests\Validation;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;
use Vereinshafen\Core\Validation\InputRefusedException;
use Vereinshafen\Core\Validation\InputRules;

/** A service refuses input with the constraints of the form's field and the text the form shows for them. */
final class InputRulesTest extends KernelTestCase
{
    private const string FIELD = 'value';

    /**
     * The constraints (fresh per call), the type of the form's field, the value submitted to the form, the value given to the service.
     *
     * @return iterable<string, array{callable(): list<Constraint>, class-string<FormTypeInterface<mixed>>, string, mixed}>
     */
    public static function refusals(): iterable
    {
        yield 'NotBlank' => [static fn(): array => [new Assert\NotBlank()], TextType::class, '', ''];
        yield 'Length max' => [static fn(): array => [new Assert\Length(max: 5)], TextType::class, 'viel zu lang', 'viel zu lang'];
        yield 'Length min with its plural' => [static fn(): array => [new Assert\Length(min: 12)], TextType::class, 'kurz', 'kurz'];
        yield 'Email' => [static fn(): array => [new Assert\Email()], TextType::class, 'kein-at.example.org', 'kein-at.example.org'];
        yield 'Range' => [static fn(): array => [new Assert\Range(min: 1, max: 100)], IntegerType::class, '150', 150];
    }

    /**
     * @param callable(): list<Constraint>           $constraints
     * @param class-string<FormTypeInterface<mixed>> $type
     */
    #[Test]
    #[DataProvider('refusals')]
    public function SEC_24_SameMessageAsForm(callable $constraints, string $type, string $submitted, mixed $value): void
    {
        $form = self::form($type, $constraints());
        $form->submit([self::FIELD => $submitted]);
        $formTexts = self::texts($form->get(self::FIELD));
        self::assertNotEmpty($formTexts, 'The form does not refuse the value; the case is wrong.');

        $rules = self::rules();
        $refusal = self::refusalOf($rules, [self::FIELD => [$value, $constraints()]]);
        $messages = $refusal->of(self::FIELD);
        self::assertNotEmpty($messages, 'The refusal names no message for the field.');

        $serviceTexts = array_map($rules->text(...), $messages);
        self::assertSame($formTexts, $serviceTexts, 'The service refuses with another text than the form.');
        foreach ($serviceTexts as $text) {
            self::assertStringNotContainsString('{{', $text, 'The text keeps a placeholder.');
            self::assertStringNotContainsString('%count%', $text, 'The text keeps the plural count.');
        }

        $shown = self::form($type, [], withOther: true);
        $shown->submit([]);
        $atForm = new InputRefusedException([self::FIELD => $messages, 'unknown' => $messages]);
        $rules->onto($shown, $atForm);
        self::assertSame($serviceTexts, self::texts($shown->get(self::FIELD)), 'onto() does not put the refusal at its field.');
        self::assertSame($serviceTexts, self::texts($shown), 'onto() does not put the refusal of an unknown field at the form.');
        self::assertSame([], self::texts($shown->get('other')), 'onto() puts the refusal at another field.');
    }

    /**
     * @param class-string<FormTypeInterface<mixed>> $type
     * @param list<Constraint>                       $constraints
     *
     * @return FormInterface<mixed>
     */
    private static function form(string $type, array $constraints, bool $withOther = false): FormInterface
    {
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $factory);
        $builder = $factory->createNamedBuilder('probe', FormType::class, null, ['csrf_protection' => false])
            ->add(self::FIELD, $type, ['required' => false, 'constraints' => $constraints]);
        if ($withOther) {
            $builder->add('other', TextType::class, ['required' => false]);
        }

        return $builder->getForm();
    }

    /**
     * The texts of the errors of the form itself, not of its children.
     *
     * @param FormInterface<mixed> $form
     *
     * @return list<string>
     */
    private static function texts(FormInterface $form): array
    {
        $texts = [];
        foreach ($form->getErrors() as $error) {
            self::assertInstanceOf(FormError::class, $error);
            $texts[] = $error->getMessage();
        }

        return $texts;
    }

    /** @param array<string, array{mixed, list<Constraint>}> $fields */
    private static function refusalOf(InputRules $rules, array $fields): InputRefusedException
    {
        try {
            $rules->check($fields);
        } catch (InputRefusedException $refusal) {
            return $refusal;
        }
        self::fail('The service does not refuse the value.');
    }

    private static function rules(): InputRules
    {
        $rules = self::getContainer()->get(InputRules::class);
        self::assertInstanceOf(InputRules::class, $rules);

        return $rules;
    }
}
