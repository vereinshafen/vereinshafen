<?php

namespace Vereinshafen\Module\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<mixed>
 */
final class SwitchType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $on = $options['on'];
        $builder->add('submit', SubmitType::class, [
            'label' => $on ? 'module.switch_off' : 'module.switch_on',
            'attr' => ['class' => $on ? 'btn btn-outline-danger' : 'btn btn-primary']
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('on')->setAllowedTypes('on', 'bool');
    }
}
