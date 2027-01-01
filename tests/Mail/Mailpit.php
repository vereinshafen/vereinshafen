<?php

namespace Vereinshafen\Tests\Mail;

use RuntimeException;
use Vereinshafen\Mail\Mailer;
use Vereinshafen\Mail\Model\MailSettings;

/**
 * Reads and clears the test mail servers of compose.tools.yaml through their
 * API: "mailpit" (STARTTLS with a self-signed certificate) and
 * "mailpit-plain" (no TLS).
 */
trait Mailpit
{
    /**
     * Stores the settings of the test server "mailpit" as those of the club, with the certificate check off.
     */
    private static function sendThroughMailpit(): void
    {
        $mailSettings = new MailSettings();
        $mailSettings->host = 'mailpit';
        $mailSettings->port = 1025;
        $mailSettings->username = 'vorstand-login';
        $mailSettings->password = 'vorstand-passwort';
        $mailSettings->sender = 'vorstand@example.org';
        $mailSettings->verifyCertificate = false;
        self::getContainer()->get(Mailer::class)->saveSettings($mailSettings);
    }

    /**
     * The first http or https address in the text of the newest mail to this address.
     */
    private static function linkInNewestMailTo(string $address): string
    {
        $mails = self::mailsTo($address);
        self::assertNotEmpty($mails, 'No mail to ' . $address . '.');
        if (preg_match('~https?://\S+~', $mails[0]['Text'], $match) !== 1) {
            self::fail('The mail holds no link.');
        }

        return $match[0];
    }

    private static function clearMailpit(string $server = 'mailpit'): void
    {
        self::callMailpit($server, 'DELETE', '/api/v1/messages');
    }

    /**
     * The mails to this address, newest first: the fields of the list
     * (From, To, Subject, Username) together with those of the message (Text).
     *
     * @return list<array<string, mixed>>
     */
    private static function mailsTo(string $address, string $server = 'mailpit'): array
    {
        $search = self::callMailpit($server, 'GET', '/api/v1/search?query=' . rawurlencode('to:' . $address));
        $mails = [];
        foreach ($search['messages'] ?? [] as $summary) {
            $message = self::callMailpit($server, 'GET', '/api/v1/message/' . rawurlencode($summary['ID']));
            $mails[] = [...$summary, ...$message];
        }

        return $mails;
    }

    /**
     * @return array<string, mixed>
     */
    private static function callMailpit(string $server, string $method, string $path): array
    {
        $context = stream_context_create(['http' => ['method' => $method, 'timeout' => 5]]);
        $body = @file_get_contents('http://' . $server . ':8025' . $path, false, $context);
        if ($body === false) {
            throw new RuntimeException("$method $path on $server did not answer.");
        }
        $data = json_decode($body, true);

        return is_array($data) ? $data : [];
    }
}
