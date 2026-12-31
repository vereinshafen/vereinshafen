<?php

namespace Vereinshafen\Module\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * @extends AbstractType<mixed>
 */
final class UploadType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('archive', FileType::class, [
                'label' => 'module.upload.archive',
                'constraints' => [new NotNull(message: 'module.upload.no_file')]
            ])
            ->add('submit', SubmitType::class, [
                'label' => 'module.upload.submit',
                'attr' => ['class' => 'btn btn-primary']
            ]);
    }
}
