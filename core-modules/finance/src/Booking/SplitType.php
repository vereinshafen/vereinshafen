<?php

namespace Vereinshafen\Finance\Booking;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\UX\LiveComponent\Form\Type\LiveCollectionType;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Finance\Category\Category;
use Vereinshafen\Finance\Category\CategoryRepository;
use Vereinshafen\Finance\FinanceAccess;

/**
 * The parts of one booking, named "booking"; the amounts are typed in the direction of the booking
 * (an expense of 238,00 with a part of 178,00 stores -17800).
 *
 * @extends AbstractType<array{parts: list<array{area: int, category: ?int, amount: int}>}>
 */
final class SplitType extends AbstractType
{
    public function __construct(
        private readonly FinanceAccess $access,
        private readonly CategoryRepository $categories,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** @return array{parts: list<array{area: int, category: ?int, amount: int}>} */
    public static function dataOf(Booking $booking): array
    {
        $sign = $booking->getAmountCents() < 0 ? -1 : 1;

        return ['parts' => array_map(
            static fn(BookingPart $part): array => ['area' => (int) $part->getArea()->getId(), 'category' => $part->getCategory()?->getId(), 'amount' => $part->getAmountCents() * $sign],
            $booking->getParts()
        )];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Booking $booking */
        $booking = $options['booking'];
        $also = array_map(static fn(BookingPart $part): Area => $part->getArea(), $booking->getParts());
        if ($booking->getAccount() !== null) {
            $also[] = $booking->getAccount()->getArea();
        }
        $areas = [];
        foreach ($this->access->bookableAreas($also) as $area) {
            $areas[$area->getName()] = (int) $area->getId();
        }
        $has = array_values(array_filter(array_map(static fn(BookingPart $part): ?Category => $part->getCategory(), $booking->getParts())));
        $categories = [];
        foreach ($this->categories->active($has) as $category) {
            $categories[$this->translator->trans('category.kinds.' . $category->getKind()->value, [], 'finance')][$category->getName()] = (int) $category->getId();
        }

        $builder->add('parts', LiveCollectionType::class, [
            'label' => false,
            'entry_type' => PartType::class,
            'entry_options' => ['label' => false, 'areas' => $areas, 'categories' => $categories, 'with_category' => $booking->getKind() !== BookingKind::Transfer],
            'error_bubbling' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('booking');
        $resolver->setAllowedTypes('booking', Booking::class);
    }

    public function getBlockPrefix(): string
    {
        return 'booking';
    }
}
