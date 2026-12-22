<?php

namespace Vereinshafen\Finance\Booking;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Finance\Category\Category;

/**
 * The bar of the bookings list: category and area, each "unchanged" when empty. Data: category and area, or null.
 *
 * @extends AbstractType<array{category: ?Category, area: ?Area}>
 */
final class BookingBulkType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('category', ChoiceType::class, [
                'label' => 'booking.category',
                'required' => false,
                'choices' => $options['categories'],
                'choice_value' => static fn(?Category $category): string => (string) $category?->getId(),
                'choice_label' => static fn(Category $category): string => $category->getName(),
                'choice_translation_domain' => false,
                'group_by' => fn(Category $category): string => $this->translator->trans('category.kinds.' . $category->getKind()->value, [], 'finance'),
                'placeholder' => 'booking.bulk.unchanged',
            ])
            ->add('area', ChoiceType::class, [
                'label' => 'booking.area',
                'required' => false,
                'choices' => $options['areas'],
                'choice_value' => static fn(?Area $area): string => (string) $area?->getId(),
                'choice_label' => static fn(Area $area): string => $area->getName(),
                'choice_translation_domain' => false,
                'placeholder' => 'booking.bulk.unchanged',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'finance', 'categories' => [], 'areas' => []]);
        $resolver->setAllowedTypes('categories', 'array');
        $resolver->setAllowedTypes('areas', 'array');
    }

    public function getBlockPrefix(): string
    {
        return 'bulk';
    }
}
