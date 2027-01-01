<?php

namespace Vereinshafen\User\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Vereinshafen\User\NewPassword;

/**
 * @extends AbstractType<mixed>
 */
final class SetupType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('club_name', TextType::class, [
                'label' => 'user.setup.club_name',
                'constraints' => [new NotBlank(), new Length(max: 100)],
                'attr' => ['autofocus' => true]
            ])
            ->add('email', EmailType::class, [
                'label' => 'user.setup.email',
                'constraints' => [new NotBlank(), new Email()],
                'attr' => ['autocomplete' => 'username']
            ])
            ->add('password', PasswordType::class, [
                'label' => 'user.setup.password',
                'help' => 'user.setup.password_help',
                'help_translation_parameters' => ['%min%' => NewPassword::MIN_LENGTH],
                'constraints' => NewPassword::constraints(),
                'attr' => ['autocomplete' => 'new-password']
            ])
            ->add('submit', SubmitType::class, [
                'label' => 'user.setup.submit',
                'attr' => ['class' => 'btn btn-primary w-100']
            ]);
    }
}
