<?php

/*
 * The mail server SmtpServer starts. Argument: a JSON object, command =>
 * reply in place of the usual one, or "close" to close the connection
 * without a reply. Prints the port, then every command it receives.
 */

const SECONDS = 10;

/** @var array<string, string> $replies */
$replies = json_decode($_SERVER['argv'][1], true, flags: JSON_THROW_ON_ERROR);
$usual = [
    'EHLO' => "250-localhost\r\n250 AUTH PLAIN",
    'AUTH' => '235 Accepted',
    'DATA' => '354 Go ahead',
    'QUIT' => '221 Bye',
];

$server = stream_socket_server('tcp://127.0.0.1:0');
if ($server === false) {
    exit(1);
}
$name = (string) stream_socket_get_name($server, false);
echo substr($name, strrpos($name, ':') + 1), "\n";

while ($client = @stream_socket_accept($server, SECONDS)) {
    stream_set_timeout($client, SECONDS);
    fwrite($client, "220 localhost ESMTP\r\n");
    $inData = false;
    while (($line = fgets($client)) !== false) {
        $line = rtrim($line, "\r\n");
        if ($inData && $line !== '.') {
            continue;
        }
        $command = $inData ? '.' : strtoupper(substr($line, 0, 4));
        echo $command, "\n";
        $reply = $replies[$command] ?? $usual[$command] ?? '250 OK';
        if ($reply === 'close') {
            break;
        }
        $inData = $command === 'DATA' && str_starts_with($reply, '354');
        fwrite($client, $reply . "\r\n");
        if ($command === 'QUIT') {
            break;
        }
    }
    fclose($client);
}
