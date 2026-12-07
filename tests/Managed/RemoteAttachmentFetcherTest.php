<?php

declare(strict_types=1);

use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Nvl\MailNotifications\Services\Delivery\PublicAddressResolver;
use Nvl\MailNotifications\Services\Delivery\RemoteAttachmentFetcher;
use Psr\Http\Message\RequestInterface;

/**
 * Start the local chunked HTTP fixture and return its process, pipes and port.
 *
 * @return array{process: resource, pipes: array<int, resource>, port: int}
 */
function chunkedAttachmentServer(int $bytes): array
{
    $pipes = [];
    $process = proc_open([PHP_BINARY, dirname(__DIR__).'/Fixtures/chunked-http-server.php', (string) $bytes], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('Unable to start the chunked HTTP test server.');
    }
    $port = (int) trim((string) fgets($pipes[1]));
    if ($port < 1) {
        proc_terminate($process);
        throw new RuntimeException('The chunked HTTP test server failed: '.stream_get_contents($pipes[2]));
    }

    return ['process' => $process, 'pipes' => $pipes, 'port' => $port];
}

/** @param array{process: resource, pipes: array<int, resource>, port: int} $server */
function stopChunkedAttachmentServer(array $server): void
{
    proc_terminate($server['process']);
    foreach ($server['pipes'] as $pipe) {
        fclose($pipe);
    }
    proc_close($server['process']);
}

/**
 * Send the fetcher's real handler stack and cURL transfer to the local fixture, recording a transfer failure.
 *
 * The production fetcher only connects to a pinned public address on port 443, so this global middleware
 * rewrites the destination to the loopback fixture and allows its plain HTTP scheme. Every other option,
 * including the sink, header guard and timeouts, reaches the fetcher's real cURL handler unchanged.
 *
 * @param  array{process: resource, pipes: array<int, resource>, port: int}  $server
 */
function forwardRemoteAttachmentsTo(array $server, ?Throwable &$transferFailure): void
{
    app()->instance(PublicAddressResolver::class, Mockery::mock(PublicAddressResolver::class, function ($mock): void {
        $mock->shouldReceive('resolve')->andReturn(['93.184.216.34']);
    }));
    Http::globalMiddleware(function (callable $handler) use ($server, &$transferFailure): Closure {
        return function (RequestInterface $request, array $options) use ($handler, $server, &$transferFailure): PromiseInterface {
            $local = $request->withUri(new Uri('http://127.0.0.1:'.$server['port'].'/attachment.pdf'));

            return $handler($local, [...$options, 'protocols' => ['http']])->then(null, function (Throwable $reason) use (&$transferFailure): PromiseInterface {
                $transferFailure = $reason;

                return Create::rejectionFor($reason);
            });
        };
    });
}

it('aborts an unannounced remote attachment body as soon as it exceeds the byte limit', function (): void {
    $limit = 1024 * 1024;
    $server = chunkedAttachmentServer(64 * 1024 * 1024);
    $transferFailure = null;
    $started = microtime(true);

    try {
        forwardRemoteAttachmentsTo($server, $transferFailure);

        expect(fn () => app(RemoteAttachmentFetcher::class)->fetch('https://attachments.example/report.pdf', $limit))
            ->toThrow(ValidationException::class, 'could not be safely downloaded');
    } finally {
        stopChunkedAttachmentServer($server);
    }

    expect($transferFailure)->toBeInstanceOf(RequestException::class)
        ->and($transferFailure->getHandlerContext()['errno'] ?? null)->toBe(CURLE_WRITE_ERROR)
        ->and(microtime(true) - $started)->toBeLessThan(10.0);
});

it('returns every byte of an unannounced remote attachment body within the limit', function (): void {
    $server = chunkedAttachmentServer(300 * 1024);
    $transferFailure = null;

    try {
        forwardRemoteAttachmentsTo($server, $transferFailure);
        $stream = app(RemoteAttachmentFetcher::class)->fetch('https://attachments.example/report.pdf', 1024 * 1024);
    } finally {
        stopChunkedAttachmentServer($server);
    }

    $contents = stream_get_contents($stream);
    fclose($stream);

    expect($transferFailure)->toBeNull()
        ->and($contents)->toBeString()->toHaveLength(300 * 1024)->toStartWith('%PDF-1.4');
});
