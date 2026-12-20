<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Exception\ExceptionInterface;

/** A recipient whose address has been checked. */
final readonly class MailAddress
{
    public string $address;
    public string $name;

    /** @throws InvalidMailAddressException */
    public function __construct(string $address, string $name = '')
    {
        try {
            $checked = new Address($address, $name);
        } catch (ExceptionInterface $exception) {
            throw new InvalidMailAddressException($exception->getMessage(), 0, $exception);
        }
        $this->address = $checked->getAddress();
        $this->name = $checked->getName();
    }

    public function toMime(): Address
    {
        return new Address($this->address, $this->name);
    }
}
