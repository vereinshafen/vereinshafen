<?php

namespace Vereinshafen\Core\Validation;

use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Checks the values a service is asked to store with the same constraints the form uses. */
final readonly class InputRules
{
    public function __construct(private ValidatorInterface $validator, private TranslatorInterface $translator)
    {
    }

    /**
     * @param array<string, array{mixed, list<Constraint>}> $fields field => [value, constraints]
     *
     * @throws InputRefusedException with every field that fails, in the order given
     */
    public function check(array $fields): void
    {
        $refused = [];
        foreach ($fields as $field => [$value, $constraints]) {
            $messages = [];
            foreach ($this->validator->validate($value, $constraints) as $violation) {
                $parameters = $violation->getParameters();
                if ($violation->getPlural() !== null) {
                    $parameters['%count%'] = $violation->getPlural();
                }
                $messages[] = new RefusedMessage((string) $violation->getMessageTemplate(), $parameters);
            }
            if ($messages !== []) {
                $refused[$field] = $messages;
            }
        }
        if ($refused !== []) {
            throw new InputRefusedException($refused);
        }
    }

    /** The German text of a refusal, the same text the form shows for it. */
    public function text(RefusedMessage $message): string
    {
        return $this->translator->trans($message->key, $message->parameters, $message->domain);
    }

    /**
     * Adds the refusals to the fields of the form of the same name, unknown fields to the form itself.
     *
     * @param FormInterface<mixed> $form
     */
    public function onto(FormInterface $form, InputRefusedException $refusal): void
    {
        foreach ($refusal->fields as $field => $messages) {
            $target = $form->has($field) ? $form->get($field) : $form;
            foreach ($messages as $message) {
                $plural = $message->parameters['%count%'] ?? null;
                $parameters = $message->parameters;
                unset($parameters['%count%']);
                $target->addError(new FormError($this->text($message), $message->key, $parameters, is_int($plural) ? $plural : null));
            }
        }
    }
}
