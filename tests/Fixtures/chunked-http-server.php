<?php

declare(strict_types=1);

/*
 * Serves one plain HTTP response whose chunked body announces no Content-Length.
 * Prints the listening port, then streams the requested number of bytes or stops when the client aborts.
 */

$bytes = filter_var($argv[1] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

if (! is_int($bytes)) {
    exit(64);
}

$errorCode = 0;
$errorMessage = '';
$server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);

if ($server === false) {
    fwrite(STDERR, "Unable to start HTTP test server [{$errorCode}]: {$errorMessage}\n");

    exit(1);
}

$address = stream_socket_get_name($server, false);
$separator = is_string($address) ? strrpos($address, ':') : false;

if (! is_string($address) || $separator === false) {
    fclose($server);

    exit(1);
}

fwrite(STDOUT, substr($address, $separator + 1)."\n");
fflush(STDOUT);
$connection = stream_socket_accept($server, 10);

if ($connection === false) {
    fclose($server);

    exit(1);
}

while (($line = fgets($connection)) !== false && trim($line) !== '') {
    continue;
}

$chunk = str_repeat('%PDF-1.4 bounded attachment fixture ', 1820);
$remaining = $bytes;
$written = @fwrite($connection, "HTTP/1.1 200 OK\r\nContent-Type: application/pdf\r\nTransfer-Encoding: chunked\r\nConnection: close\r\n\r\n");

while ($written !== false && $remaining > 0) {
    $part = substr($chunk, 0, min($remaining, strlen($chunk)));
    $written = @fwrite($connection, dechex(strlen($part))."\r\n".$part."\r\n");
    $remaining -= strlen($part);
}

if ($written !== false) {
    @fwrite($connection, "0\r\n\r\n");
}

fclose($connection);
fclose($server);
