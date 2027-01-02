<?php

namespace Vereinshafen\Ablage\Form;

use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Vereinshafen\Area\Entity\Area;

/**
 * A new place: its name and one of the areas of the option "areas".
 *
 * @extends AbstractType<mixed>
 */
final class PlaceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'form.name'])
            ->add('area', EntityType::class, [
                'label' => 'form.area',
                'class' => Area::class,
                'choices' => $options['areas'],
                'choice_label' => 'name'
            ])
            ->add('submit', SubmitType::class, ['label' => 'form.submit']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'places']);
        $resolver->setRequired('areas');
        $resolver->setAllowedTypes('areas', Area::class . '[]');
    }
}
