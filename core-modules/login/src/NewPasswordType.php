<?php

namespace Vereinshafen\Login;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Security\AdminPassword;

/**
 * The new password twice, by the rule of the administrator's password.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class NewPasswordType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('password', RepeatedType::class, [
            'type' => PasswordType::class,
            'invalid_message' => $this->translator->trans('setup.password_mismatch', [], 'core'),
            'first_options' => ['label' => 'password.new', 'attr' => ['autocomplete' => 'new-password']],
            'second_options' => ['label' => 'password.new_repeat', 'attr' => ['autocomplete' => 'new-password']],
            'constraints' => [new Assert\NotBlank(), new Assert\Length(min: AdminPassword::MIN_LENGTH, max: 4096)],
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
}
