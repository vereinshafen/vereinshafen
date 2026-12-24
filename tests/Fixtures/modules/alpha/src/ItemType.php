<?php

namespace Vereinshafen\Fixture\Alpha;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Fields: name; code, count and note, all optional, each refusing one value
 * with a message passed as a key of the domain alpha (code), as a key in
 * invalid_message (count) or as a text translated beforehand (note).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ItemType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, ['label' => 'name']);
        $builder->add('code', TextType::class, [
            'label' => 'code',
            'required' => false,
            'constraints' => [new Assert\NotEqualTo(value: 'falsch', message: 'refused.code')],
        ]);
        $builder->add('count', IntegerType::class, [
            'label' => 'count',
            'required' => false,
            'invalid_message' => 'refused.count',
        ]);
        $builder->add('note', TextType::class, [
            'label' => 'note',
            'required' => false,
            'constraints' => [new Assert\NotEqualTo(value: 'alt', message: $this->translator->trans('refused.note', [], 'alpha'))],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'alpha']);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
