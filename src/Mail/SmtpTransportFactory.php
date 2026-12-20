<?php

namespace Vereinshafen\Core\Mail;

use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;

final class SmtpTransportFactory implements MailTransportFactoryInterface
{
    private const NETWORK_TIMEOUT = 30.0;
    private const PING_AFTER_SECONDS = 5;

    public function create(MailSettings $settings): TransportInterface
    {
        // The TLS flag is never left to the mailer: it would pick TLS from the port alone.
        $transport = new TrackingSmtpTransport($settings->host, $settings->port, $settings->encryption === MailEncryption::Tls);
        if ($settings->encryption !== MailEncryption::Tls) {
            $starttls = $settings->encryption === MailEncryption::StartTls;
            $transport->setAutoTls($starttls)->setRequireTls($starttls);
        }
        if ($settings->user !== '') {
            $transport->setUsername($settings->user)->setPassword($settings->password);
        }
        $stream = $transport->getStream();
        if ($stream instanceof SocketStream) {
            $stream->setTimeout(self::NETWORK_TIMEOUT);
            $options = ['socket' => ['tcp_nodelay' => true]];
            if (!$settings->verifyCertificate) {
                $options['ssl'] = ['verify_peer' => false, 'verify_peer_name' => false];
            }
            $stream->setStreamOptions($options);
        }
        $transport->setPingThreshold(self::PING_AFTER_SECONDS);

        return $transport;
    }
}
