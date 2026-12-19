<?php

namespace Vereinshafen\Core\Area;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Field: name. The name itself is checked by the AreaService.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class AreaType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, ['label' => 'area.name', 'required' => false, 'empty_data' => '']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'core']);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
