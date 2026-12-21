<?php

namespace Vereinshafen\Members\SelfService;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Vereinshafen\Members\Member\MailboxAddress;
use Vereinshafen\Members\Member\MemberType;

/**
 * Fields: nickname, street, postal_code, city, country, email (required) and the sub-form custom with one
 * field f<id> per custom field in the option fields. The data is a SelfInput; option values holds the current values by field id.
 *
 * @extends AbstractType<SelfInput>
 */
final class SelfType extends AbstractType
{
    public function __construct(private readonly MemberType $member)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nickname', TextType::class, self::text('member.nickname', 'nickname', 100))
            ->add('email', EmailType::class, [
                'label' => 'member.email',
                'required' => true,
                'empty_data' => '',
                'constraints' => [new NotBlank(), new MailboxAddress(), new Length(max: 190)],
            ])
            ->add('street', TextType::class, self::text('member.street', 'street', 190))
            ->add('postal_code', TextType::class, self::text('member.postal_code', 'postalCode', 20))
            ->add('city', TextType::class, self::text('member.city', 'city', 100))
            ->add('country', CountryType::class, ['label' => 'member.country', 'required' => false, 'placeholder' => '', 'choice_translation_locale' => 'de'])
            ->add($this->member->customFields($builder, $options['fields'], $options['values']));
    }

    /**
     * @param positive-int $length
     *
     * @return array<string, mixed>
     */
    private static function text(string $label, string $property, int $length): array
    {
        return ['label' => $label, 'property_path' => $property, 'required' => false, 'constraints' => [new Length(max: $length)]];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SelfInput::class,
            'translation_domain' => 'members',
            'fields' => [],
            'values' => [],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
