<?php

namespace Vereinshafen\Core\Setup;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The second page of the setup. Fields: first_name, last_name, email,
 * password[first], password[second]; buttons finish and skip. The option
 * `admin_email` is the address the member must not take.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class FirstMemberType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $adminEmail = mb_strtolower(trim((string) $options['admin_email']));
        $builder
            ->add('first_name', TextType::class, [
                'label' => 'setup.first_name',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 100)],
            ])
            ->add('last_name', TextType::class, [
                'label' => 'setup.last_name',
                'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 100)],
            ])
            ->add('email', EmailType::class, [
                'label' => 'setup.email',
                'constraints' => [
                    new Assert\NotBlank(),
                    new Assert\Email(),
                    new Assert\Length(max: 190),
                    new Assert\Callback(function (mixed $value, ExecutionContextInterface $context) use ($adminEmail): void {
                        if (is_string($value) && mb_strtolower(trim($value)) === $adminEmail) {
                            $context->buildViolation($this->translator->trans('setup.email_is_admin', [], 'core'))->addViolation();
                        }
                    }),
                ],
            ])
            ->add('password', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => $this->translator->trans('setup.password_mismatch', [], 'core'),
                'first_options' => ['label' => 'setup.password', 'attr' => ['autocomplete' => 'new-password']],
                'second_options' => ['label' => 'setup.password_repeat', 'attr' => ['autocomplete' => 'new-password']],
                'constraints' => [new Assert\NotBlank(), new Assert\Length(min: 12, max: 4096)],
            ])
            ->add('finish', SubmitType::class, ['label' => 'setup.finish'])
            ->add('skip', SubmitType::class, ['label' => 'setup.skip']);

        // The mismatch is reported on the repeated field itself; show it at the first input.
        $builder->get('password')->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $form = $event->getForm();
            foreach ($form->getErrors() as $error) {
                $form->get('first')->addError(new FormError($error->getMessage()));
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'core', 'admin_email' => '']);
        $resolver->setAllowedTypes('admin_email', 'string');
    }

    public function getBlockPrefix(): string
    {
        return 'first_member';
    }
}
