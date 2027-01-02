<?php

namespace Vereinshafen\Area\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Vereinshafen\Area\Entity\Area;

/**
 * @extends AbstractType<Area>
 */
final class AreaType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', null, ['label' => 'area.name', 'empty_data' => '']);
        if ($options['archivable']) {
            $builder->add('archived', CheckboxType::class, [
                'label' => 'area.archived',
                'help' => 'area.archived_help',
                'required' => false,
                'attr' => ['role' => 'switch', 'autocomplete' => 'off'],
                'label_attr' => ['class' => 'checkbox-switch']
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Area::class, 'archivable' => false]);
    }
}
