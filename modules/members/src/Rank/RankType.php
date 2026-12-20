<?php

namespace Vereinshafen\Members\Rank;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
use Vereinshafen\Core\Money\EuroType;

/**
 * Fields: name, fee_kind, fee_interval, fee. The name itself is checked by the RankService.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class RankType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'rank.name', 'required' => false, 'empty_data' => ''])
            ->add('fee_kind', EnumType::class, ['label' => 'rank.fee_kind', 'class' => FeeKind::class, 'choice_label' => static fn(FeeKind $kind): string => 'rank.kind.' . $kind->value])
            ->add('fee_interval', EnumType::class, ['label' => 'rank.fee_interval', 'class' => FeeInterval::class, 'choice_label' => static fn(FeeInterval $interval): string => 'rank.interval.' . $interval->value])
            ->add('fee', EuroType::class, ['label' => 'rank.fee', 'constraints' => [new NotBlank(), new PositiveOrZero()]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'members']);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
