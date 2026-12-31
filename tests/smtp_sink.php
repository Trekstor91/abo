<?php
// Test-Mailserver: nimmt jede Mail an und legt sie als Datei ab. Aufruf: php smtp_sink.php <port> <ordner>
declare(strict_types=1);

$server = stream_socket_server("tcp://127.0.0.1:$argv[1]");
for ($n = 1; $client = @stream_socket_accept($server, -1);) {
    fwrite($client, "220 test\r\n");
    while (($line = fgets($client)) !== false) {
        $command = strtoupper(substr(trim($line), 0, 4));
        if ($command === 'EHLO') {
            fwrite($client, "250-test\r\n250 AUTH PLAIN\r\n");
        } elseif ($command === 'AUTH') {
            // Benutzer "falsch" wird abgelehnt
            if (!str_contains(trim($line), ' PLAIN ')) {
                fwrite($client, "334 \r\n");
                $line = 'AUTH PLAIN ' . fgets($client);
            }
            $ok = !str_contains((string) base64_decode(explode(' ', trim($line))[2]), 'falsch');
            fwrite($client, $ok ? "235 ok\r\n" : "535 abgelehnt\r\n");
        } elseif ($command === 'DATA') {
            fwrite($client, "354 los\r\n");
            $mail = '';
            while (($line = fgets($client)) !== false && rtrim($line) !== '.') {
                $mail .= $line;
            }
            file_put_contents(sprintf('%s/%03d.eml', $argv[2], $n++), $mail);
            fwrite($client, "250 ok\r\n");
        } elseif ($command === 'QUIT') {
            fwrite($client, "221 ok\r\n");
            break;
        } else {
            fwrite($client, "250 ok\r\n");
        }
    }
    fclose($client);
}
