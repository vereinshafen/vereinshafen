<?php

namespace Vereinshafen\User\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Vereinshafen\User\Entity\Role;
use Vereinshafen\User\Rights;

/**
 * @extends AbstractType<Role>
 */
final class RoleType extends AbstractType
{
    public function __construct(private readonly Rights $rights)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $names = $this->rights->names();
        $labels = [];
        foreach ($this->rights->all() as $right) {
            $labels[$right->name] = $right->label;
        }
        $builder
            ->add('name', null, ['label' => 'role.name', 'empty_data' => ''])
            ->add('rights', ChoiceType::class, [
                'label' => 'role.rights',
                'multiple' => true,
                'expanded' => true,
                'choices' => $names,
                'choice_label' => static fn (string $name) => $labels[$name],
                // A right of a module that is switched off stays in the role, but is not offered.
                'getter' => static fn (Role $role) => array_values(array_intersect($role->getRights(), $names)),
                'setter' => static function (Role $role, array $ticked) use ($names): void {
                    $role->setRights(array_values(array_merge($ticked, array_diff($role->getRights(), $names))));
                }
            ]);
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $hints = [];
        foreach ($this->rights->all() as $right) {
            $hints[$right->name] = $right->hint;
        }
        foreach ($view['rights'] as $checkbox) {
            $checkbox->vars['help'] = $hints[$checkbox->vars['value']];
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Role::class]);
    }
}
