<?php

namespace Vereinshafen\Finance\Import;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The upload form of an import: the account and the file. The option "accounts" maps names to ids.
 *
 * @extends AbstractType<array{account: ?int, file: ?UploadedFile}>
 */
final class ImportType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $limit = UploadedFile::getMaxFilesize();
        $tooLarge = $this->translator->trans('receipt.too_large', ['%size%' => rtrim(rtrim(number_format($limit / 1048576, 1, ',', ''), '0'), ',')], 'finance');
        $attr = ['accept' => '.xml,.zip,.csv'];
        if ($limit >= 1) {
            $attr['data-max-size'] = (string) $limit;
            $attr['data-max-size-message'] = $tooLarge;
        }
        $builder
            ->add('account', ChoiceType::class, [
                'label' => 'import.account',
                'translation_domain' => 'finance',
                'choices' => $options['accounts'],
                'placeholder' => 'import.account_placeholder',
                'invalid_message' => $this->translator->trans('import.refused.not_importable', [], 'finance'),
                'constraints' => [new Assert\NotBlank(message: $this->translator->trans('import.account_missing', [], 'finance'))],
            ])
            ->add('file', FileType::class, [
                'label' => 'import.file',
                'translation_domain' => 'finance',
                'attr' => $attr,
                'help' => 'import.file_help',
                'constraints' => [
                    new Assert\NotNull(message: $this->translator->trans('import.file_missing', [], 'finance')),
                    new Assert\File(uploadIniSizeErrorMessage: $tooLarge, uploadFormSizeErrorMessage: $tooLarge),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('accounts');
        $resolver->setAllowedTypes('accounts', 'array');
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
