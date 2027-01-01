<?php

namespace Vereinshafen\User\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Vereinshafen\User\Validator\NewPasswordConstraint;

/**
 * A new password, entered twice, with the hint and NewPasswordConstraint.
 *
 * @extends AbstractType<string>
 */
final class RepeatedPasswordType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'type' => PasswordType::class,
            'invalid_message' => 'user.password.mismatch',
            'constraints' => [new NewPasswordConstraint()],
            'options' => ['attr' => ['autocomplete' => 'new-password']],
            'first_options' => ['label' => 'user.password.new'],
            'second_options' => ['label' => 'user.password.new_repeat']
        ]);
        $resolver->setNormalizer('first_options', static function (Options $options, array $firstOptions): array {
            $firstOptions['attr'] = array_merge(['autocomplete' => 'new-password'], $firstOptions['attr'] ?? []);

            return array_merge([
                'help' => 'user.password.help',
                'help_translation_parameters' => ['%min%' => NewPasswordConstraint::MIN_LENGTH]
            ], $firstOptions);
        });
    }

    public function getParent(): string
    {
        return RepeatedType::class;
    }
}
