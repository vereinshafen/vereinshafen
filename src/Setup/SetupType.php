<?php

namespace Vereinshafen\Core\Setup;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Fields: club_name, email, password[first], password[second].
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class SetupType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('club_name', TextType::class, [
                'label' => 'setup.club_name',
                'constraints' => AdminSetup::constraints()['club_name'],
            ])
            ->add('email', EmailType::class, [
                'label' => 'setup.email',
                'constraints' => AdminSetup::constraints()['email'],
            ])
            ->add('password', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => $this->translator->trans('setup.password_mismatch', [], 'core'),
                'first_options' => ['label' => 'setup.password', 'attr' => ['autocomplete' => 'new-password']],
                'second_options' => ['label' => 'setup.password_repeat', 'attr' => ['autocomplete' => 'new-password']],
                'constraints' => AdminSetup::constraints()['password'],
            ]);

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
        $resolver->setDefaults(['translation_domain' => 'core']);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
