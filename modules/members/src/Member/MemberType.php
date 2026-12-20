<?php

namespace Vereinshafen\Members\Member;

use DateTimeImmutable;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;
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
 * Fields: first_name, last_name, nickname, email, street, postal_code, city, country, status, rank, joined_on,
 * left_on and the sub-form custom with one field f<id> per custom field. The data is a MemberInput.
 * Options: statuses and ranks (what can be chosen), fields (the custom fields shown),
 * values (their current values by field id).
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
        $text = static fn(string $label, string $property, int $length, bool $required = false): array => [
            'label' => $label,
            'property_path' => $property,
            'required' => $required,
            'empty_data' => $required ? '' : null,
            'constraints' => array_filter([$required ? new NotBlank() : null, new Length(max: max(1, $length))]),
        ];
        $date = static fn(string $label, string $property): array => ['label' => $label, 'property_path' => $property, 'required' => false];
        $choice = static fn(string $label, array $choices): array => [
            'label' => $label,
            'required' => false,
            'placeholder' => '',
            'choices' => $choices,
            'choice_value' => static fn(Status|Rank|null $item): ?string => $item === null ? null : (string) $item->getId(),
            'choice_label' => static fn(Status|Rank $item): string => $item->getName(),
            'choice_translation_domain' => false,
        ];

        $builder
            ->add('first_name', TextType::class, $text('member.first_name', 'firstName', 100, true))
            ->add('last_name', TextType::class, $text('member.last_name', 'lastName', 100, true))
            ->add('nickname', TextType::class, $text('member.nickname', 'nickname', 100))
            ->add('email', TextType::class, ['constraints' => [new MailboxAddress(), new Length(max: 190)]] + $text('member.email', 'email', 190))
            ->add('street', TextType::class, $text('member.street', 'street', 190))
            ->add('postal_code', TextType::class, $text('member.postal_code', 'postalCode', 20))
            ->add('city', TextType::class, $text('member.city', 'city', 100))
            ->add('country', CountryType::class, ['label' => 'member.country', 'required' => false, 'placeholder' => '', 'choice_translation_locale' => 'de'])
            ->add('status', ChoiceType::class, $choice('member.status', $options['statuses']))
            ->add('rank', ChoiceType::class, $choice('member.rank', $options['ranks']))
            ->add('joined_on', CalendarDateType::class, $date('member.joined_on', 'joinedOn'))
            ->add('left_on', CalendarDateType::class, $date('member.left_on', 'leftOn'));

        $custom = $builder->create('custom', FormType::class, ['mapped' => false, 'label' => false, 'translation_domain' => false]);
        /** @var Field $field */
        foreach ($options['fields'] as $field) {
            $name = 'f' . $field->getId();
            $common = ['label' => $field->getLabel(), 'required' => false, 'translation_domain' => false, 'data' => $options['values'][$field->getId()] ?? null];
            match ($field->getType()) {
                FieldType::Text => $custom->add($name, TextType::class, $common + ['constraints' => [new Length(max: 1000)]]),
                FieldType::Number => $custom->add($name, NumberInputType::class, $common),
                FieldType::Date => $custom->add($name, CalendarDateType::class, $common),
                FieldType::Boolean => $custom->add($name, CheckboxType::class, ['data' => $options['values'][$field->getId()] ?? false] + $common),
                FieldType::Choice => $custom->add($name, ChoiceType::class, $common + ['placeholder' => '', 'choices' => array_combine($field->getOptions(), $field->getOptions())]),
            };
        }
        $builder->add($custom);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            $joined = $form->get('joined_on')->getData();
            $left = $form->get('left_on')->getData();
            if ($joined instanceof DateTimeImmutable && $left instanceof DateTimeImmutable && $left < $joined) {
                $form->get('left_on')->addError(new FormError($this->translator->trans('member.error.left_before_joined', [], 'members')));
            }
        });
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
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
