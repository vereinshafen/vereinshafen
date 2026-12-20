<?php

namespace Vereinshafen\MassMail;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Field: keep_days.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class MailingSettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('keep_days', IntegerType::class, ['label' => 'settings.keep_days', 'required' => false, 'constraints' => [new Assert\Range(min: 0, max: 3650)]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'mass_mail']);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
