<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Fields: host, port, encryption, user, password, from_address, from_name, verify_certificate, limit_count, limit_period, keep_sent_days. An empty password keeps the stored one.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class MailSettingsType extends AbstractType
{
    public const int DEFAULT_PORT = 587;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $rules = MailSettingsStore::constraints();
        $builder
            ->add('host', TextType::class, ['label' => 'mail.settings.host', 'empty_data' => '', 'constraints' => $rules['host']])
            ->add('port', IntegerType::class, ['label' => 'mail.settings.port', 'constraints' => $rules['port']])
            ->add('encryption', EnumType::class, [
                'label' => 'mail.settings.encryption',
                'class' => MailEncryption::class,
                'choice_label' => static fn(MailEncryption $case): string => 'mail.settings.encryptions.' . $case->value,
            ])
            ->add('user', TextType::class, ['label' => 'mail.settings.user', 'required' => false, 'empty_data' => '', 'attr' => ['autocomplete' => 'off']])
            ->add('password', PasswordType::class, ['label' => 'mail.settings.password', 'required' => false, 'empty_data' => '', 'attr' => ['autocomplete' => 'new-password']])
            ->add('from_address', EmailType::class, ['label' => 'mail.settings.from_address', 'empty_data' => '', 'constraints' => $rules['from_address']])
            ->add('from_name', TextType::class, ['label' => 'mail.settings.from_name', 'required' => false, 'empty_data' => '', 'constraints' => $rules['from_name']])
            ->add('verify_certificate', CheckboxType::class, ['label' => 'mail.settings.verify_certificate', 'required' => false])
            ->add('limit_count', IntegerType::class, ['label' => 'mail.settings.limit_count', 'required' => false, 'constraints' => $rules['limit_count']])
            ->add('limit_period', EnumType::class, [
                'label' => 'mail.settings.limit_period',
                'class' => MailLimitPeriod::class,
                'choice_label' => static fn(MailLimitPeriod $case): string => 'mail.settings.periods.' . $case->value,
            ])
            ->add('keep_sent_days', IntegerType::class, ['label' => 'mail.settings.keep_sent_days', 'required' => false, 'constraints' => $rules['keep_sent_days']]);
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
