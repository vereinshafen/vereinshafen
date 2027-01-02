<?php

namespace Vereinshafen\Access\Form;

use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotNull;
use Vereinshafen\Access\Entity\Role;
use Vereinshafen\Access\Entity\RoleGrant;
use Vereinshafen\Area\Entity\Area;
use Vereinshafen\User\Entity\User;

/**
 * @extends AbstractType<RoleGrant>
 */
final class RoleGrantType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('role', EntityType::class, [
            'class' => Role::class,
            'choice_label' => 'name',
            'query_builder' => static fn (EntityRepository $roles) => $roles
                ->createQueryBuilder('role')
                ->orderBy('role.name'),
            'label' => 'user.grant.role',
            'placeholder' => 'user.grant.choice_role',
            'constraints' => [new NotNull(message: 'grant.role_required')],
            'mapped' => false
        ]);
        $builder->add('area', EntityType::class, [
            'class' => Area::class,
            'choice_label' => 'name',
            'choices' => $options['areas'],
            'label' => 'user.grant.area',
            'placeholder' => 'user.grant.everywhere',
            'required' => false,
            'mapped' => false
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('user');
        $resolver->setAllowedTypes('user', User::class);
        $resolver->setDefault('areas', []);
        $resolver->setAllowedTypes('areas', 'array');
        $resolver->setDefaults([
            'data_class' => RoleGrant::class,
            'empty_data' => static function (FormInterface $form): ?RoleGrant {
                $role = $form->get('role')->getData();

                return $role !== null
                    ? new RoleGrant($form->getConfig()->getOption('user'), $role, $form->get('area')->getData())
                    : null;
            }
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'role_grant';
    }
}
