<?php

namespace Vereinshafen\Finance\Booking;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Money\EuroType;

/**
 * One part of the split form: area (id), category (id or empty) and amount in the direction of the booking.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class PartType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $message = $this->translator->trans('booking.refused.amount', [], 'finance');
        $builder
            ->add('area', ChoiceType::class, [
                'label' => 'split.area',
                'choices' => $options['areas'],
                'choice_translation_domain' => false,
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('amount', EuroType::class, [
                'label' => 'split.amount',
                'required' => false,
                'attr' => ['inputmode' => 'decimal'],
                'constraints' => [new Assert\NotNull(message: $message)],
            ]);
        if ($options['with_category']) {
            $builder->add('category', ChoiceType::class, [
                'label' => 'split.category',
                'required' => false,
                'choices' => $options['categories'],
                'choice_translation_domain' => false,
                'placeholder' => 'booking.no_category',
            ]);
        }
    }

    /** Only the amounts follow while typing; the live sum reads them. */
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $amount = $view->children['amount'];
        $amount->vars['attr']['data-model'] = 'on(input)|debounce(300)|' . $amount->vars['full_name'];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'finance', 'areas' => [], 'categories' => [], 'with_category' => true]);
        $resolver->setAllowedTypes('areas', 'array');
        $resolver->setAllowedTypes('categories', 'array');
    }
}
