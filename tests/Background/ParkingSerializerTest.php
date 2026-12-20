<?php

namespace Vereinshafen\Core\Tests\Background;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Vereinshafen\Core\Background\ParkedMessage;
use Vereinshafen\Core\Background\ParkingSerializer;

final class ParkingSerializerTest extends TestCase
{
    #[Test]
    public function OPS_07_UnknownMessageIsKept(): void
    {
        $serializer = new ParkingSerializer(new PhpSerializer());
        // The name that replaces stdClass has the same length, so the serialized text stays valid.
        $body = str_replace('stdClass', 'GoneNote', $serializer->encode(new Envelope(new stdClass()))['body']);
        self::assertStringContainsString('GoneNote', $body);
        $headers = ['X-Note' => 'kept'];

        $envelope = $serializer->decode(['body' => $body, 'headers' => $headers]);

        $message = $envelope->getMessage();
        self::assertInstanceOf(ParkedMessage::class, $message);
        self::assertSame($body, $message->body);
        self::assertSame($headers, $message->headers);

        $encoded = $serializer->encode($envelope);
        self::assertSame($body, $encoded['body']);
        self::assertSame($headers, $encoded['headers'] ?? null);
    }
}
