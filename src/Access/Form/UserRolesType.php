<?php

namespace Vereinshafen\Access\Form;

use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Vereinshafen\Access\Entity\Role;

/**
 * @extends AbstractType<array{roles: list<Role>}>
 */
final class UserRolesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('roles', EntityType::class, [
            'class' => Role::class,
            'choice_label' => 'name',
            'query_builder' => static fn (EntityRepository $roles) => $roles
                ->createQueryBuilder('role')
                ->orderBy('role.name'),
            'multiple' => true,
            'expanded' => true,
            'label' => false
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'user_roles';
    }
}
