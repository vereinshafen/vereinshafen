<?php

namespace Vereinshafen\Members\Field;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Fields: label, type (fixed when editing), options (one per line), position, in_list, required, member_editable. The rules are the FieldService's.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class FieldFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('label', TextType::class, ['label' => 'field.label', 'required' => false, 'empty_data' => ''])
            ->add('type', ChoiceType::class, [
                'label' => 'field.type',
                'choices' => array_combine(array_map(static fn(FieldType $type): string => 'field.types.' . $type->value, FieldType::cases()), FieldType::cases()),
                'choice_value' => static fn(?FieldType $type): string => $type instanceof FieldType ? $type->value : '',
                'choice_translation_domain' => 'members',
                'disabled' => $options['editing'],
            ])
            ->add('options', TextareaType::class, ['label' => 'field.options', 'required' => false, 'empty_data' => '', 'attr' => ['rows' => 5]])
            ->add('position', IntegerType::class, ['label' => 'field.position', 'required' => false, 'empty_data' => '0'])
            ->add('in_list', CheckboxType::class, ['label' => 'field.in_list', 'required' => false])
            ->add('required', CheckboxType::class, ['label' => 'field.required', 'required' => false])
            ->add('member_editable', CheckboxType::class, ['label' => 'field.member_editable', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'members', 'editing' => false]);
        $resolver->setAllowedTypes('editing', 'bool');
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
