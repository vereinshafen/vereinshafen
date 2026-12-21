<?php

namespace Vereinshafen\Core\Module;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Field: module (the ZIP archive).
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ModuleUploadType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $limit = UploadedFile::getMaxFilesize();
        $size = rtrim(rtrim(number_format($limit / 1048576, 1, ',', ''), '0'), ',');
        $builder->add('module', FileType::class, [
            'help' => $this->translator->trans('module.upload.limit', ['%size%' => $size], 'core'),
            'label' => 'module.upload.label',
            'attr' => ['accept' => '.zip', 'data-max-size' => $limit, 'data-max-size-message' => $this->translator->trans('module.upload.too_large', ['%size%' => $size], 'core')],
            'constraints' => [new Assert\NotNull(message: 'module.upload.missing'), new Assert\File()],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'core']);
    }

    public function getBlockPrefix(): string
    {
        return 'module_upload';
    }
}
