<?php

namespace Vereinshafen\User\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * @extends AbstractType<mixed>
 */
final class NewPasswordType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('password', RepeatedPasswordType::class, [
                'first_options' => ['label' => 'user.password.new', 'attr' => ['autofocus' => true]]
            ])
            ->add('submit', SubmitType::class, [
                'label' => 'user.password.new_submit',
                'attr' => ['class' => 'btn btn-primary w-100']
            ]);
    }
}
