<?php

namespace Vereinshafen\Core\Validation;

use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Form;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * On the root form, after validation: an error whose template the domain
 * `validators` lacks but the translation domain of its field defines is
 * translated in that domain. Only a template is translated again, never the message.
 */
final class RefusedInputTranslationExtension extends AbstractTypeExtension
{
    public function __construct(private readonly TranslatorInterface&TranslatorBagInterface $translator)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        yield FormType::class;
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
            $form = $event->getForm();
            if (!$form->isRoot()) {
                return;
            }
            $this->walk($form, null);
        }, -10);
    }

    /** @param FormInterface<mixed> $form */
    private function walk(FormInterface $form, string|false|null $parentDomain): void
    {
        $domain = $form->getConfig()->getOption('translation_domain') ?? $parentDomain;
        $errors = [];
        $changed = false;
        foreach ($form->getErrors() as $error) {
            $template = $error->getMessageTemplate();
            if (is_string($domain) && $this->isKeyOf($template, $domain)) {
                $parameters = $error->getMessageParameters();
                $error = new FormError($this->translator->trans($template, $parameters, $domain), $template, $parameters, $error->getMessagePluralization(), $error->getCause());
                $changed = true;
            }
            $errors[] = $error;
        }
        if ($changed && $form instanceof Form) {
            $form->clearErrors();
            foreach ($errors as $error) {
                $form->addError($error);
            }
        }
        foreach ($form as $child) {
            $this->walk($child, $domain);
        }
    }

    private function isKeyOf(string $template, string $domain): bool
    {
        $catalogue = $this->translator->getCatalogue();

        return $template !== '' && !$catalogue->has($template, 'validators') && $catalogue->has($template, $domain);
    }
}
