<?php

namespace Vereinshafen\Example;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Field: text.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class NoteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('text', TextType::class, [
            'label' => 'note.text',
            'required' => false,
            'constraints' => [new NotBlank(message: 'note.blank'), new Length(max: 255, maxMessage: 'note.long')],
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
