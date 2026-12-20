<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class SendMailHandler
{
    public function __construct(private MailSender $sender)
    {
    }

    public function __invoke(SendMail $message): void
    {
        $this->sender->deliver($message->id);
    }
}
