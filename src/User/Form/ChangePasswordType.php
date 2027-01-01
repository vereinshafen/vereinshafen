<?php

namespace Vereinshafen\User\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;

/**
 * @extends AbstractType<mixed>
 */
final class ChangePasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('current', PasswordType::class, [
                'label' => 'user.password.current',
                'constraints' => [new UserPassword(message: 'user.password.wrong_current')],
                'attr' => ['autocomplete' => 'current-password', 'autofocus' => true]
            ])
            ->add('password', RepeatedPasswordType::class)
            ->add('submit', SubmitType::class, [
                'label' => 'user.password.new_submit',
                'attr' => ['class' => 'btn btn-primary']
            ]);
    }
}
