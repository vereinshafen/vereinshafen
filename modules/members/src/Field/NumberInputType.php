<?php

namespace Vereinshafen\Members\Field;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Text field for a number in German notation (1.234,5); the model value is the plain decimal with a dot ("1234.5")
 * with at most 15 digits, 6 of them after the comma. A string, never a float.
 *
 * @extends AbstractType<string|null>
 */
final class NumberInputType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            static fn(?string $plain): string => $plain === null ? '' : str_replace('.', ',', $plain),
            static function (?string $text): ?string {
                $text = trim((string) $text);
                if ($text === '') {
                    return null;
                }
                if (preg_match('/^(-?)(\d+|\d{1,3}(?:\.\d{3})+)(?:,(\d{1,6}))?$/', $text, $m) !== 1) {
                    throw new TransformationFailedException(sprintf('"%s" is not a number.', $text));
                }
                $whole = ltrim(str_replace('.', '', $m[2]), '0');
                $fraction = rtrim($m[3] ?? '', '0');
                if (strlen($whole) + strlen($fraction) > 15) {
                    throw new TransformationFailedException(sprintf('"%s" has too many digits.', $text));
                }
                $plain = ($whole === '' ? '0' : $whole) . ($fraction === '' ? '' : '.' . $fraction);

                return $plain === '0' ? '0' : $m[1] . $plain;
            },
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['invalid_message' => $this->translator->trans('member.error.number', [], 'members')]);
    }

    public function getParent(): string
    {
        return TextType::class;
    }
}
