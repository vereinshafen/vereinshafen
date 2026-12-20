<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Exception\ExceptionInterface;

/** A recipient whose address has been checked. */
final readonly class MailAddress
{
    public string $address;
    public string $name;

    /**
     * Trims; control characters and <>" are removed from the name.
     *
     * @throws InvalidMailAddressException
     */
    public function __construct(string $address, string $name = '')
    {
        $name = trim((string) preg_replace('/[\p{Cc}<>"]/u', '', $name));
        try {
            $checked = new Address(trim($address), $name);
        } catch (ExceptionInterface $exception) {
            throw new InvalidMailAddressException($exception->getMessage(), 0, $exception);
        }
        $this->address = $checked->getAddress();
        $this->name = $checked->getName();
    }

    /** "Name <address>" or the address. */
    public function toString(): string
    {
        return $this->name === '' ? $this->address : $this->name . ' <' . $this->address . '>';
    }

    /** @throws InvalidMailAddressException */
    public static function fromString(string $value): self
    {
        $value = trim($value);
        if (preg_match('/^(.*)<([^<>]*)>$/s', $value, $match) === 1) {
            return new self($match[2], $match[1]);
        }

        return new self($value);
    }

    public function toMime(): Address
    {
        return new Address($this->address, $this->name);
    }
}
