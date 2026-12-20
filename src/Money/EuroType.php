<?php

namespace Vereinshafen\Core\Money;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Text field for an amount in euro; the model value is ?int (cents).
 *
 * @extends AbstractType<int|null>
 */
final class EuroType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            static fn(?int $cents): string => $cents === null ? '' : (new Euro($cents))->format(),
            static function (?string $text): ?int {
                if ($text === null || trim($text) === '') {
                    return null;
                }
                try {
                    return Euro::parse($text)->cents;
                } catch (InvalidAmountException $e) {
                    throw new TransformationFailedException($e->getMessage(), 0, $e);
                }
            },
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'invalid_message' => $this->translator->trans('money.invalid', [], 'core'),
        ]);
    }

    public function getParent(): string
    {
        return TextType::class;
    }
}
