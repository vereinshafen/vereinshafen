<?php

namespace Vereinshafen\User\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Vereinshafen\User\NewPassword;

/**
 * @extends AbstractType<mixed>
 */
final class NewPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('password', PasswordType::class, [
                'label' => 'user.password.new',
                'help' => 'setup.password_help',
                'help_translation_parameters' => ['%min%' => NewPassword::MIN_LENGTH],
                'constraints' => [new NewPassword()],
                'attr' => ['autocomplete' => 'new-password', 'autofocus' => true]
            ])
            ->add('submit', SubmitType::class, [
                'label' => 'user.password.new_submit',
                'attr' => ['class' => 'btn btn-primary w-100']
            ]);
    }
}
