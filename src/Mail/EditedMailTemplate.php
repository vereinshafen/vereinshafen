<?php

namespace Vereinshafen\Core\Mail;

use Doctrine\ORM\Mapping as ORM;

/** The text of a template as the administrator changed it. */
#[ORM\Entity]
#[ORM\Table(name: 'core__mail_template')]
class EditedMailTemplate
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'template_key', length: 190)]
        private string $key,
        #[ORM\Column(length: 255)]
        private string $subject,
        #[ORM\Column(type: 'text')]
        private string $body,
    ) {
    }

    public function getKey(): string
    {
        return $this->key;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function change(string $subject, string $body): void
    {
        $this->subject = $subject;
        $this->body = $body;
    }
}
