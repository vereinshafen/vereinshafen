<?php

namespace Vereinshafen\Finance\Booking;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Calendar\CalendarDateType;
use Vereinshafen\Core\Money\EuroType;
use Vereinshafen\Finance\Account\Account;
use Vereinshafen\Finance\Category\Category;

/**
 * Fields: account, direction, amount (above 0), booked_on, counterparty, purpose, category (only with with_category).
 * The accounts offered are the ones the principal may book on.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class BookingType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $amountMessage = $this->translator->trans('booking.refused.amount', [], 'finance');
        $builder
            ->add('account', ChoiceType::class, [
                'label' => 'booking.account',
                'choices' => $options['accounts'],
                'choice_value' => static fn(?Account $account): string => (string) $account?->getId(),
                'choice_label' => static fn(Account $account): string => $account->getName(),
                'choice_translation_domain' => false,
                'placeholder' => '',
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('direction', ChoiceType::class, [
                'label' => 'booking.direction',
                'choices' => ['booking.directions.expense' => 'expense', 'booking.directions.income' => 'income'],
                'constraints' => [new Assert\NotBlank()],
            ])
            ->add('amount', EuroType::class, ['label' => 'booking.amount', 'required' => false, 'constraints' => [new Assert\NotBlank(message: $amountMessage), new Assert\Positive(message: $amountMessage)]])
            ->add('booked_on', CalendarDateType::class, ['label' => 'booking.booked_on', 'required' => false, 'constraints' => [new Assert\NotBlank()]])
            ->add('counterparty', TextType::class, ['label' => 'booking.counterparty', 'required' => false, 'empty_data' => '', 'constraints' => BookingService::constraints()['counterparty']])
            ->add('purpose', TextareaType::class, ['label' => 'booking.purpose', 'required' => false, 'empty_data' => '', 'constraints' => BookingService::constraints()['purpose']]);
        if ($options['with_category']) {
            $builder->add('category', ChoiceType::class, [
                'label' => 'booking.category',
                'required' => false,
                'choices' => $options['categories'],
                'choice_value' => static fn(?Category $category): string => (string) $category?->getId(),
                'choice_label' => static fn(Category $category): string => $category->getName(),
                'choice_translation_domain' => false,
                'group_by' => fn(Category $category): string => $this->translator->trans('category.kinds.' . $category->getKind()->value, [], 'finance'),
                'placeholder' => 'booking.no_category',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'finance', 'accounts' => [], 'categories' => [], 'with_category' => true]);
        $resolver->setAllowedTypes('accounts', 'array');
        $resolver->setAllowedTypes('categories', 'array');
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
