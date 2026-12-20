<?php

namespace Vereinshafen\Members\Status;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Fields: name, position. The name itself is checked by the StatusService.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class StatusType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'status.name', 'required' => false, 'empty_data' => ''])
            ->add('position', IntegerType::class, ['label' => 'status.position', 'required' => false, 'constraints' => [new Assert\NotBlank()]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'members']);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
