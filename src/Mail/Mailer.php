<?php

namespace Vereinshafen\Mail;

use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Component\Translation\TranslatableMessage;
use Vereinshafen\Mail\Model\MailResult;
use Vereinshafen\Mail\Model\MailSettings;
use Vereinshafen\Settings\Settings;

/** Sends a direct mail through the SMTP server of the stored settings; nothing is kept or repeated. */
final class Mailer
{
    /** Seconds the server may take to connect and to give each answer. */
    private const float TIME_LIMIT = 10.0;

    public function __construct(
        private readonly Settings $settings,
        private readonly LoggerInterface $logger
    ) {
    }

    /** Sends a plain text mail from the sender of the settings; never throws for a failed sending. */
    public function send(string $to, string $subject, string $text): MailResult
    {
        $mailSettings = $this->settings();
        $host = (string) $mailSettings->host;
        $sender = (string) $mailSettings->sender;
        if ($host === '' || $sender === '') {
            return $this->failed($to, 'The mail settings are incomplete.');
        }

        $transport = new EsmtpTransport($host, (int) $mailSettings->port);
        $transport->setRequireTls(true);
        if ((string) $mailSettings->username !== '') {
            $transport->setUsername((string) $mailSettings->username);
            $transport->setPassword((string) $mailSettings->password);
        }
        $stream = $transport->getStream();
        assert($stream instanceof SocketStream);
        $stream->setTimeout(self::TIME_LIMIT);
        if (!$mailSettings->verifyCertificate) {
            $stream->setStreamOptions(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]]);
        }

        try {
            $email = (new Email())->from($sender)->to($to)->subject($subject)->text($text);
            $transport->send($email);
        } catch (TransportExceptionInterface|RfcComplianceException $exception) {
            return $this->failed($to, $exception->getMessage());
        }

        return new MailResult(true, new TranslatableMessage('mail.sent', ['%to%' => $to]));
    }

    /** The stored settings, with defaults for what is not stored (port 587, check on); password included. */
    public function settings(): MailSettings
    {
        $mailSettings = new MailSettings();
        $mailSettings->host = $this->settings->get('app.mail.host');
        $mailSettings->port = (int) ($this->settings->get('app.mail.port') ?? $mailSettings->port);
        $mailSettings->username = $this->settings->get('app.mail.username');
        $mailSettings->password = $this->settings->get('app.mail.password');
        $mailSettings->sender = $this->settings->get('app.mail.sender');
        $mailSettings->verifyCertificate = $this->settings->get('app.mail.verify_certificate') !== '0';

        return $mailSettings;
    }

    /** Stores the settings; a null or empty password keeps the stored one. */
    public function saveSettings(MailSettings $mailSettings): void
    {
        $this->settings->set('app.mail.host', (string) $mailSettings->host);
        $this->settings->set('app.mail.port', (string) $mailSettings->port);
        $this->settings->set('app.mail.username', (string) $mailSettings->username);
        if ((string) $mailSettings->password !== '') {
            $this->settings->set('app.mail.password', (string) $mailSettings->password);
        }
        $this->settings->set('app.mail.sender', (string) $mailSettings->sender);
        $this->settings->set('app.mail.verify_certificate', $mailSettings->verifyCertificate ? '1' : '0');
    }

    private function failed(string $to, string $reason): MailResult
    {
        $this->logger->error('Mail to {to} was not sent: {reason}', ['to' => $to, 'reason' => $reason]);

        return new MailResult(false, new TranslatableMessage('mail.failed', ['%to%' => $to]));
    }
}
