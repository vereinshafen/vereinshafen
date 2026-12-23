<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Fields: subject, body (formatted, with the placeholders of the template), recipient (of the test mail, not saved).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class MailTemplateType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('subject', TextType::class, ['label' => 'mail.template.subject', 'empty_data' => '', 'constraints' => [new Assert\NotBlank(), new Assert\Length(max: 255)]])
            ->add('body', MailHtmlType::class, ['label' => 'mail.template.body', 'placeholders' => $options['placeholders'], 'constraints' => [new Assert\NotBlank()]])
            ->add('recipient', EmailType::class, ['label' => 'mail.recipient', 'empty_data' => '', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'core', 'placeholders' => [], 'allow_extra_fields' => true]);
        $resolver->setAllowedTypes('placeholders', 'array');
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
