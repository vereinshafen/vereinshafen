<?php

namespace Vereinshafen\Core\Role;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Core\Access\RightRegistry;

/**
 * Fields: name, rights (one checkbox per registered right). The name itself is checked by the RoleService.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class RoleType extends AbstractType
{
    public function __construct(private readonly RightRegistry $registry)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $choices = [];
        $labels = [];
        foreach ($this->registry->all() as $right) {
            if ($right->domain() === 'core') {
                continue; // until phase 17 the core's rights belong to the administrator only
            }
            $choices[] = $right->key;
            $labels[$right->key] = new TranslatableMessage($right->labelKey, [], $right->domain());
        }

        $builder->add('name', TextType::class, ['label' => 'role.name', 'required' => false, 'empty_data' => '']);
        $builder->add('rights', ChoiceType::class, [
            'label' => 'role.rights',
            'choices' => $choices,
            'choice_label' => static fn(string $key) => $labels[$key],
            'expanded' => true,
            'multiple' => true,
            'required' => false,
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'core']);
    }

    public function getBlockPrefix(): string
    {
        return '';
    }
}
