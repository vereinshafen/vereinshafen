<?php

namespace Vereinshafen\Fixture\TestNotes;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Field: text.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class NoteType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('text', TextType::class, [
            'label' => 'note.text',
            'required' => false,
            'constraints' => [new NotBlank(message: $this->translator->trans('note.blank', [], 'testnotes')), new Length(max: 255, maxMessage: $this->translator->trans('note.long', [], 'testnotes'))],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'testnotes']);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
