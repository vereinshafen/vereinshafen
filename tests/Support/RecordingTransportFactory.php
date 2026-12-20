<?php

namespace Vereinshafen\Core\Tests\Support;

use Closure;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Throwable;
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

    /** @var list<array<string, string>> name => content of the files of every accepted mail, read while it was sent */
    public array $files = [];

    /**
     * Address of a recipient => reply the server refuses it with, e.g. "550
     * Unbekannter Empfänger": the three digits it starts with are the code.
     * May change at any time.
     *
     * @var array<string, string>
     */
    public array $refusals = [];

    /** @var array<string, Throwable> address of a recipient => what sending to it throws, e.g. a TransportException without a code for a server that cannot be reached */
    public array $failures = [];

    /** @var (Closure(RawMessage): void)|null called with every mail before it is accepted or refused */
    public ?Closure $before = null;

    public function create(MailSettings $settings): TransportInterface
    {
        $this->settings[] = $settings;

        return new class($this) implements TransportInterface {
            public function __construct(private readonly RecordingTransportFactory $server)
            {
            }

            public function send(RawMessage $message, ?Envelope $envelope = null): SentMessage
            {
                if ($this->server->before !== null) {
                    ($this->server->before)($message);
                }
                $envelope ??= Envelope::create($message);
                foreach ($envelope->getRecipients() as $recipient) {
                    $failure = $this->server->failures[$recipient->getAddress()] ?? null;
                    if ($failure !== null) {
                        throw $failure;
                    }
                    $refusal = $this->server->refusals[$recipient->getAddress()] ?? null;
                    if ($refusal !== null) {
                        throw new TransportException($refusal, preg_match('/^\d{3}/', $refusal, $code) === 1 ? (int) $code[0] : 0);
                    }
                }
                $files = [];
                foreach ($message instanceof Email ? $message->getAttachments() : [] as $part) {
                    $files[(string) $part->getFilename()] = $part->getBody();
                }
                $this->server->files[] = $files;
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
