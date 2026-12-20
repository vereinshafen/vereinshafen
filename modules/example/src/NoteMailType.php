<?php

namespace Vereinshafen\Example;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Field: recipient.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class NoteMailType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('recipient', TextType::class, [
            'label' => 'mail.recipient',
            'required' => false,
            'constraints' => [new NotBlank(message: $this->translator->trans('mail.blank', [], 'example'))],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'example']);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
