<?php

declare(strict_types=1);

namespace Nvl\MailNotifications\Services\Delivery;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use Psr\Http\Message\StreamInterface;

/**
 * Download sink that refuses bytes past a fixed limit so cURL aborts the transfer mid-stream.
 *
 * Guzzle's cURL write callback returns this stream's write result to libcurl. A short write makes libcurl
 * stop with CURLE_WRITE_ERROR, whereas an exception thrown from a sink or progress callback only stops
 * PHP from receiving the bytes while libcurl keeps downloading until the transfer timeout.
 *
 * @internal
 */
final class BoundedDownloadSink implements StreamInterface
{
    use StreamDecoratorTrait;

    private int $received = 0;

    private bool $exceeded = false;

    public function __construct(private StreamInterface $stream, private int $limit) {}

    /**
     * Write a downloaded chunk, or accept nothing once it would take the body past the limit.
     */
    public function write(string $string): int
    {
        if ($this->exceeded || $this->received + strlen($string) > $this->limit) {
            $this->exceeded = true;

            return 0;
        }
        $written = $this->stream->write($string);
        $this->received += $written;

        return $written;
    }

    /**
     * Determine whether the transfer offered more bytes than the limit allows.
     */
    public function exceeded(): bool
    {
        return $this->exceeded;
    }
}
