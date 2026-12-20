<?php

namespace Vereinshafen\Finance\Receipt;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The one field "file" of a receipt. The browser is asked for PDF, JPEG, PNG and WebP (`accept`);
 * the server decides by the content and takes HEIC and HEIF as well.
 *
 * @extends AbstractType<array{file: ?UploadedFile}>
 */
final class ReceiptType extends AbstractType
{
    public const array ACCEPT = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
    public const array MIME_TYPES = [...self::ACCEPT, 'image/heic', 'image/heif'];

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $limit = UploadedFile::getMaxFilesize();
        $tooLarge = $this->translator->trans('receipt.too_large', ['%size%' => self::megabytes($limit)], 'finance');
        $attr = ['accept' => implode(',', self::ACCEPT)];
        if ($limit >= 1) {
            $attr['data-max-size'] = (string) $limit;
            $attr['data-max-size-message'] = $tooLarge;
        }
        $builder->add('file', FileType::class, [
            'label' => 'receipt.file',
            'translation_domain' => 'finance',
            'attr' => $attr,
            'help' => $this->translator->trans($limit >= 1 ? 'receipt.hint_size' : 'receipt.hint', ['%size%' => self::megabytes($limit)], 'finance'),
            'constraints' => [
                new Assert\NotNull(message: $this->translator->trans('receipt.missing', [], 'finance')),
                new Assert\File(
                    mimeTypes: self::MIME_TYPES,
                    mimeTypesMessage: $this->translator->trans('receipt.wrong_type', [], 'finance'),
                    uploadIniSizeErrorMessage: $tooLarge,
                    uploadFormSizeErrorMessage: $tooLarge,
                ),
            ],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }

    private static function megabytes(int|float $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / 1048576, 1, ',', ''), '0'), ',');
    }
}
