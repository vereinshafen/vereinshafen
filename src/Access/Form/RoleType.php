<?php

namespace Vereinshafen\Access\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Access\Entity\Role;
use Vereinshafen\Access\Model\Right;
use Vereinshafen\Access\Rights;

/**
 * @extends AbstractType<Role>
 */
final class RoleType extends AbstractType
{
    public function __construct(
        private readonly Rights $rights,
        private readonly TranslatorInterface $translator
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', null, ['label' => 'role.name', 'empty_data' => '']);
        foreach ($this->rights->groups() as $index => $group) {
            $names = array_map(static fn (Right $right) => $right->name, $group['rights']);
            $labels = [];
            foreach ($group['rights'] as $right) {
                $labels[$right->name] = $right->label;
            }
            $builder->add('rights_' . $index, ChoiceType::class, [
                'label' => $group['heading'],
                'multiple' => true,
                'expanded' => true,
                'required' => false,
                'choices' => $names,
                'choice_label' => static fn (string $name) => $labels[$name],
                // A right that is not registered at the moment (module switched off) stays in the role.
                'getter' => static fn (Role $role) => array_values(array_intersect($role->getRights(), $names)),
                'setter' => static function (Role $role, array $ticked) use ($names): void {
                    $role->setRights(array_values(array_merge($ticked, array_diff($role->getRights(), $names))));
                }
            ]);
        }
    }

    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $registered = [];
        foreach ($this->rights->all() as $right) {
            $registered[$right->name] = $right;
        }
        foreach ($this->rights->groups() as $index => $group) {
            foreach ($view['rights_' . $index] as $checkbox) {
                $right = $registered[$checkbox->vars['value']];
                $lines = [];
                if ($right->hint !== null) {
                    $lines[] = $right->hint->trans($this->translator);
                }
                if (!$right->perArea) {
                    $lines[] = $this->translator->trans('access.right.everywhere_only');
                }
                $help = $lines === [] ? null : implode('<br>', array_map(htmlspecialchars(...), $lines));
                $checkbox->vars['help'] = $help;
                $checkbox->vars['help_html'] = true;
                $checkbox->vars['help_translation_domain'] = false;
                if ($help !== null) {
                    $checkbox->vars['attr']['aria-describedby'] = $checkbox->vars['id'] . '_help';
                }
            }
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Role::class]);
    }
}
