<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A field for formatted mail text, shown as an editor. The option `placeholders`
 * maps the text inserted ("{{name}}") to its label; without any the editor has no placeholder menu.
 *
 * @extends AbstractType<string>
 */
final class MailHtmlType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['placeholders' => [], 'empty_data' => '', 'attr' => ['rows' => 12]]);
        $resolver->setAllowedTypes('placeholders', 'array');
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['placeholders'] = (object) $options['placeholders'];
    }

    public function getParent(): string
    {
        return TextareaType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'mail_html';
    }
}
