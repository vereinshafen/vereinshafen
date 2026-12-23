<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Fields: head and foot (formatted, without placeholders), logo (a new file, not saved with the form data), recipient (of the test mail, not saved).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class MailFrameType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('head', MailHtmlType::class, ['label' => 'mail.frame.head', 'required' => false])
            ->add('foot', MailHtmlType::class, ['label' => 'mail.frame.foot', 'required' => false])
            ->add('logo', FileType::class, ['label' => 'mail.frame.logo', 'required' => false, 'attr' => ['accept' => 'image/png,image/jpeg']])
            ->add('recipient', EmailType::class, ['label' => 'mail.recipient', 'empty_data' => '', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'core', 'allow_extra_fields' => true]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
