<?php

// An SMTP server with STARTTLS that takes no addresses with umlauts (no SMTPUTF8), for one
// connection. It prints its port. Started as a separate process by MailerTest.

$key = openssl_pkey_new() ?: exit(1);
$request = openssl_csr_new(['commonName' => 'localhost'], $key) ?: exit(1);
assert($request instanceof OpenSSLCertificateSigningRequest);
$signed = openssl_csr_sign($request, null, $key, 1) ?: exit(1);
openssl_x509_export($signed, $certificate);
openssl_pkey_export($key, $privateKey);
$certificateFile = tempnam(sys_get_temp_dir(), 'smtp');
file_put_contents($certificateFile, $certificate . $privateKey);

$context = stream_context_create(['ssl' => ['local_cert' => $certificateFile]]);
$server = stream_socket_server('tcp://127.0.0.1:0', context: $context) ?: exit(1);
echo parse_url('tcp://' . stream_socket_get_name($server, false), PHP_URL_PORT) . "\n";

$connection = stream_socket_accept($server, 20) ?: exit(1);
fwrite($connection, "220 ready\r\n");
while (($line = fgets($connection)) !== false) {
    if (str_starts_with($line, 'EHLO')) {
        fwrite($connection, "250-localhost\r\n250 STARTTLS\r\n");
    } elseif (str_starts_with($line, 'STARTTLS')) {
        fwrite($connection, "220 go ahead\r\n");
        stream_socket_enable_crypto($connection, true, STREAM_CRYPTO_METHOD_TLS_SERVER);
    } else {
        fwrite($connection, "250 ok\r\n");
    }
}
unlink($certificateFile);
