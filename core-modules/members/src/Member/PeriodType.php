<?php

namespace Vereinshafen\Members\Member;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Vereinshafen\Core\Calendar\CalendarDateType;

/**
 * One row of the periods: joined_on and left_on. Option placeholder: translation key of the hint in both inputs.
 *
 * @extends AbstractType<PeriodInput>
 */
final class PeriodType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $date = ['required' => false, 'attr' => ['placeholder' => $options['placeholder'], 'inputmode' => 'numeric']];
        $builder
            ->add('joined_on', CalendarDateType::class, ['label' => 'member.joined_on', 'property_path' => 'joinedOn'] + $date)
            ->add('left_on', CalendarDateType::class, ['label' => 'member.left_on', 'property_path' => 'leftOn'] + $date);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => PeriodInput::class, 'placeholder' => '', 'translation_domain' => 'members']);
        $resolver->setAllowedTypes('placeholder', 'string');
    }
}
