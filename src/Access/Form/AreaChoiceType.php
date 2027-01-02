<?php

namespace Vereinshafen\Access\Form;

use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;
use Vereinshafen\Access\UserAreas;
use Vereinshafen\Area\Entity\Area;

/**
 * The choice of an area: the areas UserAreas::active($right) gives, by name. Options:
 * - right: the name of the right
 * - required (default true): then "Bitte wählen" first and the area must be chosen; with false no constraint
 *   and the form names its own placeholder
 *
 * @extends AbstractType<mixed>
 */
final class AreaChoiceType extends AbstractType
{
    public function __construct(private readonly UserAreas $userAreas)
    {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('right');
        $resolver->setAllowedTypes('right', 'string');
        $resolver->setDefaults([
            'class' => Area::class,
            'choice_label' => 'name',
            'label' => 'access.area.label',
            'placeholder' => 'access.area.choice',
            'translation_domain' => 'messages',
            'constraints' => static fn (Options $options): array => $options['required']
                ? [new NotNull(message: 'access.area_required')]
                : []
        ]);
        $resolver->setNormalizer(
            'choices',
            fn (Options $options): array => $this->userAreas->active($options['right'])
        );
    }

    public function getParent(): string
    {
        return EntityType::class;
    }
}
