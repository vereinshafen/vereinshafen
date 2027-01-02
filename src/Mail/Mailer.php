<?php

namespace Vereinshafen\Mail;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\ExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Mail\Model\MailResult;

/** Sends a direct mail through the SMTP server of the environment variables MAIL_*; nothing is kept or repeated. */
final class Mailer
{
    /** Seconds the server may take to connect and to give each answer. */
    private const float TIME_LIMIT = 10.0;

    /** An empty variable counts as not set. */
    public function __construct(
        private readonly LoggerInterface $logger,
        #[Autowire(env: 'MAIL_HOST')]
        private readonly ?string $host,
        #[Autowire(env: 'MAIL_PORT')]
        private readonly ?string $port,
        #[Autowire(env: 'MAIL_USERNAME')]
        private readonly ?string $username,
        #[Autowire(env: 'MAIL_PASSWORD')]
        private readonly ?string $password,
        #[Autowire(env: 'MAIL_SENDER')]
        private readonly ?string $sender,
        #[Autowire(env: 'MAIL_VERIFY_CERTIFICATE')]
        private readonly ?string $verifyCertificate
    ) {
    }

    /** Sends a plain text mail from MAIL_SENDER; never throws for a failed sending. */
    public function send(string $to, string $subject, string $text): MailResult
    {
        if (($this->host ?? '') === '' || ($this->sender ?? '') === '') {
            return $this->failed($to, 'MAIL_HOST and MAIL_SENDER must be set.');
        }

        $transport = new EsmtpTransport($this->host, ($this->port ?? '') === '' ? 587 : (int) $this->port);
        $transport->setRequireTls(true);
        $transport->setUsername($this->username ?? '');
        $transport->setPassword($this->password ?? '');
        $stream = $transport->getStream();
        assert($stream instanceof SocketStream);
        $stream->setTimeout(self::TIME_LIMIT);
        if ($this->verifyCertificate === 'false') {
            $stream->setStreamOptions(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        }

        try {
            $email = (new Email())->from($this->sender)->to($to)->subject($subject)->text($text);
            $transport->send($email);
        } catch (ExceptionInterface|RfcComplianceException $exception) {
            return $this->failed($to, $exception->getMessage());
        }

        return new MailResult(true, new TranslatableMessage('mail.sent', ['%to%' => $to]));
    }

    private function failed(string $to, string $reason): MailResult
    {
        $this->logger->error('Mail to {to} was not sent: {reason}', ['to' => $to, 'reason' => $reason]);

        return new MailResult(false, new TranslatableMessage('mail.failed', ['%to%' => $to]), $reason);
    }
}
