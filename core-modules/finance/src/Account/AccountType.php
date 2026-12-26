<?php

namespace Vereinshafen\Finance\Account;

use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;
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
    public function __construct(private readonly AccountKinds $kinds, private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'account.name', 'required' => false, 'empty_data' => ''])
            ->add('kind', ChoiceType::class, $this->kindOptions($options['stored_kind']))
            ->add('area', EntityType::class, [
                'label' => 'account.area',
                'class' => Area::class,
                'choices' => $options['areas'],
                'choice_label' => 'name',
                'constraints' => [new NotBlank()],
            ])
            ->add('opening_balance', EuroType::class, ['label' => 'account.opening_balance', 'help' => 'account.opening_balance_help', 'constraints' => [new NotBlank()]])
            ->add('opening_date', CalendarDateType::class, ['label' => 'account.opening_date', 'constraints' => [new NotBlank()]]);
        // The identifier field carries the texts of the kind that is chosen.
        $storedKind = $options['stored_kind'];
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($storedKind): void {
            $data = $event->getData();
            $key = $storedKind ?? (is_array($data) && is_string($data['kind'] ?? null) ? $data['kind'] : ($this->kinds->all()[0] ?? null)?->key());
            $this->addIdentifier($event->getForm(), $key, $storedKind !== null);
        });
        $builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($storedKind): void {
            $data = $event->getData();
            $key = $storedKind ?? (is_array($data) && is_string($data['kind'] ?? null) ? $data['kind'] : null);
            $this->addIdentifier($event->getForm(), $key, $storedKind !== null);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'finance', 'areas' => [], 'stored_kind' => null]);
        $resolver->setAllowedTypes('areas', 'array');
        $resolver->setAllowedTypes('stored_kind', ['null', 'string']);
    }

    /**
     * @return array<string, mixed>
     */
    private function kindOptions(?string $storedKind): array
    {
        $options = ['label' => 'account.kind', 'choice_translation_domain' => false, 'constraints' => [new NotBlank()]];
        if ($storedKind !== null) {
            // A stored key no running kind has: the field shows it as unknown and cannot change it.
            return $options + ['choices' => [$this->translator->trans('account.kinds.unknown', [], 'finance') => $storedKind], 'disabled' => true];
        }
        $choices = [];
        $attributes = [];
        foreach ($this->kinds->all() as $kind) {
            $choices[$this->translator->trans($kind->label(), [], $kind->translationDomain())] = $kind->key();
            $attributes[$kind->key()] = [
                'data-identifier-label' => $this->translator->trans($kind->identifierLabel(), [], $kind->translationDomain()),
                'data-identifier-help' => $this->translator->trans($kind->identifierHelp(), [], $kind->translationDomain()),
            ];
        }

        return $options + ['choices' => $choices, 'choice_attr' => static fn(mixed $key): array => $attributes[(string) $key] ?? []];
    }

    /** @param FormInterface<mixed> $form */
    private function addIdentifier(FormInterface $form, ?string $key, bool $unknown): void
    {
        $kind = $unknown || $key === null ? null : $this->kinds->find($key);
        $label = $kind === null ? $this->translator->trans('account.identifier_unknown', [], 'finance') : $this->translator->trans($kind->identifierLabel(), [], $kind->translationDomain());
        $form->add('identifier', TextType::class, [
            'label' => $label,
            'help' => $kind === null ? null : $this->translator->trans($kind->identifierHelp(), [], $kind->translationDomain()),
            'translation_domain' => false,
            'required' => false,
            'empty_data' => '',
            'constraints' => AccountService::constraints()['identifier'],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
