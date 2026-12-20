<?php

namespace Vereinshafen\Core\Tests\Support;

use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\MailTransportFactoryInterface;

/**
 * Takes the place of the mail server in the test environment. Get it from the
 * container as MailTransportFactoryInterface; a new kernel has a new one, so a
 * test that uses it over several requests calls $client->disableReboot().
 */
final class RecordingTransportFactory implements MailTransportFactoryInterface
{
    /** @var list<RawMessage> what the server accepted, in this order */
    public array $sent = [];

    /** @var list<MailSettings> the settings of every transport that was made */
    public array $settings = [];

    /** @var array<string, string> address of a recipient => message the server refuses it with; may change at any time */
    public array $refusals = [];

    public function create(MailSettings $settings): TransportInterface
    {
        $this->settings[] = $settings;

        return new class($this) implements TransportInterface {
            public function __construct(private readonly RecordingTransportFactory $server)
            {
            }

            public function send(RawMessage $message, ?Envelope $envelope = null): SentMessage
            {
                $envelope ??= Envelope::create($message);
                foreach ($envelope->getRecipients() as $recipient) {
                    $refusal = $this->server->refusals[$recipient->getAddress()] ?? null;
                    if ($refusal !== null) {
                        throw new TransportException($refusal);
                    }
                }
                $this->server->sent[] = $message;

                return new SentMessage($message, $envelope);
            }

            public function __toString(): string
            {
                return 'recording://';
            }
        };
    }
}
