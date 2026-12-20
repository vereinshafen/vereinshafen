<?php

namespace Vereinshafen\Finance\Account;

use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Vereinshafen\Core\Area\Area;
use Vereinshafen\Core\Calendar\CalendarDateType;
use Vereinshafen\Core\Money\EuroType;

/**
 * Fields: name, kind, area, identifier, opening_balance, opening_date. The name itself is checked by the AccountService.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class AccountType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'account.name', 'required' => false, 'empty_data' => ''])
            ->add('kind', EnumType::class, [
                'label' => 'account.kind',
                'class' => AccountKind::class,
                'choice_label' => static fn(AccountKind $kind): string => 'account.kinds.' . $kind->value,
                'constraints' => [new NotBlank()],
            ])
            ->add('area', EntityType::class, [
                'label' => 'account.area',
                'class' => Area::class,
                'choices' => $options['areas'],
                'choice_label' => 'name',
                'constraints' => [new NotBlank()],
            ])
            ->add('identifier', TextType::class, ['label' => 'account.identifier', 'help' => 'account.identifier_help', 'required' => false, 'empty_data' => '', 'constraints' => [new Length(max: 100)]])
            ->add('opening_balance', EuroType::class, ['label' => 'account.opening_balance', 'help' => 'account.opening_balance_help', 'constraints' => [new NotBlank()]])
            ->add('opening_date', CalendarDateType::class, ['label' => 'account.opening_date', 'constraints' => [new NotBlank()]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'finance', 'areas' => []]);
        $resolver->setAllowedTypes('areas', 'array');
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
