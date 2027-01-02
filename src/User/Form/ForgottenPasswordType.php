<?php

namespace Vereinshafen\User\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractType<mixed>
 */
final class ForgottenPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class, [
                'label' => 'user.login.email',
                'constraints' => [new NotBlank(), new Email()],
                'attr' => ['autocomplete' => 'username', 'autofocus' => true]
            ])
            ->add('submit', SubmitType::class, [
                'label' => 'user.password.forgotten_submit',
                'attr' => ['class' => 'btn btn-primary w-100']
            ]);
    }
}
