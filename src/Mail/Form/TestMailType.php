<?php

namespace Vereinshafen\Mail\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractType<mixed>
 */
final class TestMailType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('recipient', EmailType::class, [
                'label' => 'mail.test.recipient',
                'constraints' => [
                    new NotBlank(message: 'mail.test.recipient_invalid'),
                    new Email(message: 'mail.test.recipient_invalid')
                ]
            ])
            ->add('submit', SubmitType::class, [
                'label' => 'mail.test.submit',
                'attr' => ['class' => 'btn btn-primary']
            ]);
    }
}
