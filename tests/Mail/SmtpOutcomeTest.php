<?php

namespace Vereinshafen\Core\Tests\Mail;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mime\Email;
use Vereinshafen\Core\Mail\MailEncryption;
use Vereinshafen\Core\Mail\MailSettings;
use Vereinshafen\Core\Mail\SmtpTransportFactory;
use Vereinshafen\Core\Mail\UnclearDeliveryException;
use Vereinshafen\Core\Tests\Support\SmtpServer;

final class SmtpOutcomeTest extends TestCase
{
    private ?SmtpServer $server = null;

    protected function tearDown(): void
    {
        $this->server?->stop();
    }

    /** @return iterable<string, array{string|null, string, bool}> */
    public static function breaks(): iterable
    {
        yield 'no listener' => [null, '', false];
        yield 'closed after MAIL' => ['MAIL', SmtpServer::CLOSE, false];
        yield '451 on RCPT' => ['RCPT', '451 Try again later', false];
        yield 'closed after the final dot' => ['.', SmtpServer::CLOSE, true];
    }

    /** @param string|null $command the command the server breaks off at; null: there is no server */
    #[Test]
    #[DataProvider('breaks')]
    public function MAIL_04_BrokenHandingOver(?string $command, string $reply, bool $unclear): void
    {
        $exception = $this->send($command, $reply);

        self::assertLessThan(500, $exception->getCode(), 'The mail counts as refused.');
        if ($unclear) {
            self::assertInstanceOf(UnclearDeliveryException::class, $exception);
        } else {
            self::assertNotInstanceOf(UnclearDeliveryException::class, $exception);
        }
    }

    /** @return iterable<string, array{string, string, int}> */
    public static function refusals(): iterable
    {
        yield '550 on RCPT' => ['RCPT', '550 Unknown recipient', 550];
        yield '554 after the final dot' => ['.', '554 Rejected', 554];
        yield '535 at the login' => ['AUTH', '535 Wrong password', 535];
    }

    #[Test]
    #[DataProvider('refusals')]
    public function MAIL_08_RefusalKeepsItsCode(string $command, string $reply, int $code): void
    {
        $exception = $this->send($command, $reply);

        self::assertSame($code, $exception->getCode());
        self::assertNotInstanceOf(UnclearDeliveryException::class, $exception);
    }

    /** Sends a mail to a server that answers one command with $reply. */
    private function send(?string $command, string $reply): TransportExceptionInterface
    {
        $this->server = SmtpServer::start($command === null ? [] : [$command => $reply]);
        if ($command === null) {
            $this->server->stop();
        }
        $settings = new MailSettings('127.0.0.1', $this->server->port, MailEncryption::None, 'verein', 'geheim', 'verein@example.org', 'Verein');
        $mail = (new Email())->from('verein@example.org')->to('anna@example.org')->subject('Moin')->text('Hallo');

        try {
            (new SmtpTransportFactory())->create($settings)->send($mail);
        } catch (TransportExceptionInterface $exception) {
            if ($command !== null) {
                self::assertContains($command, $this->server->commands(), 'The sending broke off before the server did: ' . $exception->getMessage());
            }

            return $exception;
        }
        self::fail('The mail was sent.');
    }
}
