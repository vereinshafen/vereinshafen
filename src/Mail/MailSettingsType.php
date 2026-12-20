<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Fields: host, port, encryption, user, password, from_address, from_name. An empty password keeps the stored one.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class MailSettingsType extends AbstractType
{
    public const int DEFAULT_PORT = 587;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('host', TextType::class, ['label' => 'mail.settings.host', 'empty_data' => '', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 255)]])
            ->add('port', IntegerType::class, ['label' => 'mail.settings.port', 'constraints' => [new Assert\NotBlank(), new Assert\Range(min: 1, max: 65535)]])
            ->add('encryption', EnumType::class, [
                'label' => 'mail.settings.encryption',
                'class' => MailEncryption::class,
                'choice_label' => static fn(MailEncryption $case): string => 'mail.settings.encryptions.' . $case->value,
            ])
            ->add('user', TextType::class, ['label' => 'mail.settings.user', 'required' => false, 'empty_data' => '', 'attr' => ['autocomplete' => 'off']])
            ->add('password', PasswordType::class, ['label' => 'mail.settings.password', 'required' => false, 'empty_data' => '', 'attr' => ['autocomplete' => 'new-password']])
            ->add('from_address', EmailType::class, ['label' => 'mail.settings.from_address', 'empty_data' => '', 'constraints' => [new Assert\NotBlank(), new Assert\Email()]])
            ->add('from_name', TextType::class, ['label' => 'mail.settings.from_name', 'required' => false, 'empty_data' => '', 'constraints' => [new Assert\Length(max: 255)]]);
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
