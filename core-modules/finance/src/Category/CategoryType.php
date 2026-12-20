<?php

namespace Vereinshafen\Finance\Category;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Fields: name, kind (only for a new category), position, no_receipts, sphere (only while the tax spheres are on). The name itself is checked by the CategoryService.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class CategoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, ['label' => 'category.name', 'required' => false, 'empty_data' => '']);
        if ($options['with_kind']) {
            $builder->add('kind', EnumType::class, [
                'label' => 'category.kind',
                'class' => CategoryKind::class,
                'choice_label' => static fn(CategoryKind $kind): string => 'category.kinds.' . $kind->value,
            ]);
        }
        $builder->add('position', IntegerType::class, ['label' => 'category.position', 'required' => false, 'constraints' => [new Assert\NotBlank()]]);
        $builder->add('no_receipts', CheckboxType::class, ['label' => 'category.no_receipts', 'help' => 'category.no_receipts_help', 'required' => false]);
        if ($options['with_sphere']) {
            $builder->add('sphere', EnumType::class, [
                'label' => 'category.sphere',
                'class' => TaxSphere::class,
                'placeholder' => 'sphere.choose',
                'choice_label' => static fn(TaxSphere $sphere): string => 'sphere.kinds.' . $sphere->value,
                'constraints' => [new Assert\NotBlank()],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'finance', 'with_kind' => false, 'with_sphere' => false]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
