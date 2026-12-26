<?php

namespace Vereinshafen\Finance\Booking;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Vereinshafen\Core\Calendar\CalendarDateType;
use Vereinshafen\Core\Money\EuroType;

/**
 * Fields: booked_on, from, to (area ids), amount, purpose. The areas and the amount are checked by the BookingService.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class AreaTransferType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $areas = $options['areas'];
        $builder
            ->add('booked_on', CalendarDateType::class, ['label' => 'area_transfer.booked_on', 'constraints' => [new Assert\NotBlank()]])
            ->add('from', ChoiceType::class, ['label' => 'area_transfer.from', 'choices' => $areas, 'choice_translation_domain' => false, 'placeholder' => '', 'constraints' => [new Assert\NotBlank()]])
            ->add('to', ChoiceType::class, ['label' => 'area_transfer.to', 'choices' => $areas, 'choice_translation_domain' => false, 'placeholder' => '', 'constraints' => [new Assert\NotBlank()]])
            ->add('amount', EuroType::class, ['label' => 'area_transfer.amount', 'constraints' => [new Assert\NotBlank()]])
            ->add('purpose', TextareaType::class, ['label' => 'area_transfer.purpose', 'constraints' => BookingService::constraints()['purpose']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'finance']);
        $resolver->setRequired('areas');
        $resolver->setAllowedTypes('areas', 'array');
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
