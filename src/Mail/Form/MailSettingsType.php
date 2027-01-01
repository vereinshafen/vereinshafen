<?php

namespace Vereinshafen\Mail\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Vereinshafen\Mail\Model\MailSettings;

/**
 * @extends AbstractType<MailSettings>
 */
final class MailSettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('host', TextType::class, ['label' => 'mail.settings.host'])
            ->add('port', IntegerType::class, ['label' => 'mail.settings.port'])
            ->add('username', TextType::class, [
                'label' => 'mail.settings.username',
                'required' => false,
                'help' => 'mail.settings.username_help'
            ])
            ->add('password', PasswordType::class, [
                'label' => 'mail.settings.password',
                'required' => false,
                'help' => 'mail.settings.password_help',
                'attr' => ['autocomplete' => 'new-password']
            ])
            ->add('sender', EmailType::class, [
                'label' => 'mail.settings.sender',
                'help' => 'mail.settings.sender_help'
            ])
            ->add('verifyCertificate', CheckboxType::class, [
                'label' => 'mail.settings.verify_certificate',
                'required' => false,
                'label_attr' => ['class' => 'checkbox-switch']
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MailSettings::class]);
    }
}
