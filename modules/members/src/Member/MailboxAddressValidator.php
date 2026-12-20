<?php

namespace Vereinshafen\Members\Member;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Vereinshafen\Core\Mail\InvalidMailAddressException;
use Vereinshafen\Core\Mail\MailAddress;

final class MailboxAddressValidator extends ConstraintValidator
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof MailboxAddress) {
            throw new UnexpectedTypeException($constraint, MailboxAddress::class);
        }
        if ($value === null || $value === '') {
            return;
        }
        try {
            new MailAddress((string) $value);
        } catch (InvalidMailAddressException) {
            $this->context->buildViolation($this->translator->trans('member.error.email', [], 'members'))->addViolation();
        }
    }
}
