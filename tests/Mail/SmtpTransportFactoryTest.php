<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\SmtpTransportFactory;

final class SmtpTransportFactoryTest extends TestCase
{
    /** @return iterable<string, array{string, int, string, bool, bool, bool}> */
    public static function encryptions(): iterable
    {
        // Port 465 alone makes the mailer choose TLS when nothing was decided.
        yield 'none, without login' => ['none', 465, '', false, false, false];
        yield 'STARTTLS, with login' => ['starttls', 587, 'verein', false, true, true];
        yield 'TLS, with login' => ['tls', 465, 'verein', true, false, false];
    }

    /**
     * @param bool $tls      TLS from the first byte
     * @param bool $startTls STARTTLS is used
     * @param bool $required without TLS nothing is sent
     */
    #[Test]
    #[DataProvider('encryptions')]
    public function MAIL_01_EncryptionIsWhatWasChosen(string $encryption, int $port, string $user, bool $tls, bool $startTls, bool $required): void
    {
        $settings = new MailSettings('smtp.example.org', $port, MailEncryption::from($encryption), $user, 'geheim', 'verein@example.org', 'Verein');

        $transport = (new SmtpTransportFactory())->create($settings);

        self::assertInstanceOf(EsmtpTransport::class, $transport);
        $stream = $transport->getStream();
        self::assertInstanceOf(SocketStream::class, $stream);
        self::assertSame('smtp.example.org', $stream->getHost());
        self::assertSame($port, $stream->getPort());
        self::assertSame($tls, $stream->isTLS(), 'TLS from the first byte is not what was chosen.');
        if (!$tls) {
            // Without a meaning once the connection starts with TLS.
            self::assertSame($startTls, $transport->isAutoTls(), 'The use of STARTTLS is not what was chosen.');
            self::assertSame($required, $transport->isTlsRequired(), 'The demand for TLS is not what was chosen.');
        }
        self::assertSame($user, $transport->getUsername());
        self::assertSame($user === '' ? '' : 'geheim', $transport->getPassword());
    }

    /** @return iterable<string, array{bool}> */
    public static function certificateChecks(): iterable
    {
        yield 'on, the default' => [true];
        yield 'off' => [false];
    }

    #[Test]
    #[DataProvider('certificateChecks')]
    public function MAIL_06_CertificateCheckFollowsTheSwitch(bool $check): void
    {
        $settings = $check
            ? new MailSettings('smtp.example.org', 587, MailEncryption::StartTls, '', '', 'verein@example.org', 'Verein')
            : new MailSettings('smtp.example.org', 587, MailEncryption::StartTls, '', '', 'verein@example.org', 'Verein', verifyCertificate: false);

        $transport = (new SmtpTransportFactory())->create($settings);

        self::assertInstanceOf(EsmtpTransport::class, $transport);
        $stream = $transport->getStream();
        self::assertInstanceOf(SocketStream::class, $stream);
        $options = $stream->getStreamOptions()['ssl'] ?? [];
        // PHP checks both unless it is told otherwise.
        self::assertSame($check, $options['verify_peer'] ?? true, 'The check of the certificate is not what was chosen.');
        self::assertSame($check, $options['verify_peer_name'] ?? true, 'The check of the name in the certificate is not what was chosen.');
    }
}
