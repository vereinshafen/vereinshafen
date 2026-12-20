<?php

namespace Vereinshafen\Finance\Category;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\StaticMessage;

/**
 * Fields: enabled, spheres[<category id>].
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class TaxSpheresType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('enabled', CheckboxType::class, ['label' => 'sphere.enabled', 'required' => false]);
        $spheres = $builder->create('spheres', FormType::class, ['label' => false]);
        /** @var list<Category> $categories */
        $categories = $options['categories'];
        foreach ($categories as $category) {
            $spheres->add((string) $category->getId(), EnumType::class, [
                'label' => new StaticMessage($category->getName()),
                'class' => TaxSphere::class,
                'required' => false,
                'placeholder' => 'sphere.choose',
                'choice_label' => static fn(TaxSphere $sphere): string => 'sphere.kinds.' . $sphere->value,
            ]);
        }
        $builder->add($spheres);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'finance', 'categories' => []]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
