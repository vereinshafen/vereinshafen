<?php

namespace Vereinshafen\Members\Member;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Vereinshafen\Core\Calendar\CalendarDateType;

/**
 * One row of the periods: joined_on and left_on.
 *
 * @extends AbstractType<PeriodInput>
 */
final class PeriodType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $date = ['required' => false, 'attr' => ['placeholder' => 'member.date_placeholder', 'inputmode' => 'numeric']];
        $builder
            ->add('joined_on', CalendarDateType::class, ['label' => 'member.joined_on', 'property_path' => 'joinedOn'] + $date)
            ->add('left_on', CalendarDateType::class, ['label' => 'member.left_on', 'property_path' => 'leftOn'] + $date);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PeriodInput::class, 'translation_domain' => 'members']);
    }
}
