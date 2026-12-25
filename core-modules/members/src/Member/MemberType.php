<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Calendar\CalendarDateType;
use Vereinshafen\Members\Field\Field;
use Vereinshafen\Members\Field\FieldType;
use Vereinshafen\Members\Field\NumberInputType;
use Vereinshafen\Members\Rank\Rank;
use Vereinshafen\Members\Status\Status;

/**
 * Fields: first_name, last_name, nickname, email, street, postal_code, city, country, status, rank,
 * periods (one PeriodType row per stored period, oldest first, and one blank row; a blank row is ignored)
 * and the sub-form custom with one field f<id> per custom field. The data is a MemberInput.
 * Options: statuses and ranks (what can be chosen), fields (the custom fields shown),
 * values (their current values by field id), member_id (id of the member being edited, null for a new one;
 * an extension reads it to show its stored value).
 *
 * @extends AbstractType<MemberInput>
 */
final class MemberType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $choice = static fn(string $label, array $choices): array => [
            'label' => $label,
            'required' => false,
            'placeholder' => '',
            'choices' => $choices,
            'choice_value' => static fn(Status|Rank|null $item): ?string => $item === null ? null : (string) $item->getId(),
            'choice_label' => static fn(Status|Rank $item): string => $item->getName(),
            'choice_translation_domain' => false,
        ];

        $rules = MemberService::constraints();
        $builder
            ->add('first_name', TextType::class, self::text('member.first_name', 'firstName', $rules['first_name'], true))
            ->add('last_name', TextType::class, self::text('member.last_name', 'lastName', $rules['last_name'], true))
            ->add('nickname', TextType::class, self::text('member.nickname', 'nickname', $rules['nickname']))
            ->add('email', EmailType::class, self::text('member.email', 'email', $rules['email']))
            ->add('street', TextType::class, self::text('member.street', 'street', $rules['street']))
            ->add('postal_code', TextType::class, self::text('member.postal_code', 'postalCode', $rules['postal_code']))
            ->add('city', TextType::class, self::text('member.city', 'city', $rules['city']))
            ->add('country', CountryType::class, ['label' => 'member.country', 'required' => false, 'placeholder' => '', 'choice_translation_locale' => 'de'])
            ->add('status', ChoiceType::class, $choice('member.status', $options['statuses']))
            ->add('rank', ChoiceType::class, $choice('member.rank', $options['ranks']));

        $builder->add('periods', CollectionType::class, [
            'entry_type' => PeriodType::class,
            'entry_options' => ['label' => false],
            'allow_add' => true,
            'allow_delete' => false,
            'prototype' => false,
            'label' => false,
        ]);
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event): void {
            $input = $event->getData();
            if ($input instanceof MemberInput) {
                $input->periods = array_values($input->periods);
                $input->periods[] = new PeriodInput();
            }
        });
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            $input = $event->getData();
            // A date that cannot be read is its field's error already; the rules would only repeat it.
            if (!$input instanceof MemberInput || $form->get('periods')->getErrors(true)->count() > 0) {
                return;
            }
            foreach (PeriodRules::check($input->periods) as $error) {
                $form->get('periods')->get((string) $error->row)->get($error->field)->addError(new FormError($this->translator->trans($error->key, [], 'members')));
            }
        });

        $builder->add($this->customFields($builder, $options['fields'], $options['values']));
    }

    /**
     * The sub-form custom with one widget per custom field; shared with the form of "Meine Daten".
     *
     * @param FormBuilderInterface<mixed>                    $builder
     * @param iterable<Field>                                $fields
     * @param array<int, string|bool|DateTimeImmutable|null> $values  by field id
     *
     * @return FormBuilderInterface<mixed>
     */
    public function customFields(FormBuilderInterface $builder, iterable $fields, array $values): FormBuilderInterface
    {
        $custom = $builder->create('custom', FormType::class, ['mapped' => false, 'label' => false, 'translation_domain' => false]);
        foreach ($fields as $field) {
            $name = 'f' . $field->getId();
            $needed = $field->isRequired();
            $blank = $needed ? [new NotBlank()] : [];
            $common = ['label' => $field->getLabel(), 'required' => $needed, 'translation_domain' => false, 'data' => $values[$field->getId()] ?? null];
            match ($field->getType()) {
                FieldType::Text => $custom->add($name, TextType::class, $common + ['constraints' => [...$blank, new Length(max: 1000)]]),
                FieldType::Number => $custom->add($name, NumberInputType::class, $common + ['constraints' => $blank]),
                FieldType::Date => $custom->add($name, CalendarDateType::class, $common + ['constraints' => $blank, 'attr' => ['placeholder' => $this->translator->trans('member.date_placeholder', [], 'members'), 'inputmode' => 'numeric']]),
                FieldType::Boolean => $custom->add($name, CheckboxType::class, ['data' => $values[$field->getId()] ?? false] + $common),
                FieldType::Choice => $custom->add($name, ChoiceType::class, $common + ['constraints' => $blank, 'placeholder' => '', 'choices' => array_combine($field->getOptions(), $field->getOptions())]),
            };
        }

        return $custom;
    }

    /**
     * @param list<Constraint> $constraints
     *
     * @return array<string, mixed>
     */
    private static function text(string $label, string $property, array $constraints, bool $required = false): array
    {
        return [
            'label' => $label,
            'property_path' => $property,
            'required' => $required,
            'empty_data' => $required ? '' : null,
            'constraints' => $constraints,
        ];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MemberInput::class,
            'translation_domain' => 'members',
            'statuses' => [],
            'ranks' => [],
            'fields' => [],
            'values' => [],
            'member_id' => null,
        ]);
        $resolver->setAllowedTypes('member_id', ['null', 'int']);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
