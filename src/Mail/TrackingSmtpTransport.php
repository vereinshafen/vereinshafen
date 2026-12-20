<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\RawMessage;

/** Notes that the end of the data was written, so a broken connection afterwards counts as unclear. */
final class TrackingSmtpTransport extends EsmtpTransport
{
    private bool $dataEnded = false;

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $this->dataEnded = false;
        try {
            return parent::send($message, $envelope);
        } catch (TransportException $exception) {
            if ($this->hasEndedData() && $exception->getCode() === 0) {
                throw new UnclearDeliveryException($exception->getMessage(), 0, $exception);
            }

            throw $exception;
        }
    }

    public function executeCommand(string $command, array $codes): string
    {
        // SmtpTransport::doSend() ends the data with this command.
        if ($command === "\r\n.\r\n") {
            $this->dataEnded = true;
        }

        return parent::executeCommand($command, $codes);
    }

    private function hasEndedData(): bool
    {
        return $this->dataEnded;
    }
}
