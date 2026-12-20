<?php

namespace Vereinshafen\Core\Background;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;

/** Wraps the native PHP serializer; a message that cannot be read is kept as a ParkedMessage. */
final class ParkingSerializer implements SerializerInterface
{
    public function __construct(
        #[Autowire(service: 'messenger.transport.native_php_serializer')]
        private readonly SerializerInterface $inner,
    ) {
    }

    public function decode(array $encodedEnvelope): Envelope
    {
        try {
            return $this->inner->decode($encodedEnvelope);
        } catch (MessageDecodingFailedException) {
            return new Envelope(new ParkedMessage($encodedEnvelope['body'], $encodedEnvelope['headers'] ?? []));
        }
    }

    public function encode(Envelope $envelope): array
    {
        $message = $envelope->getMessage();
        if ($message instanceof ParkedMessage) {
            return ['body' => $message->body, 'headers' => $message->headers];
        }

        return $this->inner->encode($envelope);
    }
}
